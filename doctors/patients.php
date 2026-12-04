<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Manila');

$role = strtolower(trim((string)($_SESSION['ROLE'] ?? '')));
if (!isset($_SESSION['USERID']) || ($role !== 'doctor' && $role !== 'admin')) {
    header('Location: ../index.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';

$doctorUserId = (int)$_SESSION['USERID'];
$doctorUsername = (string)($_SESSION['USERNAME'] ?? 'Doctor');
$displayName = ucwords(strtolower(htmlspecialchars($doctorUsername)));

$search = trim((string)($_GET['search'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
if (!in_array($status, ['', 'Valid', 'Invalid'], true)) {
    $status = '';
}

$hasJunction = (bool)$pdo->query("SHOW TABLES LIKE 'patient_doctors'")->fetch();
$hasVisitsTable = (bool)$pdo->query("SHOW TABLES LIKE 'patient_visits'")->fetch();

$conditions = [];
$params = [];

if ($hasJunction) {
    $sql = "
        SELECT
            p.*,
            GROUP_CONCAT(DISTINCT u.full_name ORDER BY u.full_name SEPARATOR ', ') AS assigned_doctors
        FROM patients p
        INNER JOIN patient_doctors pd ON pd.patient_id = p.id
        LEFT JOIN users u ON u.id = pd.doctor_user_id
    ";
    $conditions[] = "pd.doctor_user_id = ?";
    $params[] = $doctorUserId;
} else {
    $sql = "
        SELECT
            p.*,
            p.doctor_name AS assigned_doctors
        FROM patients p
    ";
}

if ($search !== '') {
    $conditions[] = "(
        p.full_name LIKE ?
        OR p.contact_number LIKE ?
        OR p.diagnosis LIKE ?
        OR CAST(p.id AS CHAR) LIKE ?
    )";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($status !== '') {
    $conditions[] = "p.record_status = ?";
    $params[] = $status;
}

if (!empty($conditions)) {
    $sql .= " WHERE " . implode(" AND ", $conditions);
}

if ($hasJunction) {
    $sql .= " GROUP BY p.id";
}

$sql .= " ORDER BY COALESCE(p.updated_at, p.created_at) DESC, p.id DESC";

$exportType = trim((string)($_GET['export'] ?? ''));

// Export Option 1: Download CSV (.csv)
if ($exportType === 'csv') {
    $expStmt = $pdo->prepare($sql);
    $expStmt->execute($params);
    $exportRows = $expStmt->fetchAll(PDO::FETCH_ASSOC);

    $filename = 'assigned_patients_' . date('Y-m-d_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [
        'Record ID',
        'Full Name',
        'Date of Birth',
        'Gender',
        'Blood Type',
        'Contact Number',
        'Address',
        'Visit / Admission Date',
        'Diagnosis',
        'Known Allergies',
        'Active Medications',
        'Assigned Doctors',
        'Record Status',
        'Last Activity',
        'Clinical Notes',
    ]);

    foreach ($exportRows as $r) {
        $fields = [
            (int)($r['id'] ?? 0),
            (string)($r['full_name'] ?? ''),
            (string)($r['date_of_birth'] ?? ''),
            (string)($r['gender'] ?? ''),
            (string)($r['blood_type'] ?? ''),
            (string)($r['contact_number'] ?? ''),
            (string)($r['address'] ?? ''),
            (string)($r['admission_date'] ?? ''),
            (string)($r['diagnosis'] ?? ''),
            (string)($r['allergies'] ?? ''),
            (string)($r['medications'] ?? ''),
            (string)($r['assigned_doctors'] ?? ($r['doctor_name'] ?? '')),
            (string)($r['record_status'] ?? 'Valid'),
            (string)($r['updated_at'] ?? ($r['created_at'] ?? '')),
            (string)($r['notes'] ?? ''),
        ];

        $safeFields = array_map(static function ($val) {
            $str = (string)$val;
            if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'" . $str;
            }
            return $str;
        }, $fields);

        fputcsv($out, $safeFields);
    }

    fclose($out);
    exit();
}

// Export Option 2: Download Formatted Table File (.html)
if ($exportType === 'report' || $exportType === 'html_table') {
    $expStmt = $pdo->prepare($sql);
    $expStmt->execute($params);
    $exportRows = $expStmt->fetchAll(PDO::FETCH_ASSOC);

    $filename = 'assigned_patients_table_' . date('Y-m-d_His') . '.html';
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Assigned Patients Table Report - <?= htmlspecialchars(date('Y-m-d')) ?></title>
        <style>
            body { font-family: Arial, sans-serif; font-size: 12px; color: #1f2937; margin: 24px; }
            .report-header { border-bottom: 2px solid #198754; padding-bottom: 10px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: flex-end; }
            h1 { color: #198754; font-size: 18px; margin: 0 0 4px 0; }
            .meta { color: #4b5563; font-size: 11px; }
            table { width: 100%; border-collapse: collapse; margin-top: 8px; }
            th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; vertical-align: top; }
            th { background-color: #f1f5f9; font-size: 11px; text-transform: uppercase; color: #334155; }
            tr:nth-child(even) td { background-color: #f8fafc; }
        </style>
    </head>
    <body>
        <div class="report-header">
            <div>
                <h1>CareStash Health — Assigned Patients Report</h1>
                <div class="meta">Attending Physician: <strong>Dr. <?= $displayName ?></strong></div>
            </div>
            <div class="meta" style="text-align: right;">
                <div>Generated: <?= htmlspecialchars(date('Y-m-d H:i:s')) ?></div>
                <div>Total Records: <strong><?= count($exportRows) ?></strong></div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Patient Name</th>
                    <th>DOB</th>
                    <th>Gender</th>
                    <th>Blood</th>
                    <th>Contact</th>
                    <th>Visit Date</th>
                    <th>Diagnosis</th>
                    <th>Allergies</th>
                    <th>Active Medications</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($exportRows)): ?>
                    <tr>
                        <td colspan="11" style="text-align: center; padding: 16px; color: #64748b;">
                            No patient records found for this filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($exportRows as $r): ?>
                        <tr>
                            <td>#<?= (int)$r['id'] ?></td>
                            <td><strong><?= htmlspecialchars((string)($r['full_name'] ?? '')) ?></strong></td>
                            <td><?= htmlspecialchars((string)($r['date_of_birth'] ?? 'N/A')) ?></td>
                            <td><?= htmlspecialchars((string)($r['gender'] ?? 'N/A')) ?></td>
                            <td><?= htmlspecialchars((string)($r['blood_type'] ?: 'N/A')) ?></td>
                            <td><?= htmlspecialchars((string)($r['contact_number'] ?: 'N/A')) ?></td>
                            <td><?= htmlspecialchars((string)($r['admission_date'] ?: 'N/A')) ?></td>
                            <td><?= htmlspecialchars((string)($r['diagnosis'] ?: 'None')) ?></td>
                            <td><?= htmlspecialchars((string)($r['allergies'] ?: 'None')) ?></td>
                            <td><?= nl2br(htmlspecialchars((string)($r['medications'] ?: 'None'))) ?></td>
                            <td><?= htmlspecialchars((string)($r['record_status'] ?? 'Valid')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
    exit();
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$patients = $stmt->fetchAll(PDO::FETCH_ASSOC);

$latestVisitByPatient = [];
if ($hasVisitsTable && !empty($patients)) {
    $ids = array_map(static fn($row) => (int)$row['id'], $patients);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $vStmt = $pdo->prepare("
        SELECT patient_id, visit_date, diagnosis
        FROM patient_visits
        WHERE patient_id IN ({$placeholders})
        ORDER BY visit_date DESC, id DESC
    ");
    $vStmt->execute($ids);
    foreach ($vStmt->fetchAll(PDO::FETCH_ASSOC) as $vr) {
        $pid = (int)$vr['patient_id'];
        if (!isset($latestVisitByPatient[$pid])) {
            $latestVisitByPatient[$pid] = $vr;
        }
    }
}

$csvParams = $_GET;
$csvParams['export'] = 'csv';
$exportCsvUrl = 'patients.php?' . http_build_query($csvParams);

$reportParams = $_GET;
$reportParams['export'] = 'report';
$exportReportUrl = 'patients.php?' . http_build_query($reportParams);

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Assigned Patients - Doctor Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/medical.css" rel="stylesheet">
    <script src="../assets/js/medical-theme.js" defer></script>
</head>
<body class="bg-light">

    <nav class="navbar navbar-expand-lg navbar-dark bg-success shadow-sm mb-4">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">CareStash Health | Doctor Portal</a>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <span class="text-white me-2 small">Dr. <strong><?= $displayName ?></strong></span>
                <a href="index.php" class="btn btn-outline-light btn-sm">Dashboard &amp; Calendar</a>
                <a href="account.php" class="btn btn-outline-light btn-sm">Account Settings</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">Sign out</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="mb-2">
            <a href="index.php" class="btn btn-sm btn-outline-secondary">&larr; Back to Dashboard</a>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <h1 class="h3 text-success mb-1">My Assigned Patients</h1>
                <p class="text-muted mb-0">Select a patient to view their medical records, visit/diagnosis history, and prescriptions.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <div class="btn-group">
                    <button type="button" class="btn btn-sm btn-outline-success dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        Export Records
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end small">
                        <li>
                            <a class="dropdown-item" href="<?= htmlspecialchars($exportCsvUrl) ?>">
                                Save CSV File (.csv)
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?= htmlspecialchars($exportReportUrl) ?>">
                                Save Table File (.html)
                            </a>
                        </li>
                    </ul>
                </div>
                <a href="log_record.php" class="btn btn-sm btn-success">
                    + Log Clinical Record
                </a>
            </div>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type'] ?? 'info') ?> border-0 shadow-sm">
                <?= htmlspecialchars($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body p-3">
                <form method="GET" action="patients.php" class="row g-2 align-items-end">
                    <div class="col-md-7">
                        <label for="search" class="form-label small fw-semibold mb-1">Search Patient</label>
                        <input id="search" type="search" name="search" class="form-control"
                               placeholder="Name, contact, diagnosis, or ID"
                               value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="col-md-3">
                        <label for="status" class="form-label small fw-semibold mb-1">Document Status</label>
                        <select id="status" name="status" class="form-select">
                            <option value="" <?= $status === '' ? 'selected' : '' ?>>All Statuses</option>
                            <option value="Valid" <?= $status === 'Valid' ? 'selected' : '' ?>>Valid</option>
                            <option value="Invalid" <?= $status === 'Invalid' ? 'selected' : '' ?>>Invalid</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-success w-100">Filter</button>
                        <?php if ($search !== '' || $status !== ''): ?>
                            <a href="patients.php" class="btn btn-outline-secondary">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-uppercase text-muted">
                            <tr>
                                <th class="ps-4">#</th>
                                <th>Patient</th>
                                <th>Last Visit / Diagnosis</th>
                                <th>Assigned Doctors</th>
                                <th>Status</th>
                                <th>Last Activity</th>
                                <th class="text-end pe-4">Chart</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($patients)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">
                                        No assigned patient records match your current filter.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($patients as $p): ?>
                                    <?php
                                    $pid = (int)$p['id'];
                                    $latestVisit = $latestVisitByPatient[$pid] ?? null;
                                    $visitDateDisp = $latestVisit['visit_date'] ?? ($p['admission_date'] ?? '');
                                    $dxDisp = $latestVisit['diagnosis'] ?? ($p['diagnosis'] ?? 'None recorded');
                                    $isInvalid = (($p['record_status'] ?? 'Valid') === 'Invalid');
                                    $doctorsDisp = trim((string)($p['assigned_doctors'] ?? ''));
                                    if ($doctorsDisp !== '') {
                                        $doctorsDisp = preg_replace('/^Dr\.\s*/i', '', $doctorsDisp);
                                    } else {
                                        $doctorsDisp = preg_replace('/^Dr\.\s*/i', '', (string)($p['doctor_name'] ?? 'Unassigned'));
                                    }
                                    ?>
                                    <tr class="<?= $isInvalid ? 'table-light' : '' ?>">
                                        <td class="ps-4 text-muted">#<?= $pid ?></td>
                                        <td>
                                            <div class="fw-semibold"><?= htmlspecialchars((string)$p['full_name']) ?></div>
                                            <div class="small text-muted">
                                                DOB: <?= htmlspecialchars((string)($p['date_of_birth'] ?? 'N/A')) ?>
                                                <?php if (!empty($p['blood_type'])): ?>
                                                    &middot; Blood: <?= htmlspecialchars((string)$p['blood_type']) ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="small">
                                            <?php if ($visitDateDisp !== ''): ?>
                                                <div><strong>Visit:</strong> <?= htmlspecialchars((string)$visitDateDisp) ?></div>
                                            <?php endif; ?>
                                            <div><strong>Dx:</strong> <?= htmlspecialchars((string)($dxDisp ?: 'None recorded')) ?></div>
                                        </td>
                                        <td class="small"><?= htmlspecialchars((string)$doctorsDisp) ?></td>
                                        <td>
                                            <span class="badge <?= $isInvalid ? 'bg-danger' : 'bg-success' ?>">
                                                <?= $isInvalid ? 'Invalid' : 'Valid' ?>
                                            </span>
                                        </td>
                                        <td class="small text-muted">
                                            <?= htmlspecialchars((string)($p['updated_at'] ?? ($p['created_at'] ?? ''))) ?>
                                        </td>
                                        <td class="text-end pe-4">
                                            <a href="patient_view.php?id=<?= $pid ?>" class="btn btn-sm btn-outline-success">
                                                Open Chart
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>