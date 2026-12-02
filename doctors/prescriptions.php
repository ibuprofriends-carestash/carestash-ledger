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

$displayName = ucwords(strtolower(htmlspecialchars((string)($_SESSION['USERNAME'] ?? 'Doctor'))));
$doctorLabel = 'Dr. ' . ($_SESSION['USERNAME'] ?? 'Doctor');

$validPatients = $pdo->query("
    SELECT id, full_name, date_of_birth, diagnosis, allergies, medications, notes, updated_at, created_at
    FROM patients
    WHERE record_status = 'Valid'
    ORDER BY full_name ASC, id ASC
")->fetchAll(PDO::FETCH_ASSOC);

$selectedId = isset($_GET['patient_id']) ? (int)$_GET['patient_id'] : (int)($validPatients[0]['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    $patientId = isset($_POST['patient_id']) ? (int)$_POST['patient_id'] : 0;
    $medications = trim((string)($_POST['medications'] ?? ''));
    $allergies = trim((string)($_POST['allergies'] ?? ''));
    $diagnosis = trim((string)($_POST['diagnosis'] ?? ''));

    $selectedId = $patientId;

    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Session expired. Reload and try again.'];
    } elseif ($patientId <= 0) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Please select a valid patient.'];
    } else {
        $check = $pdo->prepare("SELECT id, record_status FROM patients WHERE id = ?");
        $check->execute([$patientId]);
        $target = $check->fetch(PDO::FETCH_ASSOC);

        if (!$target || ($target['record_status'] ?? 'Valid') !== 'Valid') {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Cannot update prescriptions for an invalid or missing record.'];
        } else {
            $stmt = $pdo->prepare("
                UPDATE patients
                SET medications = ?, allergies = ?, diagnosis = ?, doctor_name = ?
                WHERE id = ? AND record_status = 'Valid'
            ");
            $stmt->execute([$medications, $allergies, $diagnosis, $doctorLabel, $patientId]);
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Prescription profile updated at ' . date('Y-m-d H:i:s') . '.'];
        }
    }

    header('Location: prescriptions.php?patient_id=' . $selectedId);
    exit();
}

$activePatient = null;
foreach ($validPatients as $vp) {
    if ((int)$vp['id'] === $selectedId) {
        $activePatient = $vp;
        break;
    }
}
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
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <div>
                                <h2 class="h5 mb-1"><?= htmlspecialchars((string)$activePatient['full_name']) ?> <span class="badge bg-success">Valid</span></h2>
                                <div class="small text-muted">
                                    Last Activity: <?= htmlspecialchars((string)($activePatient['updated_at'] ?? ($activePatient['created_at'] ?? 'N/A'))) ?>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty(trim((string)($activePatient['allergies'] ?? '')))): ?>
                            <div class="alert alert-warning py-2 small">
                                <strong>Recorded Allergies:</strong> <?= htmlspecialchars((string)$activePatient['allergies']) ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="prescriptions.php?patient_id=<?= (int)$activePatient['id'] ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="patient_id" value="<?= (int)$activePatient['id'] ?>">

                            <div class="mb-3">
                                <label class="form-label fw-semibold" for="diagnosis">Diagnosis</label>
                                <input id="diagnosis" type="text" name="diagnosis" class="form-control"
                                       value="<?= htmlspecialchars((string)($activePatient['diagnosis'] ?? '')) ?>">
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold" for="allergies">Known Allergies</label>
                                <input id="allergies" type="text" name="allergies" class="form-control"
                                       placeholder="e.g., Penicillin, NSAIDs"
                                       value="<?= htmlspecialchars((string)($activePatient['allergies'] ?? '')) ?>">
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold" for="medications">Active Medications &amp; Dosage Instructions</label>
                                <textarea id="medications" name="medications" rows="4" class="form-control"
                                          placeholder="List medication name, dosage, frequency, and duration..."><?= htmlspecialchars((string)($activePatient['medications'] ?? '')) ?></textarea>
                            </div>

                            <button type="submit" class="btn btn-success">Save Prescription Profile</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>