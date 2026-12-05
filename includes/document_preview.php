<?php
if (!isset($document, $type)) {
    http_response_code(404);
    exit;
}

$documentUrl = 'documents.php?id=' . (int)$document['id'];
$title = htmlspecialchars($document['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$clinicalSheet = $type === 'text/html';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $title ?> | CareStash</title>
    <link rel="stylesheet" href="assets/css/document-preview.css">
    <script src="assets/js/document-preview.js" defer></script>
</head>
<body class="document-preview">
    <header class="preview-toolbar">
        <div class="preview-heading">
            <a class="preview-button" href="<?= htmlspecialchars($documentUrl) ?>">
                <span aria-hidden="true">&larr;</span> Document Details
            </a>
            <h1><?= $title ?></h1>
        </div>
        <div class="preview-actions">
            <div class="preview-zoom" id="preview-zoom" role="group" aria-label="Document zoom" hidden>
                <button type="button" class="preview-button preview-zoom-step" id="preview-zoom-out" aria-label="Zoom out">&minus;</button>
                <output id="preview-zoom-value" aria-live="polite">100%</output>
                <button type="button" class="preview-button preview-zoom-step" id="preview-zoom-in" aria-label="Zoom in">+</button>
                <button type="button" class="preview-button" id="preview-fit">Fit Width</button>
            </div>
            <button type="button" class="preview-button" id="preview-print" hidden>Print</button>
            <a class="preview-button preview-download" href="<?= htmlspecialchars($documentUrl . '&download=1') ?>">Download</a>
        </div>
    </header>
    <main class="preview-stage" tabindex="0" aria-label="Document preview">
        <div class="preview-page" id="preview-page">
            <div class="preview-sheet<?= $clinicalSheet ? ' preview-sheet-clinical' : '' ?>" id="preview-sheet">
                <?php if ($clinicalSheet): ?>
                    <iframe class="preview-frame" id="preview-frame"
                            title="<?= $title ?>" sandbox="allow-same-origin allow-modals"
                            referrerpolicy="no-referrer"
                            srcdoc="<?= htmlspecialchars($document['contents'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></iframe>
                <?php elseif ($type === 'text/plain'): ?>
                    <pre class="preview-text"><?= htmlspecialchars($document['contents'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></pre>
                <?php else: ?>
                    <img class="preview-image" src="<?= htmlspecialchars($documentUrl . '&open=1') ?>" alt="<?= $title ?>">
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>
