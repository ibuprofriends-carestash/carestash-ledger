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

$doctorUserId = (int)$_SESSION['USERID'];
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$hasJunction = (bool)$pdo->query("SHOW TABLES LIKE 'patient_doctors'")->fetch();

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? '');
if (!in_array($statusFilter, ['', 'Valid', 'Invalid'], true)) {
    $statusFilter = '';
}

$patients = [];
if ($hasJunction) {
    $where = ["pd.doctor_user_id = ?"];
    $params = [$doctorUserId];

    if ($search !== '') {
        $where[] = "(p.full_name LIKE ? OR p.contact_number LIKE ? OR p.diagnosis LIKE ? OR CAST(p.id AS CHAR) LIKE ?)";
        $like = '%' . $search . '%';
        $params = array_merge($params, [$like, $like, $like, $like]);
    }

    if ($statusFilter !== '') {
        $where[] = "p.record_status = ?";
        $params[] = $statusFilter;
    }

    $sql = "
        SELECT
            p.*,
            (
                SELECT GROUP_CONCAT(COALESCE(NULLIF(u2.full_name, ''), u2.username) SEPARATOR ', ')
                FROM patient_doctors pd2
                INNER JOIN users u2 ON u2.id = pd2.doctor_user_id
                WHERE pd2.patient_id = p.id
            ) AS assigned_doctors
        FROM patients p
        INNER JOIN patient_doctors pd ON pd.patient_id = p.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY p.id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $patients = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// US-17: Duplicate record detection
$allForDup = $pdo->query("SELECT id, full_name, date_of_birth, contact_number FROM patients")->fetchAll(PDO::FETCH_ASSOC);
$keyCounts = [];
foreach ($allForDup as $item) {
    $nameKey = strtolower(preg_replace('/\s+/', ' ', trim((string)$item['full_name'])));
    $dobKey = trim((string)($item['date_of_birth'] ?? ''));
    $phoneKey = preg_replace('/\D+/', '', (string)($item['contact_number'] ?? ''));

    $keyCounts['nd:' . $nameKey . '|' . $dobKey] = ($keyCounts['nd:' . $nameKey . '|' . $dobKey] ?? 0) + 1;
    if ($phoneKey !== '') {
        $keyCounts['ph:' . $phoneKey] = ($keyCounts['ph:' . $phoneKey] ?? 0) + 1;
    }
}

$duplicateIds = [];
foreach ($allForDup as $item) {
    $nameKey = strtolower(preg_replace('/\s+/', ' ', trim((string)$item['full_name'])));
    $dobKey = trim((string)($item['date_of_birth'] ?? ''));
    $phoneKey = preg_replace('/\D+/', '', (string)($item['contact_number'] ?? ''));

    if (($keyCounts['nd:' . $nameKey . '|' . $dobKey] ?? 0) > 1 || ($phoneKey !== '' && ($keyCounts['ph:' . $phoneKey] ?? 0) > 1)) {
        $duplicateIds[(int)$item['id']] = true;
    }
}

// US-18: CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="my-assigned-patients-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Full Name', 'DOB', 'Gender', 'Blood Type', 'Diagnosis', 'Allergies', 'Medications', 'Care Team', 'Status', 'Timestamp']);
    foreach ($patients as $p) {
        fputcsv($out, [
            $p['id'] ?? '',
            $p['full_name'] ?? '',
            $p['date_of_birth'] ?? '',
            $p['gender'] ?? '',
            $p['blood_type'] ?? '',
            $p['diagnosis'] ?? '',
            $p['allergies'] ?? '',
            $p['medications'] ?? '',
            $p['assigned_doctors'] ?? '',
            $p['record_status'] ?? 'Valid',
            $p['updated_at'] ?? ($p['created_at'] ?? ''),
        ]);
    }
    fclose($out);
    exit();
}

