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
$open = isset($_GET['open']) || isset($_GET['download']);
if ($open && !$id) { http_response_code(404); exit('Document unavailable.'); }
$docs = visibleDocuments($pdo, $user, $id, $open);
if ($id !== null && !$docs) { http_response_code(404); exit('Document unavailable.'); }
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
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Medical documents</title><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"></head>
<body><main class="container py-4" style="max-width:55rem"><a href="<?= $doc ? 'documents.php' : $home ?>"><?= $doc ? 'All medical documents' : 'Portal home' ?></a>
<h1 class="h3 mt-3"><?= $doc ? htmlspecialchars($doc['title']) : 'Medical documents' ?></h1>
<?php if ($flash): ?><p role="status" class="alert alert-info"><?= htmlspecialchars($flash) ?></p><?php endif; ?>
<?php if ($error): ?><p role="alert" class="alert alert-danger"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<?php if (!$doc): ?>
<?php if ($actor['role'] === 'Doctor'): ?><a class="btn btn-success mb-3" href="document_create.php">Create or upload a document</a><?php endif; ?>
<?php if (!$docs): ?><p>No documents are available to this account.</p><?php endif; ?>
<ul class="list-group"><?php foreach ($docs as $item): ?><li class="list-group-item"><a href="?id=<?= (int)$item['id'] ?>"><?= htmlspecialchars($item['title']) ?></a> · <?= htmlspecialchars($item['created_at']) ?></li><?php endforeach; ?></ul>
<?php else: ?>
<p>Saved <?= htmlspecialchars($doc['created_at']) ?> · <?= $doc['anchored_at'] ? 'Fingerprint confirmed on Ethereum' : 'Fingerprint confirmation pending' ?></p>
<a class="btn btn-success" href="?id=<?= $id ?>&amp;open=1">Open document</a>
<a class="btn btn-outline-secondary" href="?id=<?= $id ?>&amp;download=1">Download</a>
<details class="my-3"><summary>Fingerprint</summary><code class="text-break"><?= htmlspecialchars($doc['digest']) ?></code></details>
<?php if ($doc['can_manage']): ?>
<?php if (!$doc['anchored_at']): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= $token ?>"><button class="btn btn-outline-secondary" name="action" value="anchor">Retry fingerprint registration</button></form><?php endif; ?>
<h2 class="h5 mt-4">People with additional view access</h2>
<?php foreach ($viewers as $v): ?><form method="post" class="mb-2">
<input type="hidden" name="csrf_token" value="<?= $token ?>"><input type="hidden" name="recipient" value="<?= (int)$v['id'] ?>">
<?= htmlspecialchars($v['full_name'] . ' (' . $v['email'] . ')') ?>
<button class="btn btn-outline-danger btn-sm" name="action" value="revoke">Revoke access</button></form><?php endforeach; ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= $token ?>">
<label for="recipient">CareStash account email</label><input type="email" id="recipient" name="recipient" class="form-control mb-2" required>
<button class="btn btn-outline-success" name="action" value="grant">Grant view access</button></form>
<?php endif; endif; ?></main></body></html>
