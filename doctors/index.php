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

$doctorUserId = (int)$_SESSION['USERID'];
$displayName = ucwords(strtolower(htmlspecialchars((string)($_SESSION['USERNAME'] ?? 'Doctor'))));

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$hasJunction = (bool)$pdo->query("SHOW TABLES LIKE 'patient_doctors'")->fetch();
$hasLeavesTable = (bool)$pdo->query("SHOW TABLES LIKE 'doctor_leaves'")->fetch();
$hasDocAvailTable = (bool)$pdo->query("SHOW TABLES LIKE 'doctor_availability'")->fetch();
$hasAppointmentsTable = (bool)$pdo->query("SHOW TABLES LIKE 'appointments'")->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['add_leave', 'remove_leave'], true)) {
    $postedToken = $_POST['csrf_token'] ?? '';
    $leaveDate = trim((string)($_POST['leave_date'] ?? ''));
    $leaveReason = trim((string)($_POST['reason'] ?? 'On Leave'));
    $redirectYm = preg_match('/^\d{4}-\d{2}$/', (string)($_POST['ym'] ?? '')) ? $_POST['ym'] : date('Y-m');

    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Session expired. Please try again.'];
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $leaveDate)) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Please choose a valid date.'];
    } elseif (!$hasLeavesTable) {
        $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Run the doctor_leaves SQL first to save leave days.'];
    } else {
        if ($_POST['action'] === 'add_leave') {
            $stmt = $pdo->prepare("
                INSERT INTO doctor_leaves (doctor_user_id, leave_date, reason)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE reason = VALUES(reason)
            ");
            $stmt->execute([$doctorUserId, $leaveDate, $leaveReason !== '' ? $leaveReason : 'On Leave']);
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Marked ' . $leaveDate . ' as On Leave.'];
        } else {
            $stmt = $pdo->prepare("DELETE FROM doctor_leaves WHERE doctor_user_id = ? AND leave_date = ?");
            $stmt->execute([$doctorUserId, $leaveDate]);
            $_SESSION['flash'] = ['type' => 'info', 'message' => 'Removed leave mark for ' . $leaveDate . '.'];
        }
    }

    header('Location: index.php?ym=' . urlencode($redirectYm));
    exit();
}

$assignedValidCount = 0;
if ($hasJunction) {
    $cStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM patients p
        INNER JOIN patient_doctors pd ON pd.patient_id = p.id
        WHERE pd.doctor_user_id = ? AND p.record_status = 'Valid'
    ");
    $cStmt->execute([$doctorUserId]);
    $assignedValidCount = (int)$cStmt->fetchColumn();
}

$ym = isset($_GET['ym']) && preg_match('/^\d{4}-\d{2}$/', $_GET['ym']) ? $_GET['ym'] : date('Y-m');
$firstDayTs = strtotime($ym . '-01');
if ($firstDayTs === false) {
    $ym = date('Y-m');
    $firstDayTs = strtotime($ym . '-01');
}
$year = (int)date('Y', $firstDayTs);
$month = (int)date('m', $firstDayTs);
$daysInMonth = (int)date('t', $firstDayTs);
$startWeekday = (int)date('w', $firstDayTs);
$prevYm = date('Y-m', strtotime('-1 month', $firstDayTs));
$nextYm = date('Y-m', strtotime('+1 month', $firstDayTs));
$monthLabel = date('F Y', $firstDayTs);

$monthStartDate = $ym . '-01';
$monthEndDate = $ym . '-' . str_pad((string)$daysInMonth, 2, '0', STR_PAD_LEFT);

