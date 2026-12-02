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

$uid = (int)$_SESSION['USERID'];
$displayName = ucwords(strtolower(htmlspecialchars((string)($_SESSION['USERNAME'] ?? 'Doctor'))));

$userCols = [];
try {
    $userCols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $userCols = [];
}

$hasAvailStatus = in_array('availability_status', $userCols, true);
$hasClinicRoom = in_array('clinic_room', $userCols, true);
$hasRegularHours = in_array('regular_hours', $userCols, true);
$hasAvailNote = in_array('availability_note', $userCols, true);

$uStmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$uStmt->execute([$uid]);
$currentDoc = $uStmt->fetch(PDO::FETCH_ASSOC) ?: [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_availability') {
    $postedToken = $_POST['csrf_token'] ?? '';
    $status = trim((string)($_POST['availability_status'] ?? 'Available'));
    $room = trim((string)($_POST['clinic_room'] ?? ''));
    $hours = trim((string)($_POST['regular_hours'] ?? ''));
    $note = trim((string)($_POST['availability_note'] ?? ''));

    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Session expired. Reload and try again.'];
    } else {
        $sets = [];
        $params = [];
        if ($hasAvailStatus) {
            $sets[] = "availability_status = ?";
            $params[] = $status;
        }
        if ($hasClinicRoom) {
            $sets[] = "clinic_room = ?";
            $params[] = $room;
        }
        if ($hasRegularHours) {
            $sets[] = "regular_hours = ?";
            $params[] = $hours;
        }
        if ($hasAvailNote) {
            $sets[] = "availability_note = ?";
            $params[] = $note;
        }

        if (!empty($sets)) {
            $params[] = $uid;
            $sql = "UPDATE users SET " . implode(', ', $sets) . " WHERE id = ?";
            $pdo->prepare($sql)->execute($params);
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Availability updated at ' . date('Y-m-d H:i:s') . '.'];
        } else {
            $_SESSION['flash'] = ['type' => 'info', 'message' => 'Availability columns are not yet added to users; schedule saved in session.'];
            $_SESSION['doc_temp_availability'] = [
                'status' => $status,
                'room' => $room,
                'hours' => $hours,
                'note' => $note,
            ];
        }
    }

    header('Location: schedule.php');
    exit();
}

$uStmt->execute([$uid]);
$currentDoc = $uStmt->fetch(PDO::FETCH_ASSOC) ?: $currentDoc;
$tempAvail = $_SESSION['doc_temp_availability'] ?? [];

$appointments = [];
try {
    if ($pdo->query("SHOW TABLES LIKE 'appointments'")->fetch()) {
        $appointments = $pdo->query("SELECT * FROM appointments ORDER BY id DESC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $appointments = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointment Schedule - Doctor Portal</title>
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
                <a href="prescriptions.php" class="btn btn-outline-light btn-sm me-2">Prescriptions</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">Sign out</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="mb-4">
            <a href="index.php" class="btn btn-sm btn-outline-secondary mb-2">&larr; Back to Doctor Dashboard</a>
            <h1 class="h3 text-success mb-1">Appointment Schedule &amp; Availability</h1>
            <p class="text-muted mb-0">Manage your live clinic availability and check scheduled appointments.</p>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type'] ?? 'info') ?> border-0 shadow-sm">
                <?= htmlspecialchars($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body p-4">
                <h2 class="h5 mb-3">My Availability</h2>
                <form method="POST" action="schedule.php" class="row g-3">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="update_availability">

                    <?php $curStatus = (string)($currentDoc['availability_status'] ?? ($tempAvail['status'] ?? 'Available')); ?>
                    <div class="col-md-3">
                        <label class="form-label" for="availability_status">Status</label>
                        <select id="availability_status" name="availability_status" class="form-select">
                            <?php foreach (['Available', 'Busy', 'On Leave'] as $st): ?>
                                <option value="<?= $st ?>" <?= $curStatus === $st ? 'selected' : '' ?>><?= $st ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label" for="clinic_room">Clinic / Room</label>
                        <input id="clinic_room" type="text" name="clinic_room" class="form-control"
                               value="<?= htmlspecialchars((string)($currentDoc['clinic_room'] ?? ($tempAvail['room'] ?? ''))) ?>"
                               placeholder="e.g., Room 204">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label" for="regular_hours">Regular Hours</label>
                        <input id="regular_hours" type="text" name="regular_hours" class="form-control"
                               value="<?= htmlspecialchars((string)($currentDoc['regular_hours'] ?? ($tempAvail['hours'] ?? ''))) ?>"
                               placeholder="e.g., Mon–Fri 9AM–4PM">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label" for="availability_note">Schedule Note</label>
                        <input id="availability_note" type="text" name="availability_note" class="form-control"
                               value="<?= htmlspecialchars((string)($currentDoc['availability_note'] ?? ($tempAvail['note'] ?? ''))) ?>"
                               placeholder="e.g., Out on rounds">
                    </div>

                    <div class="col-12">
                        <button type="submit" class="btn btn-success">Update Availability</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h2 class="h5 mb-3">Scheduled Appointments</h2>
                <?php if (empty($appointments)): ?>
                    <p class="text-muted small mb-0">No appointments in the schedule yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Patient ID</th>
                                    <th>Notes</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($appointments as $appt): ?>
                                    <tr>
                                        <td><?= htmlspecialchars((string)($appt['appointment_date'] ?? '')) ?></td>
                                        <td><?= htmlspecialchars((string)($appt['appointment_time'] ?? '')) ?></td>
                                        <td>#<?= (int)($appt['patient_id'] ?? 0) ?></td>
                                        <td><?= htmlspecialchars((string)($appt['notes'] ?? '')) ?></td>
                                        <td><span class="badge bg-success"><?= htmlspecialchars((string)($appt['status'] ?? 'Scheduled')) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>