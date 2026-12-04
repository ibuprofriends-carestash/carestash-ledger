<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$role = strtolower(trim((string)($_SESSION['ROLE'] ?? '')));
if (!isset($_SESSION['USERID']) || ($role !== 'doctor' && $role !== 'admin')) {
    header('Location: ../index.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$doctorUserId = (int)$_SESSION['USERID'];
$displayName = ucwords(strtolower(htmlspecialchars((string)($_SESSION['USERNAME'] ?? 'Doctor'))));
$doctorLabel = 'Dr. ' . ($_SESSION['USERNAME'] ?? 'Doctor');

$hasJunction = (bool)$pdo->query("SHOW TABLES LIKE 'patient_doctors'")->fetch();

if ($hasJunction) {
    $vpStmt = $pdo->prepare("
        SELECT p.id, p.full_name, p.date_of_birth, p.diagnosis, p.allergies, p.medications, p.notes, p.updated_at, p.created_at
        FROM patients p
        INNER JOIN patient_doctors pd ON pd.patient_id = p.id
        WHERE p.record_status = 'Valid' AND pd.doctor_user_id = ?
        ORDER BY p.full_name ASC, p.id ASC
    ");
    $vpStmt->execute([$doctorUserId]);
    $validPatients = $vpStmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $validPatients = $pdo->query("
        SELECT id, full_name, date_of_birth, diagnosis, allergies, medications, notes, updated_at, created_at
        FROM patients
        WHERE record_status = 'Valid'
        ORDER BY full_name ASC, id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
}

$selectedId = isset($_GET['patient_id']) ? (int)$_GET['patient_id'] : (int)($validPatients[0]['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    $patientId = isset($_POST['patient_id']) ? (int)$_POST['patient_id'] : 0;
    $medications = trim((string)($_POST['medications'] ?? ''));
    $allergies = trim((string)($_POST['allergies'] ?? ''));
    $diagnosis = trim((string)($_POST['diagnosis'] ?? ''));

    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Session expired. Reload and try again.'];
        header('Location: patients.php');
        exit();
    }

    if ($patientId <= 0) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Please select a valid patient.'];
        header('Location: patients.php');
        exit();
    }

    if ($hasJunction) {
        $check = $pdo->prepare("
            SELECT p.id, p.full_name, p.record_status
            FROM patients p
            INNER JOIN patient_doctors pd ON pd.patient_id = p.id
            WHERE p.id = ? AND pd.doctor_user_id = ?
        ");
        $check->execute([$patientId, $doctorUserId]);
    } else {
        $check = $pdo->prepare("SELECT id, full_name, record_status FROM patients WHERE id = ?");
        $check->execute([$patientId]);
    }
    $target = $check->fetch(PDO::FETCH_ASSOC);

    if (!$target || ($target['record_status'] ?? 'Valid') !== 'Valid') {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Cannot update prescriptions for an invalid or unassigned record.'];
        header('Location: patients.php');
        exit();
    }

    $stmt = $pdo->prepare("
        UPDATE patients
        SET medications = ?, allergies = ?, diagnosis = ?, doctor_name = ?
        WHERE id = ? AND record_status = 'Valid'
    ");
    $stmt->execute([$medications, $allergies, $diagnosis, $doctorLabel, $patientId]);

    $_SESSION['flash'] = [
        'type'    => 'success',
        'message' => 'Prescription profile saved for ' . $target['full_name'] . ' (#' . $patientId . ') at ' . date('Y-m-d H:i:s') . '.',
    ];
    header('Location: patients.php');
    exit();
}

$activePatient = null;
foreach ($validPatients as $vp) {
    if ((int)$vp['id'] === $selectedId) {
        $activePatient = $vp;
        break;
    }
}

$rawAllergies = trim((string)($activePatient['allergies'] ?? ''));
$hasRealAllergies = ($rawAllergies !== '' && strcasecmp($rawAllergies, 'None') !== 0 && strcasecmp($rawAllergies, 'N/A') !== 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prescription Manager - Doctor Portal</title>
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
                <a href="index.php" class="btn btn-outline-light btn-sm me-2">Dashboard</a>
                <a href="patients.php" class="btn btn-outline-light btn-sm me-2">Patients</a>
                <a href="schedule.php" class="btn btn-outline-light btn-sm me-2">Schedule</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">Sign out</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="mb-4">
            <a href="index.php" class="btn btn-sm btn-outline-secondary mb-2">&larr; Back to Doctor Dashboard</a>
            <h1 class="h3 text-success mb-1">Prescription Manager</h1>
            <p class="text-muted mb-0">Manage active medications, allergies, and diagnoses for valid patient records.</p>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type'] ?? 'info') ?> border-0 shadow-sm">
                <?= htmlspecialchars($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <?php if (empty($validPatients)): ?>
            <div class="alert alert-info border-0 shadow-sm">No valid patient records available for prescription management.</div>
        <?php else: ?>
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-3">
                    <form method="GET" action="prescriptions.php" class="row g-2 align-items-end">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold mb-1" for="patient_select">Select Valid Patient</label>
                            <select id="patient_select" name="patient_id" class="form-select">
                                <?php foreach ($validPatients as $vp): ?>
                                    <option value="<?= (int)$vp['id'] ?>" <?= (int)$vp['id'] === $selectedId ? 'selected' : '' ?>>
                                        #<?= (int)$vp['id'] ?> · <?= htmlspecialchars((string)$vp['full_name']) ?> (DOB: <?= htmlspecialchars((string)$vp['date_of_birth']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-outline-success">Load Patient</button>
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($activePatient): ?>
                <div class="card shadow-sm border-0">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 pb-3 mb-3 border-bottom">
                            <div>
                                <div class="d-flex align-items-center gap-2">
                                    <h2 class="h5 mb-0"><?= htmlspecialchars((string)$activePatient['full_name']) ?></h2>
                                    <span class="badge bg-success">Valid</span>
                                    <span class="badge bg-light text-dark border">#<?= (int)$activePatient['id'] ?></span>
                                </div>
                                <div class="small text-muted mt-1">
                                    DOB: <strong><?= htmlspecialchars((string)($activePatient['date_of_birth'] ?? 'N/A')) ?></strong>
                                    · Last Activity: <strong><?= htmlspecialchars((string)($activePatient['updated_at'] ?? ($activePatient['created_at'] ?? 'N/A'))) ?></strong>
                                </div>
                            </div>
                            <div class="small text-muted">
                                Updating as: <strong><?= htmlspecialchars($doctorLabel) ?></strong>
                            </div>
                        </div>

                        <?php if ($hasRealAllergies): ?>
                            <div class="alert alert-danger py-2 small mb-3">
                                <strong>Allergy Alert:</strong> <?= htmlspecialchars($rawAllergies) ?> — verify before prescribing.
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="prescriptions.php?patient_id=<?= (int)$activePatient['id'] ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="patient_id" value="<?= (int)$activePatient['id'] ?>">

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="diagnosis">Diagnosis</label>
                                    <input id="diagnosis" type="text" name="diagnosis" class="form-control"
                                           placeholder="e.g., Overfatigue, Acute pharyngitis"
                                           value="<?= htmlspecialchars((string)($activePatient['diagnosis'] ?? '')) ?>">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="allergies">Known Allergies</label>
                                    <input id="allergies" type="text" name="allergies" class="form-control"
                                           placeholder="None, or list allergies (e.g., Penicillin)"
                                           value="<?= htmlspecialchars((string)($activePatient['allergies'] ?? '')) ?>">
                                </div>

                                <div class="col-12">
                                    <div class="p-3 rounded bg-light border mb-2">
                                        <div class="small fw-semibold text-success mb-2">Quick-Fill Dosage &amp; Schedule Helper</div>
                                        <div class="row g-2 align-items-end">
                                            <div class="col-md-3">
                                                <label class="form-label small mb-1" for="qf_med">Medication</label>
                                                <input id="qf_med" type="text" class="form-control form-control-sm" placeholder="e.g., Vitamin C">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label small mb-1" for="qf_dose">Dosage</label>
                                                <input id="qf_dose" type="text" class="form-control form-control-sm" list="common-dosages" placeholder="e.g., 500mg">
                                                <datalist id="common-dosages">
                                                    <option value="250mg">
                                                    <option value="500mg">
                                                    <option value="1000mg">
                                                    <option value="1 tablet">
                                                    <option value="5mL">
                                                </datalist>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label small mb-1" for="qf_schedule">Schedule / Timing</label>
                                                <select id="qf_schedule" class="form-select form-select-sm">
                                                    <option value="">Select schedule...</option>
                                                    <option value="Once daily in the morning">Once daily in the morning</option>
                                                    <option value="Once daily after breakfast">Once daily after breakfast</option>
                                                    <option value="Twice daily (every 12 hours)">Twice daily (every 12 hours)</option>
                                                    <option value="Three times daily after meals">Three times daily after meals</option>
                                                    <option value="Every 8 hours as needed for symptoms">Every 8 hours as needed for symptoms</option>
                                                    <option value="At bedtime">At bedtime</option>
                                                </select>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label small mb-1" for="qf_duration">Duration</label>
                                                <input id="qf_duration" type="text" class="form-control form-control-sm" list="common-durations" placeholder="e.g., for 7 days">
                                                <datalist id="common-durations">
                                                    <option value="for 3 days">
                                                    <option value="for 5 days">
                                                    <option value="for 7 days">
                                                    <option value="for 14 days">
                                                    <option value="ongoing">
                                                </datalist>
                                            </div>
                                            <div class="col-md-2 d-grid">
                                                <button type="button" id="add-rx-line" class="btn btn-sm btn-outline-success">
                                                    + Add Line
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <label class="form-label fw-semibold" for="medications">Active Medications &amp; Dosage Instructions</label>
                                    <textarea id="medications" name="medications" rows="5" class="form-control"
                                              placeholder="One medication per line with dose and schedule (e.g., Vitamin C — 500mg — Once daily after breakfast — for 7 days)"><?= htmlspecialchars((string)($activePatient['medications'] ?? '')) ?></textarea>
                                    <div class="form-text">
                                        Use the helper above to append formatted lines, or type/edit directly in the box.
                                    </div>
                                </div>
                            </div>

                            <div class="mt-4 d-flex gap-2">
                                <button type="submit" class="btn btn-success">Save Prescription Profile</button>
                                <a href="patients.php" class="btn btn-outline-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const addBtn = document.getElementById('add-rx-line');
            const medInput = document.getElementById('qf_med');
            const doseInput = document.getElementById('qf_dose');
            const schedInput = document.getElementById('qf_schedule');
            const durInput = document.getElementById('qf_duration');
            const textarea = document.getElementById('medications');

            if (!addBtn || !medInput || !textarea) return;

            addBtn.addEventListener('click', function () {
                const med = medInput.value.trim();
                const dose = doseInput.value.trim();
                const sched = schedInput.value.trim();
                const dur = durInput.value.trim();

                if (!med) {
                    medInput.focus();
                    return;
                }

                const parts = [med];
                if (dose) parts.push(dose);
                if (sched) parts.push(sched);
                if (dur) parts.push(dur);

                const line = parts.join(' — ');
                const current = textarea.value;
                textarea.value = current.trim() === ''
                    ? line
                    : current.replace(/\s+$/, '') + '\n' + line;

                medInput.value = '';
                doseInput.value = '';
                schedInput.selectedIndex = 0;
                durInput.value = '';
                medInput.focus();
            });
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>