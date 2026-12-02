<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['USERID']) || !in_array($_SESSION['ROLE'] ?? '', ['Patient', 'User'], true)) {
    header('Location: ../index.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

$uid = (int)$_SESSION['USERID'];
$patientObj = new Patient($pdo);
$accountInfo = $patientObj->displayPatientInfo($uid);
$clinicalRecord = $patientObj->getLinkedClinicalRecord($uid);
$doctors = $patientObj->getDoctorsList();

$displayName = ucwords(strtolower(htmlspecialchars($accountInfo['username'] ?? ($_SESSION['USERNAME'] ?? 'Patient'))));

$appointments = [];
if ($clinicalRecord) {
    try {
        $hasAppointmentsTable = (bool)$pdo->query("SHOW TABLES LIKE 'appointments'")->fetch();
        if ($hasAppointmentsTable) {
            $stmt = $pdo->prepare("
                SELECT * FROM appointments
                WHERE patient_id = ?
                ORDER BY id DESC
            ");
            $stmt->execute([(int)$clinicalRecord['id']]);
            $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Throwable $e) {
        $appointments = [];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointments - CareStash Health</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/medical.css" rel="stylesheet">
    <script src="../assets/js/medical-theme.js" defer></script>
</head>
<body class="bg-light">

    <nav class="navbar navbar-expand-lg navbar-dark bg-success shadow-sm mb-4">
        <div class="container-fluid px-3 px-lg-4 portal-navbar-content">
            <a class="navbar-brand fw-bold" href="index.php">CareStash Health</a>
            <div class="d-flex align-items-center portal-navbar-actions">
                <span class="text-white me-3 small">
                    Logged in as: <strong><?= $displayName ?></strong>
                </span>
                <a href="index.php" class="btn btn-outline-light btn-sm me-2">Portal Home</a>
                <a href="../profile.php" class="btn btn-outline-light btn-sm me-2">Account Settings</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">Sign out</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="mb-4">
            <a href="index.php" class="btn btn-sm btn-outline-secondary mb-2">&larr; Back to Portal Home</a>
            <h1 class="h3 text-success mb-1">Appointments &amp; Doctor Availability</h1>
            <p class="text-muted mb-0">Check upcoming visits and current doctor schedules.</p>
        </div>

        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body p-4">
                <h2 class="h5 mb-3">My Appointments</h2>
                <?php if (!$clinicalRecord): ?>
                    <p class="text-muted small mb-0">Link your patient record at the clinic to view personal appointments.</p>
                <?php elseif (!empty($appointments)): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Doctor</th>
                                    <th>Notes</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($appointments as $appt): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($appt['appointment_date'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($appt['appointment_time'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($appt['doctor_name'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($appt['notes'] ?? '') ?></td>
                                        <td><span class="badge bg-success"><?= htmlspecialchars($appt['status'] ?? 'Scheduled') ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php elseif (!empty($clinicalRecord['admission_date'])): ?>
                    <p class="mb-0 small">
                        <strong>Recorded Admission / Visit Date:</strong> <?= htmlspecialchars($clinicalRecord['admission_date']) ?>
                        <?php if (!empty($clinicalRecord['doctor_name'])): ?>
                            — <strong><?= htmlspecialchars($clinicalRecord['doctor_name']) ?></strong>
                        <?php endif; ?>
                    </p>
                <?php else: ?>
                    <p class="text-muted small mb-0">No appointments scheduled yet.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h2 class="h5 mb-3">Doctor Availability</h2>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-2">
                        <thead>
                            <tr>
                                <th>Doctor</th>
                                <th>Status</th>
                                <th>Clinic</th>
                                <th>Regular Hours</th>
                                <th>Updates</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($doctors)): ?>
                                <tr>
                                    <td colspan="5" class="text-muted text-center py-3">No doctor records found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($doctors as $doc): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($doc['full_name'] ?? $doc['name'] ?? $doc['username'] ?? 'Doctor') ?></td>
                                        <td><span class="badge bg-secondary"><?= htmlspecialchars($doc['availability_status'] ?? 'Status not set') ?></span></td>
                                        <td><?= htmlspecialchars($doc['clinic_room'] ?? 'Not provided') ?></td>
                                        <td><?= htmlspecialchars($doc['regular_hours'] ?? 'Not posted') ?></td>
                                        <td><?= htmlspecialchars($doc['availability_note'] ?? 'No planned absence posted') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <p class="text-muted small mb-0">
                    Availability is maintained by doctors and may change. Contact the clinic to confirm before visiting.
                </p>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>