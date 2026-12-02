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
    <title>Prescriptions - CareStash Health</title>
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
            <h1 class="h3 text-success mb-1">Prescriptions</h1>
            <p class="text-muted mb-0">Active medication profile and allergy precautions.</p>
        </div>

        <?php if (!$clinicalRecord): ?>
            <div class="alert alert-info border-0 shadow-sm">
                Your account is not yet linked to a patient record. Please contact the clinic to verify and link your account.
            </div>
        <?php else: ?>
            <?php if (!empty(trim((string)($clinicalRecord['allergies'] ?? '')))): ?>
                <div class="alert alert-warning border-0 shadow-sm mb-4">
                    <strong>Allergy Notice:</strong> <?= htmlspecialchars($clinicalRecord['allergies']) ?>
                </div>
            <?php endif; ?>

            <div class="card shadow-sm border-0">
                <div class="card-body p-4">
                    <h2 class="h5 mb-1">Active Medications</h2>
                    <p class="text-muted small mb-3">
                        Attending Doctor: <strong><?= htmlspecialchars($clinicalRecord['doctor_name'] ?: 'Not specified') ?></strong>
                    </p>
                    <div class="p-3 rounded bg-light border">
                        <?php if (!empty(trim((string)($clinicalRecord['medications'] ?? '')))): ?>
                            <?= nl2br(htmlspecialchars($clinicalRecord['medications'])) ?>
                        <?php else: ?>
                            <span class="text-muted">No active medications recorded.</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>