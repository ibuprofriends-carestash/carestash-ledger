<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Manila');

$role = (string)($_SESSION['ROLE'] ?? '');
if (!isset($_SESSION['USERID']) || !in_array($role, ['Patient', 'User'], true)) {
    header('Location: ../index.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../includes/patient_link.php';

function parsePrescriptionRow(string $rawLine, string $fallbackLabel = ''): array
{
    $line = trim($rawLine);
    $label = trim($fallbackLabel);

    if (preg_match('/^\[([^\]]+)\]\s*(.+)$/', $line, $m)) {
        $label = trim($m[1]);
        $line = trim($m[2]);
    }

    // Split on em-dash (—), en-dash (–), or spaced hyphen ( - )
    $parts = preg_split('/\s*(?:—|–|\s-\s)\s*/u', $line) ?: [$line];
    $parts = array_values(array_map('trim', $parts));

    return [
        'label'      => $label !== '' ? $label : 'General',
        'medication' => $parts[0] ?? '',
        'dosage'     => $parts[1] ?? '—',
        'intervals'  => $parts[2] ?? '—',
        'duration'   => $parts[3] ?? '—',
        'raw'        => trim($rawLine),
    ];
}

$uid = (int)$_SESSION['USERID'];
$sessionUsername = (string)($_SESSION['USERNAME'] ?? 'Patient');

$patientObj = new Patient($pdo);
$accountInfo = $patientObj->displayPatientInfo($uid);
$clinicalRecord = $patientObj->getLinkedClinicalRecord($uid);

if (!$clinicalRecord) {
    $clinicalRecord = resolvePatientRecordForUser($pdo, $uid, $sessionUsername);
}

$displayName = ucwords(strtolower(htmlspecialchars($accountInfo['username'] ?? $sessionUsername)));
$patientId = $clinicalRecord ? (int)$clinicalRecord['id'] : 0;

$activeTab = strtolower(trim((string)($_GET['tab'] ?? 'overview')));
if (!in_array($activeTab, ['overview', 'records', 'prescriptions', 'appointments'], true)) {
    $activeTab = 'overview';
}

$hasVisitsTable = carestashTableExists($pdo, 'patient_visits');
$hasAppointmentsTable = carestashTableExists($pdo, 'appointments');

// Visits / Medical History
$visits = [];
if ($patientId > 0 && $hasVisitsTable && in_array($activeTab, ['records', 'appointments'], true)) {
    $vStmt = $pdo->prepare("
        SELECT id, visit_date, chief_complaint, diagnosis, clinical_notes, medications_prescribed, doctor_name
        FROM patient_visits
        WHERE patient_id = ?
        ORDER BY visit_date DESC, id DESC
    ");
    $vStmt->execute([$patientId]);
    $visits = $vStmt->fetchAll(PDO::FETCH_ASSOC);
}

// Active Prescriptions parsed into table columns
$prescriptions = [];
if ($clinicalRecord) {
    $defaultDx = trim((string)($clinicalRecord['diagnosis'] ?? ''));
    foreach (preg_split('/\r\n|\r|\n/', (string)($clinicalRecord['medications'] ?? '')) ?: [] as $line) {
        $clean = trim($line);
        if ($clean !== '' && !preg_match('/^\[Removed Medications/i', $clean)) {
            $prescriptions[] = parsePrescriptionRow($clean, $defaultDx);
        }
    }
}

// Appointments
$appointments = [];
$hasApptTimeCol = false;

if ($activeTab === 'appointments' && $clinicalRecord) {
    if ($patientId > 0 && $hasAppointmentsTable) {
        $colStmt = $pdo->query("SHOW COLUMNS FROM `appointments`");
        $apptCols = [];
        foreach ($colStmt->fetchAll(PDO::FETCH_ASSOC) as $cRow) {
            if (!empty($cRow['Field'])) {
                $apptCols[strtolower((string)$cRow['Field'])] = (string)$cRow['Field'];
            }
        }

        $patientFkCol = $apptCols['patient_id'] ?? null;
        $dateCol = $apptCols['appointment_date'] ?? ($apptCols['visit_date'] ?? ($apptCols['schedule_date'] ?? ($apptCols['date'] ?? null)));
        $timeCol = $apptCols['appointment_time'] ?? ($apptCols['visit_time'] ?? ($apptCols['schedule_time'] ?? ($apptCols['time'] ?? null)));
        $reasonCol = $apptCols['reason'] ?? ($apptCols['chief_complaint'] ?? ($apptCols['notes'] ?? ($apptCols['purpose'] ?? ($apptCols['diagnosis'] ?? null))));
        $statusCol = $apptCols['status'] ?? ($apptCols['appointment_status'] ?? null);
        $doctorCol = $apptCols['doctor_name'] ?? ($apptCols['physician_name'] ?? ($apptCols['doctor'] ?? null));

        $hasApptTimeCol = ($timeCol !== null);

        if ($patientFkCol !== null) {
            $selectParts = [];
            $selectParts[] = $dateCol ? "`{$dateCol}` AS appt_date" : "'' AS appt_date";
            $selectParts[] = $timeCol ? "`{$timeCol}` AS appt_time" : "'' AS appt_time";
            $selectParts[] = $reasonCol ? "`{$reasonCol}` AS appt_reason" : "'Clinic Appointment' AS appt_reason";
            $selectParts[] = $statusCol ? "`{$statusCol}` AS appt_status" : "'Scheduled' AS appt_status";
            $selectParts[] = $doctorCol ? "`{$doctorCol}` AS appt_doctor" : "'Attending Doctor' AS appt_doctor";

            $orderBy = $dateCol ? "ORDER BY `{$dateCol}` DESC, `id` DESC" : "ORDER BY `id` DESC";
            $aSql = "SELECT " . implode(", ", $selectParts) . " FROM `appointments` WHERE `{$patientFkCol}` = ? {$orderBy}";
            $aStmt = $pdo->prepare($aSql);
            $aStmt->execute([$patientId]);

            foreach ($aStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $appointments[] = [
                    'appointment_date' => (string)($row['appt_date'] ?? ''),
                    'appointment_time' => (string)($row['appt_time'] ?? ''),
                    'reason'           => (string)($row['appt_reason'] ?? 'Clinic Appointment'),
                    'status'           => (string)($row['appt_status'] ?? 'Scheduled'),
                    'doctor_name'      => (string)($row['appt_doctor'] ?? ($clinicalRecord['doctor_name'] ?? 'Attending Doctor')),
                ];
            }
        }
    }

    if (empty($appointments)) {
        if (!empty($clinicalRecord['admission_date'])) {
            $appointments[] = [
                'appointment_date' => (string)$clinicalRecord['admission_date'],
                'appointment_time' => '',
                'reason'           => (string)($clinicalRecord['diagnosis'] ?: 'Clinic Consultation'),
                'status'           => (string)($clinicalRecord['record_status'] ?? 'Scheduled'),
                'doctor_name'      => (string)($clinicalRecord['doctor_name'] ?? 'Attending Doctor'),
            ];
        }
        foreach ($visits as $v) {
            $appointments[] = [
                'appointment_date' => (string)$v['visit_date'],
                'appointment_time' => '',
                'reason'           => (string)($v['chief_complaint'] ?: ($v['diagnosis'] ?: 'Follow-up Visit')),
                'status'           => 'Completed',
                'doctor_name'      => (string)($v['doctor_name'] ?? 'Attending Doctor'),
            ];
        }
    }
}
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
                <a href="../profile.php" class="btn btn-outline-light btn-sm me-2">Account Settings</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">Sign out</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="row g-4">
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
                                        <p class="text-muted small mb-2">
                                            <?= $clinicalRecord
                                                ? 'Diagnosis: ' . htmlspecialchars((string)($clinicalRecord['diagnosis'] ?: 'None recorded'))
                                                : 'View your clinical history and notes.' ?>
                                        </p>
                                    </div>
                                    <div>
                                        <a href="index.php?tab=records" class="btn btn-sm <?= $activeTab === 'records' ? 'btn-success' : 'btn-outline-success' ?>">
                                            View Records
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="portal-feature h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <h5 class="h6 text-dark fw-bold">Prescriptions</h5>
                                        <p class="text-muted small mb-2">
                                            <?= $clinicalRecord
                                                ? count($prescriptions) . ' active medication item(s)'
                                                : 'Check active medication profiles.' ?>
                                        </p>
                                    </div>
                                    <div>
                                        <a href="index.php?tab=prescriptions" class="btn btn-sm <?= $activeTab === 'prescriptions' ? 'btn-success' : 'btn-outline-success' ?>">
                                            View Prescriptions
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="portal-feature h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <h5 class="h6 text-dark fw-bold">Appointments</h5>
                                        <p class="text-muted small mb-2">
                                            <?= ($clinicalRecord && !empty($clinicalRecord['admission_date']))
                                                ? 'Latest visit: ' . htmlspecialchars((string)$clinicalRecord['admission_date'])
                                                : 'Check upcoming doctor visits.' ?>
                                        </p>
                                    </div>
                                    <div>
                                        <a href="index.php?tab=appointments" class="btn btn-sm <?= $activeTab === 'appointments' ? 'btn-success' : 'btn-outline-success' ?>">
                                            View Schedule
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!$clinicalRecord): ?>
                <div class="col-md-12">
                    <div class="alert alert-info border-0 shadow-sm mb-0">
                        Your account is active, and your clinical record will appear here automatically once your doctor logs your record.
                    </div>
                </div>
            <?php elseif ($activeTab === 'records'): ?>
                <div class="col-md-12">
                    <div class="card shadow-sm border-0">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <h2 class="h5 text-success mb-0">My Medical Records</h2>
                                <a href="index.php" class="btn btn-sm btn-outline-secondary">Back to Overview</a>
                            </div>

                            <dl class="row small mb-0">
                                <dt class="col-sm-3 text-muted">Patient Name</dt>
                                <dd class="col-sm-9 fw-semibold"><?= htmlspecialchars((string)($clinicalRecord['full_name'] ?? '')) ?></dd>

                                <dt class="col-sm-3 text-muted">Diagnosis</dt>
                                <dd class="col-sm-9"><?= htmlspecialchars((string)($clinicalRecord['diagnosis'] ?: 'None recorded')) ?></dd>

                                <dt class="col-sm-3 text-muted">Known Allergies</dt>
                                <dd class="col-sm-9"><?= htmlspecialchars((string)($clinicalRecord['allergies'] ?: 'None')) ?></dd>

                                <dt class="col-sm-3 text-muted">Clinical Notes</dt>
                                <dd class="col-sm-9 mb-0"><?= nl2br(htmlspecialchars((string)($clinicalRecord['notes'] ?: 'None recorded'))) ?></dd>
                            </dl>

                            <?php if (!empty($visits)): ?>
                                <h3 class="h6 text-muted text-uppercase fw-bold mt-4 mb-2">Consultation &amp; Visit History</h3>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered align-middle small mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Visit Date</th>
                                                <th>Chief Complaint</th>
                                                <th>Diagnosis</th>
                                                <th>Doctor</th>
                                                <th>Notes</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($visits as $v): ?>
                                                <tr>
                                                    <td class="text-nowrap"><?= htmlspecialchars((string)$v['visit_date']) ?></td>
                                                    <td><?= htmlspecialchars((string)($v['chief_complaint'] ?? '')) ?></td>
                                                    <td><?= htmlspecialchars((string)($v['diagnosis'] ?? '')) ?></td>
                                                    <td class="text-nowrap"><?= htmlspecialchars((string)($v['doctor_name'] ?? '')) ?></td>
                                                    <td><?= nl2br(htmlspecialchars((string)($v['clinical_notes'] ?? ''))) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php elseif ($activeTab === 'prescriptions'): ?>
                <div class="col-md-12">
                    <div class="card shadow-sm border-0">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <h2 class="h5 text-success mb-0">Active Prescriptions</h2>
                                <a href="index.php" class="btn btn-sm btn-outline-secondary">Back to Overview</a>
                            </div>

                            <?php if (empty($prescriptions)): ?>
                                <p class="text-muted small mb-0">No active prescriptions listed on your record.</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle small mb-0">
                                        <thead class="table-light text-uppercase text-muted">
                                            <tr>
                                                <th>#</th>
                                                <th>Label / Diagnosis</th>
                                                <th>Medication</th>
                                                <th>Dosage</th>
                                                <th>Intervals</th>
                                                <th>Duration</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($prescriptions as $idx => $rx): ?>
                                                <tr>
                                                    <td class="text-muted"><?= $idx + 1 ?></td>
                                                    <td>
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                            <?= htmlspecialchars($rx['label']) ?>
                                                        </span>
                                                    </td>
                                                    <td class="fw-semibold"><?= htmlspecialchars($rx['medication']) ?></td>
                                                    <td><?= htmlspecialchars($rx['dosage']) ?></td>
                                                    <td><?= htmlspecialchars($rx['intervals']) ?></td>
                                                    <td><?= htmlspecialchars($rx['duration']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php elseif ($activeTab === 'appointments'): ?>
                <div class="col-md-12">
                    <div class="card shadow-sm border-0">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <h2 class="h5 text-success mb-0">Appointments &amp; Visits</h2>
                                <a href="index.php" class="btn btn-sm btn-outline-secondary">Back to Overview</a>
                            </div>

                            <?php if (empty($appointments)): ?>
                                <p class="text-muted small mb-0">No appointments scheduled or recorded yet.</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle small mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Date</th>
                                                <?php if ($hasApptTimeCol): ?>
                                                    <th>Time</th>
                                                <?php endif; ?>
                                                <th>Reason / Diagnosis</th>
                                                <th>Doctor</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($appointments as $appt): ?>
                                                <tr>
                                                    <td class="text-nowrap fw-semibold"><?= htmlspecialchars((string)($appt['appointment_date'] ?? '')) ?></td>
                                                    <?php if ($hasApptTimeCol): ?>
                                                        <td class="text-nowrap"><?= htmlspecialchars((string)($appt['appointment_time'] ?? '')) ?></td>
                                                    <?php endif; ?>
                                                    <td><?= htmlspecialchars((string)($appt['reason'] ?? '')) ?></td>
                                                    <td class="text-nowrap"><?= htmlspecialchars((string)($appt['doctor_name'] ?? '')) ?></td>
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
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>