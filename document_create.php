<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/document_access.php';

header('Cache-Control: private, no-store');
$staff = isset($_SESSION['admin_id']);
$actor = documentAccount($pdo);
if (!$staff && ($actor['role'] ?? '') !== 'Doctor') {
    http_response_code(403); exit('Staff or doctor sign-in required.');
}
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$doctor = $staff ? null : (int)$actor['id'];
$pairs = assignedDocumentDoctors($pdo, null, $doctor);
$error = '';
$title = '';
$note = '';
$pair = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403); exit('Request expired.');
    }
    try {
        $title = trim((string)($_POST['title'] ?? ''));
        $pair = (string)($_POST['assignment'] ?? '');
        $note = trim((string)($_POST['note'] ?? ''));
        if (!preg_match('/^.{1,150}$/us', $title) || !preg_match('/^(\d+):(\d+)$/D', $pair, $ids)) {
            throw new DomainException('Enter a title and select a patient and responsible doctor.');
        }
        if (!$staff && $doctor !== (int)$ids[2]) { throw new DomainException('Select your own assignment.'); }
        $file = $_FILES['document'] ?? ['error' => UPLOAD_ERR_NO_FILE];
        $hasFile = $file['error'] !== UPLOAD_ERR_NO_FILE;
        if ($hasFile === ($note !== '')) { throw new DomainException('Choose one file or enter the document text.'); }
        $bytes = $note;
        $type = 'text/plain';
        if ($hasFile) {
            if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) ||
                $file['size'] < 1 || $file['size'] > 2 * 1024 * 1024) {
                throw new DomainException('Choose a readable file of up to 2 MiB.');
            }
            $bytes = file_get_contents($file['tmp_name']);
            $type = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            if (!in_array($type, ['application/pdf','image/png','image/jpeg','text/plain'], true)) {
                throw new DomainException('Choose a PDF, PNG, JPEG or plain text file.');
            }
        }
        if (strlen($bytes) > 2 * 1024 * 1024) { throw new DomainException('The maximum document size is 2 MiB.'); }
        $pdo->beginTransaction();
        $id = storeMedicalDocument($pdo, (int)$ids[1], (int)$ids[2], $title, $type, $bytes);
        $pdo->commit();
        $anchored = anchorMedicalDocument($pdo, $id);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Private document saved. '
            . ($anchored ? 'Fingerprint confirmed on Ethereum.' : 'Fingerprint confirmation pending.')];
        header('Location: ' . ($staff ? 'admin/dashboard.php' : 'documents.php?id=' . $id), true, 303);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = $e instanceof DomainException ? $e->getMessage() : 'Unable to save the document.';
        if (!($e instanceof DomainException)) { error_log('Medical document save failed: ' . get_class($e)); }
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Create medical document</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="assets/css/medical.css">
<script src="assets/js/medical-theme.js" defer></script>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark medical-navbar">
    <div class="container">
        <a class="navbar-brand" href="<?= $staff ? 'admin/dashboard.php' : 'doctors/index.php' ?>">CareStash Health</a>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-light btn-sm" href="<?= $staff ? 'admin/logout.php' : 'logout.php' ?>">Sign out</a>
        </div>
    </div>
</nav>
<main class="container health-dashboard document-page pt-4 pt-lg-5">
<div class="mb-3">
    <a class="btn btn-outline-primary" href="<?= $staff ? 'admin/dashboard.php' : 'documents.php' ?>">
        &larr; <?= $staff ? 'Back to dashboard' : 'All medical documents' ?>
    </a>
</div>
<header class="profile-banner health-welcome mb-4">
    <h1 class="h3 mb-1">Create medical document</h1>
    <p class="text-muted mb-0">The linked patient and responsible doctor can open the document. The doctor can share it with another account.</p>
</header>
<?php if ($error): ?><p role="alert" class="alert alert-danger"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<form class="card health-table-card" method="post" enctype="multipart/form-data">
<div class="card-body">
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
<label class="form-label" for="assignment">Patient and responsible doctor</label>
<select class="form-select mb-3" id="assignment" name="assignment" required><option value="">Select an assignment</option>
<?php foreach ($pairs as $p): $value = $p['patient_id'] . ':' . $p['doctor_id']; ?>
<option value="<?= $value ?>" <?= $value === $pair ? 'selected' : '' ?>><?= htmlspecialchars($p['patient_name'] . ' (#' . $p['patient_id'] . ') — ' . $p['doctor_name']) ?></option>
<?php endforeach; ?></select>
<label class="form-label" for="title">Document title</label><input class="form-control mb-3" name="title" id="title" required maxlength="150" value="<?= htmlspecialchars($title) ?>">
<label class="form-label" for="document">Upload a PDF, image or text file (up to 2 MiB)</label>
<input class="form-control mb-3" name="document" id="document" type="file" accept=".pdf,.png,.jpg,.jpeg,.txt">
<label class="form-label" for="note">Or write the document here</label><textarea class="form-control mb-4" name="note" id="note" rows="7"><?= htmlspecialchars($note) ?></textarea>
<button class="btn btn-success" <?= !$pairs ? 'disabled' : '' ?>>Save private document</button>
</div>
</form></main></body></html>
