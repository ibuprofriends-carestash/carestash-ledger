
<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/activity_log.php';
require_once __DIR__ . '/../includes/record_guard.php';
require_once __DIR__ . '/../includes/duplicate_guard.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$patientId = (int)($_POST['patient_id'] ?? 0);

$returnUrl = $patientId > 0
    ? 'view.php?id=' . $patientId
    : 'dashboard.php';

$sessionToken = $_SESSION['csrf_token'] ?? '';
$postedToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($postedToken) ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $postedToken)
) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'message' => 'The request expired. Please try again.'
    ];

    header('Location: ' . $returnUrl);
    exit;
}

$startInput = trim($_POST['starts_at'] ?? '');

$start = DateTime::createFromFormat(
    '!Y-m-d\TH:i',
    $startInput
);

$dateErrors = DateTime::getLastErrors();

$validStart = $start
    && $start->format('Y-m-d\TH:i') === $startInput
    && (
        $dateErrors === false ||
        (
            $dateErrors['warning_count'] === 0 &&
            $dateErrors['error_count'] === 0
        )
    );

$duration = (int)($_POST['duration_minutes'] ?? 30);
$type = $_POST['appointment_type'] ?? '';
$reason = trim($_POST['reason'] ?? '');

if (
    $patientId <= 0 ||
    !$validStart ||
    $start <= new DateTime() ||
    !in_array($duration, [15, 30, 45, 60, 90, 120], true) ||
    !in_array($type, ['Face-to-face', 'Follow-up'], true) ||
    $reason === ''
) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'message' => 'Enter a future date and time, appointment type, duration, and reason.'
    ];

    header('Location: ' . $returnUrl);
    exit;
}

$accountId = (int)$_SESSION['admin_id'];

$startValue = $start->format('Y-m-d H:i:s');

$endValue = (clone $start)
    ->modify('+' . $duration . ' minutes')
    ->format('Y-m-d H:i:s');

try {

    $pdo->beginTransaction();

    // Lock administrator account to serialize booking requests.
    $accountStmt = $pdo->prepare("
        SELECT id FROM admins
        WHERE id = ?
        FOR UPDATE
    ");

    $accountStmt->execute([$accountId]);

    if (!$accountStmt->fetch()) {
        throw new RuntimeException('Administrator account not found.');
    }

    // US-11: Reject invalid patient records.
    requireValidPatient($pdo, $patientId);

    // Duplicate check: this patient already has a scheduled appointment at the
    // same start time (on any calendar).
    $duplicateAppointments = dg_find_duplicate_appointment($pdo, $patientId, $startValue);
    if (!empty($duplicateAppointments)) {
        $pdo->rollBack();
        dg_queue_warning(
            'Duplicate appointment',
            'This patient already has an appointment scheduled at that date and time, so no new appointment was created.',
            array_map('dg_describe_appointment', $duplicateAppointments)
        );
        header('Location: ' . $returnUrl);
        exit;
    }

    // Check overlapping appointments.
    $conflictStmt = $pdo->prepare("
        SELECT id
        FROM appointments
        WHERE account_id = ?
          AND status = 'Scheduled'
          AND starts_at < ?
          AND DATE_ADD(
              starts_at,
              INTERVAL duration_minutes MINUTE
          ) > ?
        LIMIT 1
    ");

    $conflictStmt->execute([
        $accountId,
        $endValue,
        $startValue
    ]);

    if ($conflictStmt->fetch()) {

        $pdo->rollBack();

        $_SESSION['flash'] = [
            'type' => 'danger',
            'message' => 'This time overlaps another appointment on your calendar.'
        ];

        header('Location: ' . $returnUrl);
        exit;
    }

    $stmt = $pdo->prepare("
        INSERT INTO appointments (
            patient_id,
            account_id,
            starts_at,
            duration_minutes,
            appointment_type,
            reason
        )
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $patientId,
        $accountId,
        $startValue,
        $duration,
        $type,
        $reason
    ]);

    // US-24: Timestamp appointment creation.
    logActivity(
        $pdo,
        $patientId,
        'APPOINTMENT_CREATE',
        'Patient appointment scheduled.'
    );

    $pdo->commit();

    $_SESSION['flash'] = [
        'type' => 'success',
        'message' => 'Appointment added to your calendar.'
    ];

    header(
        'Location: calendar.php?month=' .
        $start->format('Y-m')
    );

    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Appointment creation failed.');

    $_SESSION['flash'] = [
        'type' => 'danger',
        'message' => $e instanceof RecordValidityException
            ? $e->getMessage()
            : 'Unable to schedule appointment.'
    ];

    header('Location: ' . $returnUrl);
    exit;
}