$displayName = ucwords(strtolower(htmlspecialchars((string)($_SESSION['USERNAME'] ?? 'Doctor'))));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Records - Doctor Portal</title>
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
                <a href="../profile.php" class="btn btn-outline-light btn-sm">Account Settings</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">Sign out</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <a href="index.php" class="btn btn-sm btn-outline-secondary mb-2">&larr; Back to Dashboard</a>
                <h1 class="h3 text-success mb-1">My Assigned Patients</h1>
                <p class="text-muted mb-0">Select a patient to view their medical records, visit/diagnosis history, and prescriptions.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <?php
                $exportQuery = http_build_query(array_filter([
                    'search' => $search,
                    'status' => $statusFilter,
                    'export' => 'csv',
                ]));
                ?>
                <a href="patients.php?<?= htmlspecialchars($exportQuery) ?>" class="btn btn-outline-success btn-sm">
                    Export CSV
                </a>
                <a href="log_record.php" class="btn btn-success btn-sm">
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
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1" for="q">Search Patient</label>
                        <input id="q" type="search" name="search" class="form-control"
                               placeholder="Name, contact, diagnosis, or ID"
                               value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold mb-1" for="doc-status">Document Status</label>
                        <select id="doc-status" name="status" class="form-select">
                            <option value="" <?= $statusFilter === '' ? 'selected' : '' ?>>All Statuses</option>
                            <option value="Valid" <?= $statusFilter === 'Valid' ? 'selected' : '' ?>>Valid</option>
                            <option value="Invalid" <?= $statusFilter === 'Invalid' ? 'selected' : '' ?>>Invalid</option>
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-success">Filter</button>
                        <?php if ($search !== '' || $statusFilter !== ''): ?>
                            <a href="patients.php" class="btn btn-outline-secondary">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-3">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Patient</th>
                                <th>Last Visit / Diagnosis</th>
                                <th>Assigned Doctors</th>
                                <th>Status</th>
                                <th>Last Activity</th>
                                <th class="text-end">Chart</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($patients)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">
                                        No patients are currently assigned to you.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($patients as $p): ?>
                                    <?php
                                    $pid = (int)$p['id'];
                                    $isInvalid = (($p['record_status'] ?? 'Valid') === 'Invalid');
                                    $isDup = isset($duplicateIds[$pid]);
                                    $ts = $p['updated_at'] ?? ($p['created_at'] ?? 'N/A');
                                    ?>
                                    <tr class="<?= $isInvalid ? 'table-light' : '' ?>">
                                        <td>#<?= $pid ?></td>
                                        <td>
                                            <a href="patient_view.php?id=<?= $pid ?>" class="fw-semibold text-decoration-none text-dark">
                                                <?= htmlspecialchars((string)$p['full_name']) ?>
                                            </a>
                                            <?php if ($isDup): ?>
                                                <span class="badge bg-warning text-dark ms-1">Possible Duplicate</span>
                                            <?php endif; ?>
                                            <div class="small text-muted">
                                                DOB: <?= htmlspecialchars((string)($p['date_of_birth'] ?? '')) ?>
                                                <?= !empty($p['blood_type']) ? ' · Blood: ' . htmlspecialchars((string)$p['blood_type']) : '' ?>
                                            </div>
                                        </td>
                                        <td class="small">
                                            <div><strong>Visit:</strong> <?= htmlspecialchars((string)($p['admission_date'] ?: 'Not set')) ?></div>
                                            <div class="text-muted"><strong>Dx:</strong> <?= htmlspecialchars((string)($p['diagnosis'] ?: 'None recorded')) ?></div>
                                        </td>
                                        <td class="small"><?= htmlspecialchars((string)($p['assigned_doctors'] ?: 'You')) ?></td>
                                        <td>
                                            <?php if ($isInvalid): ?>
                                                <span class="badge bg-danger">Invalid</span>
                                            <?php else: ?>
                                                <span class="badge bg-success">Valid</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small text-muted"><?= htmlspecialchars((string)$ts) ?></td>
                                        <td class="text-end">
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