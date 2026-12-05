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

require_once _DIR_ . '/../config/database.php';
require_once _DIR_ . '/../includes/duplicate_guard.php';
require_once _DIR_ . '/../includes/patient_link.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$doctorUserId = (int)$_SESSION['USERID'];
$doctorUsername = (string)($_SESSION['USERNAME'] ?? 'Doctor');
$doctorLabel = 'Dr. ' . $doctorUsername;
$displayName = ucwords(strtolower(htmlspecialchars($doctorUsername)));

$hasJunction = (bool)$pdo->query("SHOW TABLES LIKE 'patient_doctors'")->fetch();
$hasVisitsTable = (bool)$pdo->query("SHOW TABLES LIKE 'patient_visits'")->fetch();
$hasHistoryTable = (bool)$pdo->query("SHOW TABLES LIKE 'patient_history'")->fetch();

$errors = [];
$form = [
    'full_name'      => '',
    'date_of_birth'  => '',
    'gender'         => '',
    'blood_type'     => '',
    'contact_number' => '',
    'email'          => '',
    'address'        => '',
    'admission_date' => $systemDate,
    'complaint'      => '',
    'diagnosis'      => '',
    'allergies'      => 'None',
    'medications'    => '',
    'notes'          => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = 'Session expired. Reload the page and try again.';
    } else {
        $form['full_name']      = trim((string)($_POST['full_name'] ?? ''));
        $form['date_of_birth']  = trim((string)($_POST['date_of_birth'] ?? ''));
        $form['gender']         = trim((string)($_POST['gender'] ?? ''));
        $form['blood_type']     = trim((string)($_POST['blood_type'] ?? ''));
        $form['contact_number'] = trim((string)($_POST['contact_number'] ?? ''));
        $form['email']          = trim((string)($_POST['email'] ?? ''));
        $form['address']        = trim((string)($_POST['address'] ?? ''));
        $form['admission_date'] = trim((string)($_POST['admission_date'] ?? $systemDate));
        $form['complaint']      = trim((string)($_POST['complaint'] ?? ($_POST['chief_complaint'] ?? '')));
        $form['diagnosis']      = trim((string)($_POST['diagnosis'] ?? ''));
        $form['allergies']      = trim((string)($_POST['allergies'] ?? 'None'));
        $form['medications']    = trim((string)($_POST['medications'] ?? ''));
        $form['notes']          = trim((string)($_POST['notes'] ?? ''));

        if ($form['full_name'] === '') {
            $errors[] = 'Patient full name is required.';
        }
        if ($form['date_of_birth'] === '') {
            $errors[] = 'Date of birth is required.';
        }
        if ($form['complaint'] === '') {
            $errors[] = 'Patient complaint / symptoms are required.';
        }
        if ($form['diagnosis'] === '') {
            $errors[] = 'Diagnosis is required.';
        }

        if ($form['admission_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['admission_date'])) {
            $form['admission_date'] = $systemDate;
        } elseif ($form['admission_date'] === '') {
            $form['admission_date'] = $systemDate;
        }

        // Duplicate check: same full name + date of birth as an existing record.
        // Execution stops before any insert and a pop-up warning is shown instead.
        $duplicateMatches = [];
        if (empty($errors)) {
            dg_lock($pdo, 'patient:' . dg_normalize($form['full_name']) . '|' . $form['date_of_birth']);
            $duplicateMatches = dg_find_duplicate_patients($pdo, $form['full_name'], $form['date_of_birth']);

            if (!empty($duplicateMatches)) {
                dg_unlock_all($pdo);
                dg_queue_warning(
                    'Duplicate patient record',
                    'A patient record with the same name and date of birth already exists, so this record was not saved.',
                    array_map('dg_describe_patient', $duplicateMatches)
                );
            }
        }

        if (empty($errors) && empty($duplicateMatches)) {
            $patientCols = $pdo->query("SHOW COLUMNS FROM patients")->fetchAll(PDO::FETCH_COLUMN);
            $hasComplaintCol = in_array('chief_complaint', $patientCols, true)
                ? 'chief_complaint'
                : (in_array('complaint', $patientCols, true) ? 'complaint' : null);

            $notesToSave = $form['notes'];
            if ($hasComplaintCol === null && $form['complaint'] !== '') {
                $complaintBlock = "Chief Complaint:\n" . $form['complaint'];
                $notesToSave = $notesToSave !== '' ? $complaintBlock . "\n\nClinical Notes:\n" . $notesToSave : $complaintBlock;
            }

            $fullName = $form['full_name'];
            $email = $form['email'];

            $pdo->beginTransaction();
            try {
                if ($hasComplaintCol !== null) {
                    $insPatient = $pdo->prepare("
                        INSERT INTO patients (
                            full_name, date_of_birth, gender, blood_type,
                            contact_number, address, admission_date, {$hasComplaintCol}, diagnosis,
                            allergies, medications, notes, doctor_name, record_status
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Valid')
                    ");
                    $insPatient->execute([
                        $fullName,
                        $form['date_of_birth'],
                        $form['gender'] !== '' ? $form['gender'] : null,
                        $form['blood_type'] !== '' ? $form['blood_type'] : null,
                        $form['contact_number'] !== '' ? $form['contact_number'] : null,
                        $form['address'] !== '' ? $form['address'] : null,
                        $form['admission_date'],
                        $form['complaint'],
                        $form['diagnosis'],
                        $form['allergies'] !== '' ? $form['allergies'] : 'None',
                        $form['medications'],
                        $notesToSave,
                        $doctorLabel,
                    ]);
                } else {
                    $insPatient = $pdo->prepare("
                        INSERT INTO patients (
                            full_name, date_of_birth, gender, blood_type,
                            contact_number, address, admission_date, diagnosis,
                            allergies, medications, notes, doctor_name, record_status
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Valid')
                    ");
                    $insPatient->execute([
                        $fullName,
                        $form['date_of_birth'],
                        $form['gender'] !== '' ? $form['gender'] : null,
                        $form['blood_type'] !== '' ? $form['blood_type'] : null,
                        $form['contact_number'] !== '' ? $form['contact_number'] : null,
                        $form['address'] !== '' ? $form['address'] : null,
                        $form['admission_date'],
                        $form['diagnosis'],
                        $form['allergies'] !== '' ? $form['allergies'] : 'None',
                        $form['medications'],
                        $notesToSave,
                        $doctorLabel,
                    ]);
                }

                $patientId = (int)$pdo->lastInsertId();

                if ($hasJunction) {
                    $linkDoc = $pdo->prepare("
                        INSERT INTO patient_doctors (patient_id, doctor_user_id)
                        VALUES (?, ?)
                    ");
                    $linkDoc->execute([$patientId, $doctorUserId]);
                }

                linkPatientToMatchingUserAccount($pdo, $patientId, [
                    'full_name'      => $fullName,
                    'email'          => $email,
                    'contact_number' => $form['contact_number'],
                ]);

                if ($hasVisitsTable) {
                    $insVisit = $pdo->prepare("
                        INSERT INTO patient_visits (
                            patient_id, doctor_user_id, doctor_name, visit_date,
                            chief_complaint, diagnosis, clinical_notes, medications_prescribed
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $insVisit->execute([
                        $patientId,
                        $doctorUserId,
                        $doctorLabel,
                        $form['admission_date'],
                        $form['complaint'],
                        $form['diagnosis'],
                        $form['notes'],
                        $form['medications'],
                    ]);
                }

                if ($hasHistoryTable) {
                    $snap = json_encode([
                        'event'           => 'initial_record',
                        'full_name'       => $fullName,
                        'admission_date'  => $form['admission_date'],
                        'chief_complaint' => $form['complaint'],
                        'diagnosis'       => $form['diagnosis'],
                        'allergies'       => $form['allergies'],
                        'medications'     => $form['medications'],
                        'notes'           => $form['notes'],
                    ], JSON_UNESCAPED_UNICODE);
                    $hStmt = $pdo->prepare("INSERT INTO patient_history (patient_id, snapshot, changed_by) VALUES (?, ?, ?)");
                    $hStmt->execute([$patientId, $snap ?: '{}', $doctorLabel]);
                }

                $pdo->commit();
                dg_unlock_all($pdo);

                $_SESSION['flash'] = [
                    'type'    => 'success',
                    'message' => 'Clinical record #' . $patientId . ' logged for ' . $fullName . '.',
                ];
                header('Location: patient_view.php?id=' . $patientId);
                exit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                dg_unlock_all($pdo);
                throw $e;
            }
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
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">CareStash Health | Doctor Portal</a>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <span class="text-white me-2 small">Dr. <strong><?= $displayName ?></strong></span>
                <a href="index.php" class="btn btn-outline-light btn-sm">Dashboard &amp; Calendar</a>
                <a href="patients.php" class="btn btn-outline-light btn-sm">Patient Records</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">Sign out</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="mb-3">
            <a href="patients.php" class="btn btn-sm btn-outline-secondary">&larr; Back to Assigned Patients</a>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h1 class="h4 text-success mb-1">Log Clinical Record</h1>
                <p class="text-muted small mb-4">Create a new patient chart assigned to you and automatically link a matching patient account if one exists.</p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger border-0 shadow-sm">
                        <ul class="mb-0 small">
                            <?php foreach ($errors as $err): ?>
                                <li><?= htmlspecialchars($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="log_record.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="full_name">Patient Full Name *</label>
                            <input id="full_name" type="text" name="full_name" class="form-control"
                                   value="<?= htmlspecialchars($form['full_name']) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold" for="date_of_birth">Date of Birth</label>
                            <input id="date_of_birth" type="date" name="date_of_birth" class="form-control"
                                   value="<?= htmlspecialchars($form['date_of_birth']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold" for="admission_date">Visit / Admission Date *</label>
                            <input id="admission_date" type="date" name="admission_date" class="form-control"
                                   value="<?= htmlspecialchars($form['admission_date']) ?>" required>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label fw-semibold" for="gender">Gender</label>
                            <select id="gender" name="gender" class="form-select">
                                <option value="">Select...</option>
                                <option value="Female" <?= $form['gender'] === 'Female' ? 'selected' : '' ?>>Female</option>
                                <option value="Male" <?= $form['gender'] === 'Male' ? 'selected' : '' ?>>Male</option>
                                <option value="Other" <?= $form['gender'] === 'Other' ? 'selected' : '' ?>>Other</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold" for="blood_type">Blood Type</label>
                            <input id="blood_type" type="text" name="blood_type" class="form-control"
                                   placeholder="e.g., O+, B+" value="<?= htmlspecialchars($form['blood_type']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold" for="contact_number">Contact Number</label>
                            <input id="contact_number" type="text" name="contact_number" class="form-control"
                                   value="<?= htmlspecialchars($form['contact_number']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold" for="email">Patient Email (for Account Match)</label>
                            <input id="email" type="email" name="email" class="form-control"
                                   value="<?= htmlspecialchars($form['email']) ?>">
                        </div>

                        <div class="col-md-12">
                            <label class="form-label fw-semibold" for="address">Address</label>
                            <input id="address" type="text" name="address" class="form-control"
                                   value="<?= htmlspecialchars($form['address']) ?>">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="complaint">Chief Complaint / Symptoms</label>
                            <input id="complaint" type="text" name="complaint" class="form-control"
                                   value="<?= htmlspecialchars($form['complaint']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="diagnosis">Diagnosis *</label>
                            <input id="diagnosis" type="text" name="diagnosis" class="form-control"
                                   value="<?= htmlspecialchars($form['diagnosis']) ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="allergies">Known Allergies</label>
                            <input id="allergies" type="text" name="allergies" class="form-control"
                                   value="<?= htmlspecialchars($form['allergies']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="medications">Prescriptions / Active Medications</label>
                            <textarea id="medications" name="medications" rows="3" class="form-control"
                                      placeholder="One medication per line"><?= htmlspecialchars($form['medications']) ?></textarea>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label fw-semibold" for="notes">Clinical Notes</label>
                            <textarea id="notes" name="notes" rows="3" class="form-control"><?= htmlspecialchars($form['notes']) ?></textarea>
                        </div>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-success">Save Clinical Record</button>
                        <a href="patients.php" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php dg_render_modal(); ?>
</body>
</html>
