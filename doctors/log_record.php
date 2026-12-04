<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Manila');
$systemDate = date('Y-m-d');

$role = strtolower(trim((string)($_SESSION['ROLE'] ?? '')));
if (!isset($_SESSION['USERID']) || ($role !== 'doctor' && $role !== 'admin')) {
    header('Location: ../index.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$doctorUserId = (int)$_SESSION['USERID'];
$doctorNameLabel = 'Dr. ' . ($_SESSION['USERNAME'] ?? 'Doctor');
$displayName = ucwords(strtolower(htmlspecialchars((string)($_SESSION['USERNAME'] ?? 'Doctor'))));

$errors = [];
$duplicateMatches = [];
$form = [
    'full_name'       => '',
    'date_of_birth'   => '',
    'gender'          => 'Male',
    'contact_number'  => '',
    'address'         => '',
    'blood_type'      => '',
    'chief_complaint' => '',
    'diagnosis'       => '',
    'allergies'       => '',
    'medications'     => '',
    'admission_date'  => $systemDate,
    'notes'           => '',
];

/**
 * Generate a unique initial username and email from patient full name + DOB.
 */
function generateInitialPatientCredentials(PDO $pdo, string $fullName, string $dob): array
{
    $nameSlug = preg_replace('/[^a-z0-9]/', '', strtolower(trim($fullName))) ?: 'patient';
    $nameSlug = substr($nameSlug, 0, 24);
    $dobCompact = preg_replace('/[^0-9]/', '', $dob) ?: '00000000';
    $baseUsername = $nameSlug . $dobCompact;

    $candidate = $baseUsername;
    $suffix = 1;
    $checkStmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");

    while (true) {
        $emailCandidate = $candidate . '@carestash.local';
        $checkStmt->execute([$candidate, $emailCandidate]);
        if (!$checkStmt->fetch(PDO::FETCH_ASSOC)) {
            break;
        }
        $candidate = substr($baseUsername, 0, 44) . '_' . $suffix;
        $suffix++;
    }

    // Initial password seeded from DOB (admin can reset/change later)
    $initialPasswordPlain = 'CS-' . $dobCompact;
    $passwordHash = password_hash($initialPasswordPlain, PASSWORD_DEFAULT);

    return [
        'username' => $candidate,
        'email'    => $candidate . '@carestash.local',
        'password' => $passwordHash,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $key => $default) {
        $form[$key] = trim((string)($_POST[$key] ?? ''));
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['admission_date']) || $form['admission_date'] !== $systemDate) {
        $form['admission_date'] = $systemDate;
    }

    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = 'Session expired. Reload the page and try again.';
    }

    if ($form['full_name'] === '') {
        $errors[] = 'Patient full name is required.';
    }

    if ($form['date_of_birth'] === '') {
        $errors[] = 'Date of birth is required.';
    }

    if ($form['chief_complaint'] === '') {
        $errors[] = 'Patient complaint / symptoms are required.';
    }

    // US-17: Check for existing records with the same name + DOB unless confirmed
    $confirmDuplicate = isset($_POST['confirm_duplicate']) && $_POST['confirm_duplicate'] === '1';
    if (empty($errors) && !$confirmDuplicate) {
        $dupStmt = $pdo->prepare("
            SELECT id, full_name, date_of_birth, contact_number, record_status
            FROM patients
            WHERE LOWER(TRIM(full_name)) = LOWER(TRIM(?)) AND date_of_birth = ?
        ");
        $dupStmt->execute([$form['full_name'], $form['date_of_birth']]);
        $duplicateMatches = $dupStmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($duplicateMatches)) {
            $errors[] = 'A patient record with the same name and date of birth already exists. Review below or check "Confirm creating duplicate record" to proceed.';
        }
    }

    if (empty($errors)) {
        $patientCols = $pdo->query("SHOW COLUMNS FROM patients")->fetchAll(PDO::FETCH_COLUMN);
        $hasComplaintCol = in_array('chief_complaint', $patientCols, true)
            ? 'chief_complaint'
            : (in_array('complaint', $patientCols, true) ? 'complaint' : null);

        $notesToSave = $form['notes'];
        if ($hasComplaintCol === null && $form['chief_complaint'] !== '') {
            $complaintBlock = "Chief Complaint:\n" . $form['chief_complaint'];
            $notesToSave = $notesToSave !== '' ? $complaintBlock . "\n\nClinical Notes:\n" . $notesToSave : $complaintBlock;
        }

        $pdo->beginTransaction();
        try {
            $columns = [
                'full_name',
                'date_of_birth',
                'gender',
                'contact_number',
                'address',
                'blood_type',
            ];
            $values = [
                $form['full_name'],
                $form['date_of_birth'],
                $form['gender'] ?: 'Other',
                $form['contact_number'],
                $form['address'],
                $form['blood_type'],
            ];

            if ($hasComplaintCol !== null) {
                $columns[] = $hasComplaintCol;
                $values[] = $form['chief_complaint'];
            }

            $columns = array_merge($columns, [
                'diagnosis',
                'allergies',
                'medications',
                'doctor_name',
                'admission_date',
                'notes',
                'record_status',
            ]);
            $values = array_merge($values, [
                $form['diagnosis'],
                $form['allergies'],
                $form['medications'],
                $doctorNameLabel,
                $systemDate,
                $notesToSave,
                'Valid',
            ]);

            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            $insertSql = "INSERT INTO patients (" . implode(', ', $columns) . ") VALUES ({$placeholders})";
            $insert = $pdo->prepare($insertSql);
            $insert->execute($values);

            $newPatientId = (int)$pdo->lastInsertId();

            // Dynamically create linked patient user account with role = 'User'
            $creds = generateInitialPatientCredentials($pdo, $form['full_name'], $form['date_of_birth']);
            $userIns = $pdo->prepare("
                INSERT INTO users (full_name, email, username, password, role, status)
                VALUES (?, ?, ?, ?, 'User', 'Active')
            ");
            $userIns->execute([
                $form['full_name'],
                $creds['email'],
                $creds['username'],
                $creds['password'],
            ]);
            $newUserId = (int)$pdo->lastInsertId();

            $hasPatientAccounts = (bool)$pdo->query("SHOW TABLES LIKE 'patient_accounts'")->fetch();
            if ($hasPatientAccounts) {
                $linkAcc = $pdo->prepare("
                    INSERT IGNORE INTO patient_accounts (user_id, patient_id)
                    VALUES (?, ?)
                ");
                $linkAcc->execute([$newUserId, $newPatientId]);
            }

            // Assign this new patient record to the logged-in doctor if patient_doctors exists
            $hasJunction = (bool)$pdo->query("SHOW TABLES LIKE 'patient_doctors'")->fetch();
            if ($hasJunction) {
                $assign = $pdo->prepare("
                    INSERT IGNORE INTO patient_doctors (patient_id, doctor_user_id, assigned_by)
                    VALUES (?, ?, ?)
                ");
                $assign->execute([$newPatientId, $doctorUserId, $doctorUserId]);
            }

            $pdo->commit();

            $_SESSION['flash'] = [
                'type'    => 'success',
                'message' => 'Clinical record #' . $newPatientId . ' logged and patient account "' . $creds['username'] . '" created (Role: User).',
            ];
            header('Location: patients.php');
            exit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Clinical Record - Doctor Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/medical.css" rel="stylesheet">
    <script src="../assets/js/medical-theme.js" defer></script>
</head>
<body class="bg-light">

    <nav class="navbar navbar-expand-lg navbar-dark bg-success shadow-sm mb-4">
        <div class="container-fluid px-3 px-lg-4 portal-navbar-content">
            <a class="navbar-brand fw-bold" href="index.php">CareStash Health | Doctor Portal</a>
            <div class="d-flex align-items-center portal-navbar-actions">
                <span class="text-white me-3 small">Dr. <strong><?= $displayName ?></strong></span>
                <a href="patients.php" class="btn btn-outline-light btn-sm me-2">My Patients</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">Sign out</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="mb-4">
            <a href="patients.php" class="btn btn-sm btn-outline-secondary mb-2">&larr; Back to My Patients</a>
            <h1 class="h3 text-success mb-1">Log Clinical Record</h1>
            <p class="text-muted mb-0">Document what the patient is feeling, clinical findings, and care details. A linked patient account (Role: User) is generated automatically from name and date of birth.</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger border-0 shadow-sm">
                <ul class="mb-0">
                    <?php foreach ($errors as $err): ?>
                        <li><?= htmlspecialchars($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <form method="POST" action="log_record.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                    <?php if (!empty($duplicateMatches)): ?>
                        <div class="alert alert-warning">
                            <div class="fw-bold mb-1">Existing Matching Record(s) Found:</div>
                            <ul class="small mb-2">
                                <?php foreach ($duplicateMatches as $dm): ?>
                                    <li>#<?= (int)$dm['id'] ?> · <?= htmlspecialchars($dm['full_name']) ?> (DOB: <?= htmlspecialchars($dm['date_of_birth']) ?> · Status: <?= htmlspecialchars($dm['record_status']) ?>)</li>
                                <?php endforeach; ?>
                            </ul>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="confirm_duplicate" name="confirm_duplicate" value="1">
                                <label class="form-check-label small fw-semibold" for="confirm_duplicate">
                                    Confirm creating duplicate record anyway
                                </label>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label" for="full_name">Patient Full Name *</label>
                            <input id="full_name" type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($form['full_name']) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="date_of_birth">Date of Birth *</label>
                            <input id="date_of_birth" type="date" name="date_of_birth" class="form-control" max="<?= htmlspecialchars($systemDate) ?>" value="<?= htmlspecialchars($form['date_of_birth']) ?>" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="gender">Gender</label>
                            <select id="gender" name="gender" class="form-select">
                                <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                                    <option value="<?= $g ?>" <?= $form['gender'] === $g ? 'selected' : '' ?>><?= $g ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="blood_type">Blood Type</label>
                            <input id="blood_type" type="text" name="blood_type" class="form-control" placeholder="e.g., O+" value="<?= htmlspecialchars($form['blood_type']) ?>">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label" for="contact_number">Contact Number</label>
                            <input id="contact_number" type="text" name="contact_number" class="form-control" value="<?= htmlspecialchars($form['contact_number']) ?>">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="address">Address</label>
                            <input id="address" type="text" name="address" class="form-control" value="<?= htmlspecialchars($form['address']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="admission_date">Visit / Admission Date</label>
                            <input id="admission_date" type="date" name="admission_date" class="form-control"
                                   min="<?= htmlspecialchars($systemDate) ?>"
                                   max="<?= htmlspecialchars($systemDate) ?>"
                                   value="<?= htmlspecialchars($systemDate) ?>"
                                   data-system-date="<?= htmlspecialchars($systemDate) ?>" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold" for="chief_complaint">Patient Complaint / Symptoms *</label>
                            <textarea id="chief_complaint" name="chief_complaint" rows="3" class="form-control"
                                      placeholder="Describe what the patient is feeling, symptom onset, severity, location, or duration (e.g., throbbing headache for 2 days, mild fever, dizziness)..."
                                      required><?= htmlspecialchars($form['chief_complaint']) ?></textarea>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="diagnosis">Diagnosis</label>
                            <input id="diagnosis" type="text" name="diagnosis" class="form-control" value="<?= htmlspecialchars($form['diagnosis']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="allergies">Known Allergies</label>
                            <input id="allergies" type="text" name="allergies" class="form-control" value="<?= htmlspecialchars($form['allergies']) ?>">
                        </div>

                        <div class="col-12">
                            <label class="form-label" for="medications">Medications / Prescription</label>
                            <textarea id="medications" name="medications" rows="3" class="form-control"><?= htmlspecialchars($form['medications']) ?></textarea>
                        </div>

                        <div class="col-12">
                            <label class="form-label" for="notes">Clinical Notes &amp; Observations</label>
                            <textarea id="notes" name="notes" rows="3" class="form-control"
                                      placeholder="Additional objective findings, exam notes, or follow-up instructions..."><?= htmlspecialchars($form['notes']) ?></textarea>
                        </div>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-success">Save &amp; Assign to Me</button>
                        <a href="patients.php" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const admissionDateInput = document.getElementById('admission_date');
            if (admissionDateInput && admissionDateInput.dataset.systemDate) {
                admissionDateInput.value = admissionDateInput.dataset.systemDate;
                admissionDateInput.min = admissionDateInput.dataset.systemDate;
                admissionDateInput.max = admissionDateInput.dataset.systemDate;
            }
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>