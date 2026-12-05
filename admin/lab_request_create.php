
<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/activity_log.php';
require_once __DIR__ . '/../includes/record_guard.php';
require_once __DIR__ . '/../includes/duplicate_guard.php';
require_once __DIR__ . '/../includes/clinical_document.php';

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

$consultation = trim($_POST['consultation'] ?? '');
$tests = trim($_POST['tests'] ?? '');
$requestedBy = trim($_POST['requested_by'] ?? '');

if (
    $patientId <= 0 ||
    $consultation === '' ||
    $tests === '' ||
    !preg_match('/^.{1,100}$/us', $requestedBy)
) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'message' => 'Enter the consultation, requested tests, and clinician name.'
    ];

    header('Location: ' . $returnUrl);
    exit;
}

try {

    $pdo->beginTransaction();

    // US-11: Prevent requests for invalid records.
    requireValidPatient($pdo, $patientId);

    // Duplicate check: identical open request for this patient. (The patient row
    // is already locked FOR UPDATE above, which serializes concurrent submissions.)
    $duplicateRequests = dg_find_duplicate_lab_request($pdo, $patientId, $consultation, $tests);
    if (!empty($duplicateRequests)) {
        $pdo->rollBack();
        dg_queue_warning(
            'Duplicate laboratory request',
            'An identical laboratory request for this patient is still open, so no new request was created.',
            array_map('dg_describe_lab_request', $duplicateRequests)
        );
        header('Location: ' . $returnUrl);
        exit;
    }

    $stmt = $pdo->prepare("
        INSERT INTO lab_requests (
            patient_id,
            consultation,
            tests,
            requested_by
        )
        VALUES (?, ?, ?, ?)
    ");

    $stmt->execute([
        $patientId,
        $consultation,
        $tests,
        $requestedBy
    ]);

    $requestId = (int)$pdo->lastInsertId();
    $documentId = saveClinicalDocument($pdo, 'lab', $requestId, (int)($_POST['doctor_user_id'] ?? 0));

    // US-24: Record laboratory request activity.
    logActivity(
        $pdo,
        $patientId,
        'LAB_REQUEST',
        'Laboratory request created.'
    );

    $pdo->commit();
    $confirmed = anchorMedicalDocument($pdo, $documentId);

    $_SESSION['flash'] = [
        'type' => 'success',
        'message' => 'Private laboratory request saved. '
            . ($confirmed ? 'Fingerprint confirmed on Ethereum.' : 'Fingerprint confirmation pending.')
    ];

    header('Location: ' . $returnUrl, true, 303);
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Laboratory request creation failed.');

    $_SESSION['flash'] = [
        'type' => 'danger',
        'message' => $e instanceof RecordValidityException || $e instanceof DomainException
            ? $e->getMessage()
            : 'Unable to create laboratory request.'
    ];

    header('Location: ' . $returnUrl);
    exit;
}