// Collect leave days from doctor_leaves and/or doctor_availability range
$leaveMap = [];
if ($hasLeavesTable) {
    $lStmt = $pdo->prepare("
        SELECT leave_date, reason
        FROM doctor_leaves
        WHERE doctor_user_id = ? AND leave_date BETWEEN ? AND ?
    ");
    $lStmt->execute([$doctorUserId, $monthStartDate, $monthEndDate]);
    foreach ($lStmt->fetchAll(PDO::FETCH_ASSOC) as $lr) {
        $leaveMap[$lr['leave_date']] = $lr['reason'] ?: 'On Leave';
    }
}

if ($hasDocAvailTable) {
    $avStmt = $pdo->prepare("
        SELECT unavailable_from, unavailable_to, unavailable_note, status
        FROM doctor_availability
        WHERE doctor_id = ? AND unavailable_from IS NOT NULL
    ");
    $avStmt->execute([$doctorUserId]);
    foreach ($avStmt->fetchAll(PDO::FETCH_ASSOC) as $av) {
        $from = (string)$av['unavailable_from'];
        $to = (string)($av['unavailable_to'] ?: $av['unavailable_from']);
        if ($to < $monthStartDate || $from > $monthEndDate) {
            continue;
        }
        $cur = max($from, $monthStartDate);
        $end = min($to, $monthEndDate);
        while ($cur <= $end) {
            if (!isset($leaveMap[$cur])) {
                $leaveMap[$cur] = $av['unavailable_note'] ?: ($av['status'] === 'Unavailable' ? 'Unavailable' : 'On Leave');
            }
            $cur = date('Y-m-d', strtotime('+1 day', strtotime($cur)));
        }
    }
}

// Fetch appointments from `appointments` (starts_at, patient_id, status) for assigned patients
$appointmentsByDate = [];
if ($hasAppointmentsTable) {
    try {
        if ($hasJunction) {
            $aSql = "
                SELECT a.id, a.patient_id, a.starts_at, a.appointment_type, a.status, p.full_name AS patient_name
                FROM appointments a
                LEFT JOIN patients p ON p.id = a.patient_id
                INNER JOIN patient_doctors pd ON pd.patient_id = a.patient_id AND pd.doctor_user_id = ?
                WHERE DATE(a.starts_at) BETWEEN ? AND ?
                  AND a.status != 'Cancelled'
                ORDER BY a.starts_at ASC
            ";
            $aStmt = $pdo->prepare($aSql);
            $aStmt->execute([$doctorUserId, $monthStartDate, $monthEndDate]);
        } else {
            $aSql = "
                SELECT a.id, a.patient_id, a.starts_at, a.appointment_type, a.status, p.full_name AS patient_name
                FROM appointments a
                LEFT JOIN patients p ON p.id = a.patient_id
                WHERE DATE(a.starts_at) BETWEEN ? AND ?
                  AND a.status != 'Cancelled'
                ORDER BY a.starts_at ASC
            ";
            $aStmt = $pdo->prepare($aSql);
            $aStmt->execute([$monthStartDate, $monthEndDate]);
        }

        foreach ($aStmt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
            $ts = strtotime((string)$ar['starts_at']);
            if ($ts !== false) {
                $d = date('Y-m-d', $ts);
                $ar['time_short'] = date('H:i', $ts);
                $appointmentsByDate[$d][] = $ar;
            }
        }
    } catch (Throwable $e) {
        $appointmentsByDate = [];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Portal - CareStash Health</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/medical.css" rel="stylesheet">
    <script src="../assets/js/medical-theme.js" defer></script>
    <style>
        .doc-cal-table th {
            width: 14.28%;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .doc-cal-cell {
            height: 118px;
            vertical-align: top;
            padding: 0.45rem;
            font-size: 0.82rem;
        }
        .doc-cal-leave {
            background-color: #fff3cd !important;
        }
        .doc-cal-today {
            outline: 2px solid #198754;
            outline-offset: -2px;
        }
    </style>
</head>
<body class="bg-light">

    <nav class="navbar navbar-expand-lg navbar-dark bg-success shadow-sm mb-4">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">CareStash Health | Doctor Portal</a>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <span class="text-white me-2 small">
                    Dr. <strong><?= $displayName ?></strong>
                </span>
                <a href="patients.php" class="btn btn-outline-light btn-sm">Patient Records</a>
                <a href="../documents.php" class="btn btn-outline-light btn-sm me-2">Medical documents</a>
                <a href="../profile.php" class="btn btn-outline-light btn-sm">Account Settings</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">Sign out</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type'] ?? 'info') ?> border-0 shadow-sm">
                <?= htmlspecialchars($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <div>
                        <h1 class="h3 text-success mb-1">Doctor Dashboard</h1>
                        <p class="text-muted mb-0">View your assigned patient charts, clinical history, prescriptions, and monthly clinic schedule.</p>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="patients.php" class="btn btn-success">
                            View Patient Records (<?= $assignedValidCount ?>)
                        </a>
                        <a href="log_record.php" class="btn btn-outline-success">
                            + Log Clinical Record
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
                    <div>
                        <h2 class="h5 text-success mb-1">My Clinic Calendar — <?= htmlspecialchars($monthLabel) ?></h2>
                        <div class="d-flex gap-3 small text-muted">
                            <span><span class="badge bg-success">&nbsp;</span> Scheduled Appointment</span>
                            <span><span class="badge bg-warning text-dark">&nbsp;</span> Doctor On Leave</span>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <a href="index.php?ym=<?= htmlspecialchars($prevYm) ?>" class="btn btn-sm btn-outline-secondary">&larr; Prev</a>
                        <a href="index.php?ym=<?= htmlspecialchars(date('Y-m')) ?>" class="btn btn-sm btn-outline-secondary">Today</a>
                        <a href="index.php?ym=<?= htmlspecialchars($nextYm) ?>" class="btn btn-sm btn-outline-secondary">Next &rarr;</a>
                    </div>
                </div>

                <form method="POST" action="index.php?ym=<?= htmlspecialchars($ym) ?>" class="row g-2 align-items-end bg-light p-3 rounded border mb-3">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="add_leave">
                    <input type="hidden" name="ym" value="<?= htmlspecialchars($ym) ?>">

                    <div class="col-sm-4 col-md-3">
                        <label class="form-label small fw-semibold mb-1" for="leave_date">Mark Leave Date</label>
                        <input id="leave_date" type="date" name="leave_date" class="form-control form-control-sm" value="<?= htmlspecialchars(date('Y-m-d')) ?>" required>
                    </div>
                    <div class="col-sm-5 col-md-4">
                        <label class="form-label small fw-semibold mb-1" for="leave_reason">Leave Note (Optional)</label>
                        <input id="leave_reason" type="text" name="reason" class="form-control form-control-sm" placeholder="e.g., On Leave, Conference">
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-sm btn-warning">Set Leave Day</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered doc-cal-table mb-0">
                        <thead class="table-light text-center">
                            <tr>
                                <th>Sun</th>
                                <th>Mon</th>
                                <th>Tue</th>
                                <th>Wed</th>
                                <th>Thu</th>
                                <th>Fri</th>
                                <th>Sat</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $todayStr = date('Y-m-d');
                            $cellIndex = 0;
                            echo '<tr>';

                            for ($blank = 0; $blank < $startWeekday; $blank++) {
                                echo '<td class="doc-cal-cell bg-light text-muted"></td>';
                                $cellIndex++;
                            }

                            for ($day = 1; $day <= $daysInMonth; $day++) {
                                if ($cellIndex > 0 && $cellIndex % 7 === 0) {
                                    echo '</tr><tr>';
                                }

                                $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
                                $isLeave = isset($leaveMap[$dateStr]);
                                $isToday = ($dateStr === $todayStr);
                                $dayAppts = $appointmentsByDate[$dateStr] ?? [];

                                $cellClasses = ['doc-cal-cell'];
                                if ($isLeave) $cellClasses[] = 'doc-cal-leave';
                                if ($isToday) $cellClasses[] = 'doc-cal-today';
                                ?>
                                <td class="<?= implode(' ', $cellClasses) ?>">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="fw-bold <?= $isToday ? 'text-success' : '' ?>"><?= $day ?></span>
                                        <?php if ($hasLeavesTable && $isLeave): ?>
                                            <form method="POST" action="index.php?ym=<?= htmlspecialchars($ym) ?>" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="action" value="remove_leave">
                                                <input type="hidden" name="leave_date" value="<?= htmlspecialchars($dateStr) ?>">
                                                <input type="hidden" name="ym" value="<?= htmlspecialchars($ym) ?>">
                                                <button type="submit" class="btn btn-link btn-sm p-0 text-danger text-decoration-none" title="Remove leave">&times;</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($isLeave): ?>
                                        <div class="badge bg-warning text-dark text-wrap text-start d-block mb-1">
                                            <?= htmlspecialchars($leaveMap[$dateStr]) ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php foreach ($dayAppts as $appt): ?>
                                        <?php
                                        $label = trim(($appt['time_short'] ? $appt['time_short'] . ' ' : '') . ($appt['patient_name'] ?: 'Appointment'));
                                        $pid = (int)($appt['patient_id'] ?? 0);
                                        ?>
                                        <?php if ($pid > 0): ?>
                                            <a href="patient_view.php?id=<?= $pid ?>" class="badge bg-success text-white text-decoration-none text-wrap text-start d-block mb-1">
                                                <?= htmlspecialchars($label) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="badge bg-success text-wrap text-start d-block mb-1">
                                                <?= htmlspecialchars($label) ?>
                                            </span>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </td>
                                <?php
                                $cellIndex++;
                            }

                            while ($cellIndex % 7 !== 0) {
                                echo '<td class="doc-cal-cell bg-light text-muted"></td>';
                                $cellIndex++;
                            }

                            echo '</tr>';
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>