<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/document_access.php';

header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
$actor = documentAccount($pdo);
if (!$actor) { http_response_code(403); exit('Sign in with an active user account.'); }
$user = (int)$actor['id'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$patient = $id === null ? filter_input(INPUT_GET, 'patient', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;
$open = isset($_GET['open']) || isset($_GET['download']);
if ($open && !$id) { http_response_code(404); exit('Document unavailable.'); }
if ($patient === false) { http_response_code(404); exit('No documents are available for this patient.'); }
$docs = visibleDocuments($pdo, $user, $id, $open, $patient);
if ($id !== null && !$docs) { http_response_code(404); exit('Document unavailable.'); }
if ($patient !== null && !$docs) { http_response_code(404); exit('No documents are available for this patient.'); }
$doc = $id === null ? null : $docs[0];
if ($open) {
    $ext = ['text/html'=>'html','text/plain'=>'txt','application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'];
    $mime = $doc['media_type'];
    header('Content-Type: ' . $mime . (strpos($mime, 'text/') === 0 ? '; charset=UTF-8' : ''));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'");
    $disposition = isset($_GET['download']) ? 'attachment' : 'inline';
    header('Content-Disposition: ' . $disposition . '; filename="medical-document-' . $id . '.' . $ext[$mime] . '"');
    echo $doc['contents']; exit;
}
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['csrf_token'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$doc || !$doc['can_manage'] || !is_string($_POST['csrf_token'] ?? null)
        || !hash_equals($token, $_POST['csrf_token'])) { http_response_code(403); exit('Request unavailable.'); }
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'anchor') {
            $message = anchorMedicalDocument($pdo, $id) ? 'Fingerprint confirmed on Ethereum.' : 'Confirmation is still pending.';
        } else {
            changeDocumentViewer($pdo, $user, $id, $action, trim((string)($_POST['recipient'] ?? '')));
            $message = $action === 'grant' ? 'View access granted.' : 'View access revoked.';
        }
        $_SESSION['flash'] = ['message' => $message];
        header('Location: documents.php?id=' . $id, true, 303); exit;
    } catch (DomainException $e) { $error = $e->getMessage(); }
}
$flash = $_SESSION['flash']['message'] ?? '';
unset($_SESSION['flash']);
$viewers = [];
if ($doc && $doc['can_manage']) {
    $q = $pdo->prepare('SELECT u.id, u.full_name, u.email FROM medical_document_viewers v
        JOIN users u ON u.id = v.user_id WHERE v.document_id = ? ORDER BY u.full_name');
    $q->execute([$id]); $viewers = $q->fetchAll(PDO::FETCH_ASSOC);
}
$home = ['Doctor'=>'doctors/index.php','Admin'=>'admin/index.php'][$actor['role']] ?? 'patients/index.php';
$accounts = [];
if (!$doc && $patient === null) {
    foreach ($docs as $item) {
        $patientId = (int)$item['patient_id'];
        $accounts[$patientId] ??= ['name' => $item['patient_name'], 'count' => 0];
        $accounts[$patientId]['count']++;
    }
}
$backHref = $home;
$backLabel = 'Back to portal home';
$heading = 'Medical documents';
if ($doc) {
    $backHref = 'documents.php?patient=' . (int)$doc['patient_id'];
    $backLabel = 'Back to patient documents';
    $heading = $doc['title'];
} elseif ($patient !== null) {
    $backHref = 'documents.php';
    $backLabel = 'All patient accounts';
    $heading = $docs[0]['patient_name'];
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Medical documents</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="assets/css/medical.css">
<script src="assets/js/medical-theme.js" defer></script>
<script src="assets/js/document-search.js" defer></script>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark medical-navbar">
    <div class="container">
        <a class="navbar-brand" href="<?= $home ?>">CareStash Health</a>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-light btn-sm" href="logout.php">Sign out</a>
        </div>
    </div>
</nav>
<main class="container health-dashboard document-page pt-4 pt-lg-5">
<div class="mb-3">
    <a class="btn btn-outline-primary" href="<?= $backHref ?>">
        &larr; <?= $backLabel ?>
    </a>
</div>
<header class="profile-banner health-welcome mb-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
    <h1 class="h3 text-break mb-0"><?= htmlspecialchars($heading) ?></h1>
    <?php if (!$doc && $actor['role'] === 'Doctor'): ?>
        <a class="btn btn-success" href="document_create.php">Create or upload a document</a>
    <?php endif; ?>
</header>
<?php if ($flash): ?><p role="status" class="alert alert-info"><?= htmlspecialchars($flash) ?></p><?php endif; ?>
<?php if ($error): ?><p role="alert" class="alert alert-danger"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<?php if (!$doc && $docs): ?>
    <div class="mb-3" id="document-search-controls" hidden>
        <label class="form-label" for="document-search"><?= $patient === null ? 'Search patient accounts' : 'Search documents' ?></label>
        <input class="form-control" type="search" id="document-search" aria-controls="document-results"
               placeholder="<?= $patient === null ? 'Enter a patient name or ID' : 'Enter a document title' ?>" autocomplete="off">
    </div>
<?php endif; ?>
<?php if (!$doc && $patient === null): ?>
<?php if ($accounts): ?>
    <h2 class="h5 section-heading">Patient accounts</h2>
    <ul class="health-table-card list-unstyled document-list mb-0" id="document-results">
        <?php foreach ($accounts as $patientId => $account): ?>
            <li class="position-relative d-flex flex-wrap align-items-baseline justify-content-between gap-2 px-3 px-sm-4 py-3"
                data-search-text="<?= htmlspecialchars($account['name']) ?> Patient #<?= $patientId ?>">
                <div>
                    <a class="stretched-link fw-semibold text-break" href="?patient=<?= $patientId ?>"><?= htmlspecialchars($account['name']) ?></a>
                    <span class="d-block small text-muted">Patient #<?= $patientId ?></span>
                </div>
                <span class="small text-muted"><?= $account['count'] ?> <?= $account['count'] === 1 ? 'document' : 'documents' ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php else: ?>
    <div class="dashboard-empty"><p>No documents are available to this account.</p></div>
<?php endif; ?>
<?php elseif (!$doc): ?>
    <h2 class="h5 section-heading">Available documents</h2>
    <ul class="health-table-card list-unstyled document-list mb-0" id="document-results">
        <?php foreach ($docs as $item): ?>
            <li class="position-relative d-flex flex-wrap align-items-baseline justify-content-between gap-2 px-3 px-sm-4 py-3"
                data-search-text="<?= htmlspecialchars($item['title']) ?>">
                <a class="stretched-link fw-semibold text-break" href="?id=<?= (int)$item['id'] ?>"><?= htmlspecialchars($item['title']) ?></a>
                <span class="small text-muted"><?= htmlspecialchars($item['created_at']) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php else: ?>
<section class="card health-table-card"><div class="card-body">
<p>Saved <?= htmlspecialchars($doc['created_at']) ?> · <?= $doc['anchored_at'] ? 'Fingerprint confirmed on Ethereum' : 'Fingerprint confirmation pending' ?></p>
<div class="d-flex flex-wrap gap-2">
    <a class="btn btn-success" href="?id=<?= $id ?>&amp;open=1">Open document</a>
    <a class="btn btn-outline-secondary" href="?id=<?= $id ?>&amp;download=1">Download</a>
</div>
<details class="my-3"><summary>Fingerprint</summary><code class="text-break"><?= htmlspecialchars($doc['digest']) ?></code></details>
<?php if ($doc['can_manage']): ?>
<?php if (!$doc['anchored_at']): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= $token ?>"><button class="btn btn-outline-secondary" name="action" value="anchor">Retry fingerprint registration</button></form><?php endif; ?>
<h2 class="h5 section-heading mt-4">People with additional view access</h2>
<?php foreach ($viewers as $v): ?><form method="post" class="mb-2">
<input type="hidden" name="csrf_token" value="<?= $token ?>"><input type="hidden" name="recipient" value="<?= (int)$v['id'] ?>">
<?= htmlspecialchars($v['full_name'] . ' (' . $v['email'] . ')') ?>
<button class="btn btn-outline-danger btn-sm" name="action" value="revoke">Revoke access</button></form><?php endforeach; ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= $token ?>">
<label class="form-label" for="recipient">CareStash account email</label><input type="email" id="recipient" name="recipient" class="form-control mb-2" required>
<button class="btn btn-outline-success" name="action" value="grant">Grant view access</button></form>
<?php endif; ?>
</div></section>
<?php endif; ?>
<?php if (!$doc && $docs): ?>
    <p class="text-muted mt-3 mb-0" id="document-search-status" role="status"></p>
<?php endif; ?>
</main></body></html>
