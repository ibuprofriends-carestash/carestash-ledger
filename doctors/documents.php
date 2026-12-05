<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/document_browser.php';

$documentActor = documentAccount($pdo);
if (!$documentActor || !in_array($documentActor['role'], ['Doctor', 'Admin'], true)) {
    http_response_code(403);
    exit('Sign in with an active doctor or portal account.');
}

$documentPageUrl = 'documents.php?';
$documentCreateUrl = $documentActor['role'] === 'Doctor' ? 'documents.php?create=1' : null;
$creatingDocument = $documentCreateUrl !== null && isset($_GET['create']);
if ($creatingDocument) {
    require_once __DIR__ . '/../includes/document_creation.php';
    $documentForm = loadDocumentCreation($pdo, (int)$documentActor['id']);
    $documentBackUrl = 'documents.php';
    $documentBackLabel = 'Medical Documents';
    $documentChartUrl = $documentForm['context_patient_id'] === null
        ? null
        : 'patient_view.php?id=' . $documentForm['context_patient_id'];
    $documentCreateFlash = '';
} else {
    $documentPage = loadDocumentPage($pdo, $documentActor, $documentPageUrl);
    if ($documentCreateUrl && $documentPage['patient'] !== null) {
        $documentCreateUrl .= '&patient=' . $documentPage['patient'];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Medical Documents - CareStash Health</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/css/medical.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/doctor-portal.css">
    <link rel="stylesheet" href="../assets/css/portal-unified.css">
    <script src="../assets/js/medical-theme.js" defer></script>
    <?php if (!$creatingDocument): ?>
        <script src="../assets/js/document-search.js" defer></script>
    <?php endif; ?>
</head>
<body class="doctor-portal">
<?php require __DIR__ . '/includes/sidebar.php'; ?>
<main class="doctor-workspace">
    <header class="doctor-topbar">Workspace / Medical Documents</header>
    <div class="doctor-content">
        <?php require __DIR__ . ($creatingDocument ? '/../includes/document_form.php' : '/../includes/document_list.php'); ?>
    </div>
</main>
</body>
</html>
