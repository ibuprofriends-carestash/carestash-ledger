
<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/activity_log.php';

// Only allow POST requests.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

// Verify the security token.
$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {
    http_response_code(403);
    exit('Invalid security token.');
}

$id = (int)($_POST['patient_id'] ?? 0);

$reason = $_POST['invalidation_reason'] ?? '';
$reason = is_string($reason) ? trim($reason) : '';

if (
    $id <= 0 ||
    $reason === '' ||
    mb_strlen($reason) > 255
) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'message' => 'Provide a valid reason of up to 255 characters.'
    ];

    header('Location: dashboard.php');
    exit;
}

try {
    $pdo->beginTransaction();

    // Lock the patient record to prevent duplicate invalidation.
    $stmt = $pdo->prepare("
        SELECT id, record_status
        FROM patients
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$id]);
    $patient = $stmt->fetch();

    if (!$patient) {
        throw new RuntimeException('Patient record not found.');
    }

    if ($patient['record_status'] === 'Invalid') {
        $pdo->rollBack();

        $_SESSION['flash'] = [
            'type' => 'warning',
            'message' => 'This record is already invalid.'
        ];

        header('Location: view.php?id=' . $id);
        exit;
    }

    // US-11: Mark the record as invalid.
    $updateStmt = $pdo->prepare("
        UPDATE patients
        SET record_status = 'Invalid',
            invalidation_reason = ?,
            invalidated_at = CURRENT_TIMESTAMP,
            invalidated_by = ?
        WHERE id = ?
    ");

    $updateStmt->execute([
        $reason,
        $_SESSION['admin_username'],
        $id
    ]);

    // US-24: Log the invalidation activity.
    logActivity(
        $pdo,
        $id,
        'INVALIDATE',
        'Patient record marked invalid.'
    );

    $pdo->commit();

    $_SESSION['flash'] = [
        'type' => 'success',
        'message' => 'Patient record marked invalid successfully.'
    ];

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    $_SESSION['flash'] = [
        'type' => 'danger',
        'message' => 'Unable to invalidate the patient record.'
    ];
}

header('Location: view.php?id=' . $id);
exit;
