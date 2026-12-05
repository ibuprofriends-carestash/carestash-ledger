<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/document_creation.php';

$documentForm = loadDocumentCreation($pdo, null);
$documentCreateFlash = $_SESSION['staff_document_flash'] ?? '';
unset($_SESSION['staff_document_flash']);
$documentBackUrl = 'document_verification.php';
$documentBackLabel = 'Document status';
$documentChartUrl = $documentForm['context_patient_id'] === null
    ? null
    : 'view.php?id=' . $documentForm['context_patient_id'];
$page_title = 'Create Medical Document';

require __DIR__ . '/includes/header.php';
?>
<main class="medical-documents">
    <?php require __DIR__ . '/../includes/document_form.php'; ?>
</main>
<?php
require __DIR__ . '/includes/footer.php';
