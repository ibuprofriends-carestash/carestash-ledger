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

$displayName = ucwords(strtolower(htmlspecialchars($accountInfo['username'] ?? ($_SESSION['USERNAME'] ?? 'Patient'))));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Dashboard - CareStash Health</title>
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
                <a href="../documents.php" class="btn btn-outline-light btn-sm me-2">Medical documents</a>
                <a href="../profile.php" class="btn btn-outline-light btn-sm me-2">Account Settings</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">Sign out</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="row">
            <div class="col-md-12">
                <div class="card shadow-sm border-0">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                            <div>
                                <h1 class="h3 text-success mb-2">Welcome to your Patient Portal</h1>
                                <p class="text-muted mb-0">Manage your health records, view medical history, and track prescriptions securely.</p>
                            </div>
                            <?php if ($clinicalRecord): ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                                    Linked Record #<?= (int)$clinicalRecord['id'] ?>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-dark border border-warning-subtle px-3 py-2">
                                    Record Not Yet Linked
                                </span>
                            <?php endif; ?>
                        </div>

                        <hr class="my-4">

                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="portal-feature h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <h5 class="h6 text-dark fw-bold">My Medical Records</h5>
                                        <p class="text-muted small mb-2">View your clinical history and notes.</p>
                                    </div>
                                    <div>
                                        <a href="records.php" class="btn btn-sm btn-outline-success">View Records</a>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="portal-feature h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <h5 class="h6 text-dark fw-bold">Prescriptions</h5>
                                        <p class="text-muted small mb-2">Check active medication profiles.</p>
                                    </div>
                                    <div>
                                        <a href="prescriptions.php" class="btn btn-sm btn-outline-success">View Prescriptions</a>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="portal-feature h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <h5 class="h6 text-dark fw-bold">Appointments</h5>
                                        <p class="text-muted small mb-2">Check upcoming doctor visits.</p>
                                    </div>
                                    <div>
                                        <a href="appointments.php" class="btn btn-sm btn-outline-success">View Schedule</a>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>