<?php
require_once __DIR__ . '/document_access.php';

function loadDocumentPage(PDO $db, array $actor, string $pageUrl): array
{
    header('Cache-Control: private, no-store');
    header('Referrer-Policy: no-referrer');

    $options = ['options' => ['min_range' => 1]];
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, $options);
    $patient = $id === null ? filter_input(INPUT_GET, 'patient', FILTER_VALIDATE_INT, $options) : null;
    if ($id === false || $patient === false) {
        http_response_code(404);
        exit('Document unavailable.');
    }

    $ready = medicalDocumentsAvailable($db);
    $userId = (int)$actor['id'];
    $patientAccount = in_array($actor['role'], ['Patient', 'User'], true);
    $documents = $ready ? visibleDocuments($db, $userId, $id, false, $patient) : [];
    if (($id !== null || $patient !== null) && !$documents) {
        http_response_code(404);
        exit('Document unavailable.');
    }
    $document = $id === null ? null : $documents[0];

    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
    $token = $_SESSION['csrf_token'];
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (empty($document['can_manage']) || !is_string($_POST['csrf_token'] ?? null)
            || !hash_equals($token, $_POST['csrf_token'])) {
            http_response_code(403);
            exit('Request unavailable.');
        }
        $action = $_POST['action'] ?? '';
        $recipient = $_POST['recipient'] ?? '';
        try {
            if ($action === 'anchor') {
                $message = anchorMedicalDocument($db, $id)
                    ? 'Fingerprint confirmed on Ethereum.'
                    : 'Fingerprint confirmation is still pending.';
            } elseif (is_string($recipient) && (
                ($action === 'grant' && filter_var(trim($recipient), FILTER_VALIDATE_EMAIL))
                || ($action === 'revoke' && filter_var($recipient, FILTER_VALIDATE_INT, $options))
            )) {
                changeDocumentViewer($db, $userId, $id, $action, trim($recipient));
                $message = $action === 'grant' ? 'View access granted.' : 'View access revoked.';
            } else {
                throw new DomainException('Enter a valid CareStash account email or select a viewer to remove.');
            }
            $_SESSION['document_flash'] = $message;
            header('Location: ' . $pageUrl . 'id=' . $id, true, 303);
            exit;
        } catch (DomainException $e) {
            $error = $e->getMessage();
        } catch (PDOException $e) {
            error_log('Medical document access update failed: ' . $e->getCode());
            $error = 'Unable to update document access. Please try again.';
        }
    }

    $viewers = [];
    if (!empty($document['can_manage'])) {
        $q = $db->prepare("SELECT u.id, u.full_name, u.email,
            (u.status = 'Active' AND u.role IN ('Doctor','Admin')) AS grant_active
            FROM medical_document_viewers v JOIN users u ON u.id = v.user_id
            WHERE v.document_id = ? ORDER BY u.full_name, u.id");
        $q->execute([$id]);
        $viewers = $q->fetchAll();
    }

    $groups = [];
    if (!$patientAccount && !$document && $patient === null) {
        foreach ($documents as $item) {
            $patientId = (int)$item['patient_id'];
            $groups[$patientId] ??= ['name' => $item['patient_name'], 'count' => 0];
            $groups[$patientId]['count']++;
        }
    }
    $flash = $_SESSION['document_flash'] ?? '';
    unset($_SESSION['document_flash']);

    return [
        'document' => $document,
        'documents' => $documents,
        'patient' => $patient,
        'patient_account' => $patientAccount,
        'groups' => $groups,
        'viewers' => $viewers,
        'token' => $token,
        'error' => $error,
        'flash' => $flash,
        'ready' => $ready,
    ];
}
