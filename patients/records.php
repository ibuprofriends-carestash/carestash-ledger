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
    <title>My Medical Records - CareStash Health</title>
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
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <a href="index.php" class="btn btn-sm btn-outline-secondary mb-2">&larr; Back to Portal Home</a>
                <h1 class="h3 text-success mb-1">My Medical Records</h1>
                <p class="text-muted mb-0">Verified patient profile and clinical summary on file.</p>
            </div>
            <a href="index.php?tab=documents" class="btn btn-outline-success btn-sm">Medical Documents</a>
            <?php if ($clinicalRecord): ?>
                <button type="button" onclick="window.print()" class="btn btn-outline-success btn-sm">Print Summary</button>
            <?php endif; ?>
        </div>

        <?php if (!$clinicalRecord): ?>
            <div class="alert alert-info border-0 shadow-sm">
                Your account is not yet linked to a patient record. Please contact the clinic to verify and link your account.
            </div>
        <?php else: ?>
            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h2 class="h5 mb-0">Patient Profile</h2>
                                <span class="badge bg-success">Valid</span>
                            </div>
                            <dl class="row mb-0 small">
                                <dt class="col-5 text-muted mb-2">Record #</dt>
                                <dd class="col-7 mb-2 fw-semibold"><?= (int)$clinicalRecord['id'] ?></dd>

                                <dt class="col-5 text-muted mb-2">Full Name</dt>
                                <dd class="col-7 mb-2 fw-semibold"><?= htmlspecialchars($clinicalRecord['full_name']) ?></dd>

                                <dt class="col-5 text-muted mb-2">Date of Birth</dt>
                                <dd class="col-7 mb-2"><?= htmlspecialchars($clinicalRecord['date_of_birth']) ?></dd>

                                <dt class="col-5 text-muted mb-2">Gender</dt>
                                <dd class="col-7 mb-2"><?= htmlspecialchars($clinicalRecord['gender']) ?></dd>

                                <dt class="col-5 text-muted mb-2">Blood Type</dt>
                                <dd class="col-7 mb-2"><?= htmlspecialchars($clinicalRecord['blood_type'] ?: 'Not recorded') ?></dd>

                                <dt class="col-5 text-muted mb-2">Contact</dt>
                                <dd class="col-7 mb-2"><?= htmlspecialchars($clinicalRecord['contact_number'] ?: 'Not provided') ?></dd>

                                <dt class="col-5 text-muted mb-0">Address</dt>
                                <dd class="col-7 mb-0"><?= htmlspecialchars($clinicalRecord['address'] ?: 'Not provided') ?></dd>
                            </dl>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-body p-4">
                            <h2 class="h5 mb-3">Clinical Summary</h2>

                            <div class="row g-3 mb-3 small">
                                <div class="col-sm-6">
                                    <div class="p-3 rounded bg-light border">
                                        <span class="text-muted d-block">Attending Doctor</span>
                                        <strong><?= htmlspecialchars($clinicalRecord['doctor_name'] ?: 'Unassigned') ?></strong>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="p-3 rounded bg-light border">
                                        <span class="text-muted d-block">Admission Date</span>
                                        <strong><?= htmlspecialchars($clinicalRecord['admission_date'] ?: 'Not set') ?></strong>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <h3 class="h6 text-muted text-uppercase small fw-bold">Diagnosis</h3>
                                <div class="p-3 rounded bg-light border">
                                    <?= nl2br(htmlspecialchars($clinicalRecord['diagnosis'] ?: 'No diagnosis recorded.')) ?>
                                </div>
                            </div>

                            <div class="mb-3">
                                <h3 class="h6 text-muted text-uppercase small fw-bold">Allergies</h3>
                                <div class="p-3 rounded bg-light border">
                                    <?= nl2br(htmlspecialchars($clinicalRecord['allergies'] ?: 'No known allergies recorded.')) ?>
                                </div>
                            </div>

                            <div>
                                <h3 class="h6 text-muted text-uppercase small fw-bold">Notes</h3>
                                <div class="p-3 rounded bg-light border">
                                    <?= nl2br(htmlspecialchars($clinicalRecord['notes'] ?: 'No notes on file.')) ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
