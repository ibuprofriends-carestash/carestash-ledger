<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Manila');

$systemDate = date('Y-m-d');

$role = strtolower(
    trim((string)($_SESSION['ROLE'] ?? ''))
);

if (
    !isset($_SESSION['USERID']) ||
    ($role !== 'doctor' && $role !== 'admin')
) {
    header('Location: ../index.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/duplicate_guard.php';
require_once __DIR__ . '/includes/prescription_fields.php';
require_once __DIR__ . '/../includes/patient_link.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$doctorUserId = (int)$_SESSION['USERID'];
$doctorUsername = (string)($_SESSION['USERNAME'] ?? 'Doctor');
$doctorLabel = preg_match('/^Dr\.?\s+/i', $doctorUsername) ? $doctorUsername : 'Dr. ' . $doctorUsername;
$displayName = ucwords(strtolower(htmlspecialchars($doctorUsername)));

$hasJunction = (bool)$pdo->query("SHOW TABLES LIKE 'patient_doctors'")->fetch();
$hasVisitsTable = (bool)$pdo->query("SHOW TABLES LIKE 'patient_visits'")->fetch();
$hasHistoryTable = (bool)$pdo->query("SHOW TABLES LIKE 'patient_history'")->fetch();

header('Cache-Control: no-store');
$mode = ($_GET['mode'] ?? '') === 'new' || $_SERVER['REQUEST_METHOD'] === 'POST' ? 'new' : 'existing';
$search = trim((string)($_GET['search'] ?? ''));
$selectedId = max(0, (int)($_GET['patient_id'] ?? 0));
$assigned = [];
$selectedPatient = null;
$hasAccounts = carestashTableExists($pdo, 'patient_accounts');
if ($mode === 'existing' && $hasJunction) {
    $linkExpr = $hasAccounts
        ? "EXISTS (SELECT 1 FROM patient_accounts pa INNER JOIN users u ON u.id = pa.user_id WHERE pa.patient_id = p.id AND u.status = 'Active' AND LOWER(TRIM(u.role)) IN ('user','patient'))"
        : '0';
    $base = "SELECT p.id, p.full_name, p.date_of_birth, p.allergies, {$linkExpr} AS account_linked
             FROM patients p WHERE p.record_status = 'Valid'
             AND EXISTS (SELECT 1 FROM patient_doctors pd WHERE pd.patient_id = p.id AND pd.doctor_user_id = ?)";
    $like = '%' . $search . '%';
    $stmt = $pdo->prepare($base . " AND (p.full_name LIKE ? OR CAST(p.id AS CHAR) LIKE ?) ORDER BY p.full_name, p.id LIMIT 100");
    $stmt->execute([$doctorUserId, $like, $like]);
    $assigned = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($selectedId > 0) {
        $stmt = $pdo->prepare($base . ' AND p.id = ? LIMIT 1');
        $stmt->execute([$doctorUserId, $selectedId]);
        $selectedPatient = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

$errors = [];
if (!$hasJunction) {
    $errors[] = 'Doctor assignment table is missing. Ask the administrator to apply the patient_doctors migration.';
}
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
    'allergies'      => '',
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
        $form['allergies']      = trim((string)($_POST['allergies'] ?? ''));
        try {
            $form['medications'] = csRxFromPost($_POST, $form['diagnosis']);
        } catch (InvalidArgumentException $e) {
            $errors[] = $e->getMessage();
        }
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
                        $form['allergies'] !== '' ? $form['allergies'] : 'Unknown',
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
                        $form['allergies'] !== '' ? $form['allergies'] : 'Unknown',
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
                if ($pdo->inTransaction()) $pdo->rollBack();
                dg_unlock_all($pdo);
                error_log($e->getMessage());
                $errors[] = 'Unable to save the clinical record.';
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
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/doctor-portal.css">
    <link rel="stylesheet" href="../assets/css/portal-unified.css">
    <script src="../assets/js/medical-theme.js" defer></script>
</head>
<body class="doctor-portal">
<?php require __DIR__ . '/includes/sidebar.php'; ?>
<main class="doctor-workspace">
    <header class="doctor-topbar">Workspace / Log Clinical Record</header>
    <div class="doctor-content">

    <div class="container pb-5">
        <div class="mb-3">
            <a href="patients.php" class="btn btn-sm btn-outline-secondary">&larr; Back to Assigned Patients</a>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h1 class="h4 text-success mb-1">Log Clinical Record</h1>
                <p class="text-muted small mb-4">Select an assigned patient or create a new chart for a first-time patient.</p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger border-0 shadow-sm">
                        <ul class="mb-0 small">
                            <?php foreach ($errors as $err): ?>
                                <li><?= htmlspecialchars($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-2 mb-4">
                    <a href="log_record.php" class="btn <?= $mode === 'existing' ? 'btn-success' : 'btn-outline-success' ?>">Existing patient</a>
                    <a href="log_record.php?mode=new" class="btn <?= $mode === 'new' ? 'btn-success' : 'btn-outline-success' ?>">New patient</a>
                </div>
                <?php if ($mode === 'existing'): ?>
                    <form method="GET" action="log_record.php" class="row g-2 mb-3">
                        <div class="col-md-9">
                            <label for="patient_search" class="form-label fw-semibold">Search assigned patients</label>
                            <input id="patient_search" name="search" class="form-control" type="search" placeholder="Name or record ID" value="<?= htmlspecialchars($search) ?>">
                        </div>
                        <div class="col-md-3 align-self-end"><button class="btn btn-success w-100">Search</button></div>
                    </form>
                    <?php if ($assigned): ?>
                        <form method="GET" action="log_record.php" class="row g-2 mb-4">
                            <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
                            <div class="col-md-9">
                                <label for="patient_id" class="form-label fw-semibold">Select patient</label>
                                <select id="patient_id" name="patient_id" class="form-select" required>
                                    <option value="">Choose a patient...</option>
                                    <?php foreach ($assigned as $row): ?>
                                        <option value="<?= (int)$row['id'] ?>" <?= $selectedId === (int)$row['id'] ? 'selected' : '' ?>><?= htmlspecialchars($row['full_name']) ?> — #<?= (int)$row['id'] ?> — <?= $row['account_linked'] ? 'Account linked' : 'No active linked account' ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 align-self-end"><button class="btn btn-outline-success w-100">Select patient</button></div>
                        </form>
                        <p class="small text-muted">Up to 100 results. Narrow your search if needed.</p>
                    <?php else: ?>
                        <p class="text-muted">No valid assigned patients found. Ask the administrator to assign the appropriate patient record, or change your search.</p>
                    <?php endif; ?>
                    <?php if ($selectedId && !$selectedPatient): ?>
                        <div class="alert alert-warning">This record is unavailable or not assigned to you.</div>
                    <?php endif; ?>
                    <?php if ($selectedPatient): ?>
                        <div class="border rounded p-3 mb-4">
                            <h2 class="h5 mb-2"><?= htmlspecialchars($selectedPatient['full_name']) ?></h2>
                            <p class="mb-1">Record #<?= (int)$selectedPatient['id'] ?> · DOB: <?= htmlspecialchars((string)$selectedPatient['date_of_birth']) ?></p>
                            <p class="mb-1"><?= $selectedPatient['account_linked'] ? 'Patient account linked' : 'Administrator must link the patient account for online access.' ?></p>
                            <p class="mb-0">Recorded allergies: <?= htmlspecialchars((string)($selectedPatient['allergies'] ?: 'Not recorded')) ?></p>
                        </div>
                        <a class="btn btn-outline-success mb-3" href="patient_view.php?id=<?= (int)$selectedPatient['id'] ?>">Open full patient chart</a>
                        <form method="POST" action="patient_view.php?id=<?= (int)$selectedPatient['id'] ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="log_visit">
                            <input type="hidden" name="visit_date" value="<?= htmlspecialchars($systemDate) ?>">
                            <h2 class="h5">Clinical information</h2>
                            <div class="row g-3">
                                <div class="col-md-6"><label for="visit_complaint" class="form-label">Chief complaint *</label><input id="visit_complaint" name="visit_complaint" class="form-control" required></div>
                                <div class="col-md-6"><label for="visit_diagnosis" class="form-label">Diagnosis *</label><input id="visit_diagnosis" name="visit_diagnosis" class="form-control" required></div>
                                <div class="col-12"><label for="visit_notes" class="form-label">Clinical notes</label><textarea id="visit_notes" name="visit_notes" class="form-control" rows="3"></textarea></div>
                                <div class="col-12"><?php csRenderRxFields(); ?></div>
                            </div>
                            <button class="btn btn-success mt-4" type="submit" <?= !$hasVisitsTable ? 'disabled' : '' ?>>Save clinical record and prescriptions</button>
                            <?php if (!$hasVisitsTable): ?><p class="text-danger mt-2">Patient visits table is missing. Ask your administrator to apply the existing migration.</p><?php endif; ?>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                <p class="text-muted">Create a new chart only when no record already exists. An administrator must approve the patient account link.</p>
                <form method="POST" action="log_record.php?mode=new">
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
                                   value="<?= htmlspecialchars($form['date_of_birth']) ?>" required>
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
                        <div class="col-12"><?php csRenderRxFields(is_array($_POST['rx'] ?? null) ? $_POST['rx'] : []); ?></div>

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
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php dg_render_modal(); ?>
    </div>
</main>
</body>
</html>
