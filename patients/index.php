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
$clinicalRecord = resolvePatientRecordForUser($pdo, $uid, $sessionUsername);

$displayName = ucwords(strtolower(htmlspecialchars($accountInfo['username'] ?? $sessionUsername)));
$patientId = $clinicalRecord ? (int)$clinicalRecord['id'] : 0;

$activeTab = strtolower(trim((string)($_GET['tab'] ?? 'overview')));
if (!in_array($activeTab, ['overview', 'records', 'documents', 'prescriptions', 'appointments'], true)) {
    $activeTab = 'overview';
}

if ($activeTab === 'documents') {
    require_once __DIR__ . '/../includes/document_browser.php';
    $documentActor = documentAccount($pdo);
    if (!$documentActor || !in_array($documentActor['role'], ['Patient', 'User'], true)) {
        http_response_code(403);
        exit('Sign in with an active patient account.');
    }
    $documentPageUrl = 'index.php?tab=documents&';
    $documentCreateUrl = null;
    $documentPage = loadDocumentPage($pdo, $documentActor, $documentPageUrl);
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
if ($clinicalRecord && ($clinicalRecord['record_status'] ?? '') === 'Valid') {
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
    <link rel="stylesheet" href="../assets/css/portal-unified.css">
    <script src="../assets/js/medical-theme.js" defer></script>
    <?php if ($activeTab === 'documents'): ?>
        <script src="../assets/js/document-search.js" defer></script>
    <?php endif; ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<style>
body.patient-portal { --pp-bg:#edf2f5; --pp-card:#fff; --pp-text:#203841; --pp-muted:#637580; --pp-line:#dde7e8; --pp-accent:#24765f; --pp-soft:#e3f2ec; background:var(--pp-bg)!important; color:var(--pp-text); margin:0; min-height:100vh; font-family:system-ui,-apple-system,"Segoe UI",sans-serif; }
[data-theme="dark"] body.patient-portal, body.patient-portal[data-theme="dark"], [data-bs-theme="dark"] body.patient-portal, body.patient-portal[data-bs-theme="dark"] { --pp-bg:#11202b; --pp-card:#192c32; --pp-text:#e6f0f3; --pp-muted:#a5bbc4; --pp-line:#344b52; --pp-accent:#83d8bf; --pp-soft:#24483e; }
.pp-layout { display:grid; grid-template-columns:236px minmax(0,1fr); min-height:100vh; }
.pp-sidebar { position:sticky; top:0; height:100vh; display:flex; flex-direction:column; padding:28px 16px 20px; background:var(--pp-card); border-right:1px solid var(--pp-line); }
.pp-brand { padding:0 12px; margin-bottom:42px; text-decoration:none; color:var(--pp-accent); display:block; font-size:25px; font-weight:750; letter-spacing:-1px; }
.pp-brand small { display:block; font-size:12px; letter-spacing:0; font-weight:400; color:var(--pp-muted); }
.pp-label { font-size:10px; font-weight:750; letter-spacing:1.3px; color:var(--pp-muted); margin:0 12px 12px; }
.pp-nav { display:flex; flex-direction:column; gap:7px; }
.pp-nav a,.pp-signout { display:flex; align-items:center; gap:12px; padding:13px 12px; border-radius:9px; color:var(--pp-muted); text-decoration:none; font-size:14px; }
.pp-nav a:hover,.pp-signout:hover,.pp-nav a.active { background:var(--pp-soft); color:var(--pp-accent); }
.pp-nav a.active {font-weight:700;}
.pp-nav i,.pp-signout i {font-size:17px;}
.pp-account { margin-top:auto; padding-top:18px; border-top:1px solid var(--pp-line); }
.pp-avatar { width:42px; height:42px; flex:0 0 42px; display:grid; place-items:center; border-radius:50%; background:var(--pp-soft); color:var(--pp-accent); font-size:19px; }
.pp-account strong { display:block; overflow-wrap:anywhere; font-size:13px; }
.pp-account small {color:var(--pp-muted); font-size:11px;}
.pp-main {min-width:0;}
.pp-topbar { background:var(--pp-card); border-bottom:1px solid var(--pp-line); padding:18px 32px; display:flex; justify-content:space-between; gap:12px; color:var(--pp-muted); font-size:13px; }
.pp-content {max-width:1500px; margin:auto; padding:32px 36px 115px;}
.pp-hero { background:linear-gradient(115deg,#185b4c,#24765f); color:#fff; border-radius:18px; padding:32px; display:flex; justify-content:space-between; align-items:center; gap:20px; margin-bottom:24px; }
.pp-hero h1 {font-size:clamp(24px,3vw,36px); font-weight:750; letter-spacing:-.8px; margin:8px 0; color:white!important;}
.pp-hero p {color:#e3f5ed; margin:0; max-width:620px;}
.pp-hero .pp-hero-icon {font-size:68px; color:#b9e6d6;}
.pp-eyebrow {font-size:11px; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; color:var(--pp-accent);}
.pp-hero .pp-eyebrow {color:#ccebe0;}
.pp-quick {display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:16px; margin-bottom:24px;}
.pp-tile,.patient-portal .card {background:var(--pp-card)!important; color:var(--pp-text)!important; border:1px solid var(--pp-line)!important; border-radius:16px!important; box-shadow:0 5px 20px rgba(30,60,65,.04)!important;}
.pp-tile {padding:22px; text-decoration:none; display:flex; flex-direction:column; gap:12px; min-width:0; transition:transform .18s,border-color .18s;}
.pp-tile:hover {transform:translateY(-2px); border-color:var(--pp-accent)!important;}
.pp-tile-icon {width:44px;height:44px;display:grid;place-items:center;border-radius:12px;background:var(--pp-soft);color:var(--pp-accent);font-size:21px;}
.pp-tile h2 {font-size:17px;font-weight:700;margin:0;color:var(--pp-text);}
.pp-tile p {font-size:13px;color:var(--pp-muted);margin:0;overflow-wrap:anywhere;}
.pp-tile .pp-cta {font-size:13px;font-weight:650;color:var(--pp-accent);margin-top:auto;}
.patient-portal .text-muted {color:var(--pp-muted)!important;}
.patient-portal .text-success {color:var(--pp-accent)!important;}
.patient-portal .table {--bs-table-bg:var(--pp-card);--bs-table-color:var(--pp-text);--bs-table-border-color:var(--pp-line);--bs-table-hover-bg:var(--pp-soft);--bs-table-hover-color:var(--pp-text); color:var(--pp-text);}
.patient-portal .table thead th {background:var(--pp-soft)!important;color:var(--pp-text)!important;font-size:11px;text-transform:uppercase;letter-spacing:.35px;white-space:nowrap;}
.patient-portal .table td,.patient-portal .table th {padding:14px 12px;vertical-align:middle;}
.patient-portal dl dt,.patient-portal dl dd {padding-top:9px;padding-bottom:9px;overflow-wrap:anywhere;}
.portal-status {background:var(--pp-soft);color:var(--pp-text);}
.pp-record {padding:24px;margin-bottom:24px;}
.pp-record h2 {font-size:19px;margin:0;}
.pp-record-grid {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-top:20px;}
.pp-record-grid div {padding:15px;border-radius:10px;background:var(--pp-bg);overflow-wrap:anywhere;}
.pp-record-grid small {display:block;color:var(--pp-muted);margin-bottom:6px;}
.pp-footer {text-align:center;font-size:12px;color:var(--pp-muted);margin-top:32px;}
.pp-menu {display:none;}
.pp-nav a:focus-visible,.pp-tile:focus-visible,.pp-signout:focus-visible {outline:2px solid var(--pp-accent);outline-offset:3px;}
@media(max-width:900px){.pp-layout{grid-template-columns:1fr;}.pp-sidebar{position:static;height:auto;border-right:0;border-bottom:1px solid var(--pp-line);padding:16px;}.pp-brand{margin-bottom:16px;}.pp-nav{flex-direction:row;flex-wrap:wrap;}.pp-account{margin-top:12px;padding-top:10px;display:flex;align-items:center;justify-content:space-between;}.pp-content{padding:24px 18px 110px;}.pp-topbar{padding:14px 18px;}.pp-hero{padding:24px;}}
@media(max-width:580px){.pp-quick,.pp-record-grid{grid-template-columns:1fr;}.pp-hero-icon{display:none;}.pp-hero{padding:22px;}.pp-nav a{padding:9px;font-size:12px;}.pp-topbar{flex-wrap:wrap;}.pp-tile{padding:18px;}}
@media(prefers-reduced-motion:reduce){.pp-tile{transition:none;}}
</style>
</head>
<body class="patient-portal">
<?php
$portalTabs = [
    'overview' => ['Overview', 'bi-grid'],
    'records' => ['Medical Records', 'bi-file-earmark-medical'],
    'documents' => ['Medical Documents', 'bi-folder2-open'],
    'prescriptions' => ['Prescriptions', 'bi-capsule'],
    'appointments' => ['Appointments', 'bi-calendar3'],
];
$recordInvalid = $clinicalRecord && strcasecmp((string)($clinicalRecord['record_status'] ?? ''), 'Invalid') === 0;
?>
<div class="pp-layout">
    <aside class="pp-sidebar">
        <a class="pp-brand" href="index.php">CareStash<small>Health Records</small></a>
        <p class="pp-label">PATIENT PORTAL</p>
        <nav class="pp-nav" aria-label="Patient portal navigation">
            <?php foreach ($portalTabs as $key => $tab): ?>
                <a href="index.php?tab=<?= $key ?>" class="<?= $activeTab === $key ? 'active' : '' ?>" <?= $activeTab === $key ? 'aria-current="page"' : '' ?>>
                    <i class="bi <?= $tab[1] ?>" aria-hidden="true"></i><?= $tab[0] ?>
                </a>
            <?php endforeach; ?>
            <a href="../profile.php"><i class="bi bi-person-gear" aria-hidden="true"></i>Account Settings</a>
        </nav>
        <div class="pp-account">
            <div class="d-flex align-items-center gap-2 px-2 mb-2">
                <span class="pp-avatar"><i class="bi bi-person" aria-hidden="true"></i></span>
                <div><strong><?= $displayName ?></strong><small>Patient account</small></div>
            </div>
            <a class="pp-signout" href="../logout.php"><i class="bi bi-box-arrow-right" aria-hidden="true"></i>Sign out</a>
        </div>
    </aside>
    <main class="pp-main">
        <header class="pp-topbar"><span>Patient Portal <span class="mx-2">/</span> <strong><?= $portalTabs[$activeTab][0] ?></strong></span><span><i class="bi bi-shield-check" aria-hidden="true"></i> Patient workspace</span></header>
        <div class="pp-content">
            <?php if ($activeTab === 'documents'): ?>
                <?php require __DIR__ . '/../includes/document_list.php'; ?>
            <?php else: ?>
            <section class="pp-hero">
                <div><span class="pp-eyebrow">Your health workspace</span>
                <h1><?= $activeTab === 'overview' ? 'Welcome back, ' . $displayName . '!' : $portalTabs[$activeTab][0] ?></h1>
                <p>View your medical history, prescriptions and clinic visits in one place.</p></div>
                <i class="bi bi-heart-pulse pp-hero-icon" aria-hidden="true"></i>
            </section>
            <?php if ($recordInvalid): ?>
                <div class="alert alert-danger" role="alert"><strong>Patient record under review.</strong> This record has been marked invalid. The information below is historical and should not be relied on as current medical information. Contact the clinic for clarification.</div>
            <?php endif; ?>
            <section class="pp-quick" aria-label="Quick access">
                <a class="pp-tile" href="index.php?tab=records"><span class="pp-tile-icon"><i class="bi bi-file-earmark-medical" aria-hidden="true"></i></span><h2>Medical Records</h2><p><?= $clinicalRecord ? 'View your linked clinical record and visit history.' : 'Awaiting an approved record link.' ?></p><span class="pp-cta">View records <i class="bi bi-arrow-right"></i></span></a>
                <a class="pp-tile" href="index.php?tab=prescriptions"><span class="pp-tile-icon"><i class="bi bi-capsule" aria-hidden="true"></i></span><h2>Prescriptions</h2><p><?= $clinicalRecord ? count($prescriptions) . ' medication item(s) on record' : 'View prescriptions once linked.' ?></p><span class="pp-cta">View prescriptions <i class="bi bi-arrow-right"></i></span></a>
                <a class="pp-tile" href="index.php?tab=appointments"><span class="pp-tile-icon"><i class="bi bi-calendar3" aria-hidden="true"></i></span><h2>Appointments</h2><p>View your clinic appointments and recorded visits.</p><span class="pp-cta">View schedule <i class="bi bi-arrow-right"></i></span></a>
            </section>
            <?php if ($clinicalRecord && $activeTab === 'overview'): ?>
                <section class="card pp-record">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3"><div class="d-flex align-items-center gap-3"><span class="pp-avatar"><i class="bi bi-person" aria-hidden="true"></i></span><div><span class="pp-eyebrow">My medical record</span><h2><?= htmlspecialchars((string)($clinicalRecord['full_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h2></div></div><span class="badge <?= $recordInvalid ? 'bg-danger' : 'portal-status' ?>"><?= $recordInvalid ? 'Invalid record' : 'Linked record' ?> #<?= $patientId ?></span></div>
                    <div class="pp-record-grid">
                        <div><small>Blood type</small><strong><?= htmlspecialchars((string)($clinicalRecord['blood_type'] ?: 'Not recorded'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div><small>Attending doctor</small><strong><?= htmlspecialchars((string)($clinicalRecord['doctor_name'] ?: 'Not recorded'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div><small>Admission date</small><strong><?= htmlspecialchars((string)($clinicalRecord['admission_date'] ?: 'Not recorded'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                    </div>
                    <div class="mt-3"><a href="index.php?tab=records" class="btn btn-outline-success btn-sm">View medical record</a></div>
                </section>
            <?php endif; ?>
            <div class="row g-4">
            <?php if (!$clinicalRecord): ?>
                <div class="col-md-12">
                    <div class="alert alert-info border-0 shadow-sm mb-0">
                        Your account is active, but no medical record is linked yet. Contact the clinic to confirm your identity and request an administrator-approved link.
                    </div>
                </div>
            <?php elseif ($activeTab === 'records'): ?>
                <div class="col-md-12">
                    <div class="card shadow-sm border-0">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <h2 class="h5 text-success mb-0">My Medical Records</h2>
                                <div class="d-flex flex-wrap gap-2">
                                    <a href="index.php?tab=documents" class="btn btn-sm btn-outline-success">Medical Documents</a>
                                    <a href="index.php" class="btn btn-sm btn-outline-secondary">Back to Overview</a>
                                </div>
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
                                <h2 class="h5 text-success mb-0">Prescriptions on record</h2>
                                <a href="index.php" class="btn btn-sm btn-outline-secondary">Back to Overview</a>
                            </div>

                            <?php if ($recordInvalid): ?>
                                <div class="alert alert-warning">This record is invalid. Prescriptions are not available as current medication instructions. Contact the clinic.</div>
                            <?php elseif (empty($prescriptions)): ?>
                                <p class="text-muted small mb-0">No prescriptions listed on your record.</p>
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
                                                    <td><span class="badge portal-status"><?= htmlspecialchars((string)($appt['status'] ?? 'Scheduled')) ?></span></td>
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
            <?php endif; ?>
            <footer class="pp-footer">CareStash Health &middot; Patient Portal</footer>
        </div>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
