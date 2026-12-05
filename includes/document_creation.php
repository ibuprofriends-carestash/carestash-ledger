<?php
require_once __DIR__ . '/document_access.php';

function loadDocumentCreation(PDO $db, ?int $doctorId): array
{
    header('Cache-Control: private, no-store');
    header('Referrer-Policy: no-referrer');

    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
    $ready = medicalDocumentsAvailable($db);
    $patientId = filter_input(INPUT_GET, 'patient', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $staffPatientId = $doctorId === null && $patientId ? $patientId : null;
    $assignments = $ready ? assignedDocumentDoctors($db, $staffPatientId, $doctorId) : [];
    // Leave room in a database packet for the prepared statement's other parameters.
    $packetKiB = $ready ? intdiv((int)$db->query('SELECT @@SESSION.max_allowed_packet')->fetchColumn(), 1024) : 0;
    $maxBytes = min(MEDICAL_DOCUMENT_MAX_BYTES, max(0, $packetKiB - 4) * 1024);
    $limitLabel = $maxBytes === MEDICAL_DOCUMENT_MAX_BYTES ? '2 MiB' : intdiv($maxBytes, 1024) . ' KiB';
    $error = '';
    $title = '';
    $note = '';
    $assignment = '';
    $contextPatientId = null;
    if ($patientId) {
        $patientAssignments = array_values(array_filter(
            $assignments,
            static fn(array $option): bool => $patientId === (int)$option['patient_id']
        ));
        if ($patientAssignments) {
            $contextPatientId = $patientId;
            if (count($patientAssignments) === 1) {
                $assignment = $patientId . ':' . $patientAssignments[0]['doctor_id'];
            }
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            http_response_code(403);
            exit('Request expired.');
        }
        $title = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
        $assignment = is_string($_POST['assignment'] ?? null) ? $_POST['assignment'] : '';
        $note = is_string($_POST['note'] ?? null) ? trim($_POST['note']) : '';
        try {
            if (!$ready) {
                throw new DomainException('Medical documents are currently unavailable.');
            }
            if (!preg_match('/^.{1,150}$/us', $title)
                || !preg_match('/^([1-9][0-9]*):([1-9][0-9]*)$/D', $assignment, $ids)) {
                throw new DomainException('Enter a title and select a patient and responsible doctor.');
            }
            if ($doctorId !== null && $doctorId !== (int)$ids[2]) {
                throw new DomainException('Select a patient assigned to you.');
            }
            if ($staffPatientId !== null && $staffPatientId !== (int)$ids[1]) {
                throw new DomainException('Select a responsible doctor for this patient.');
            }
            [$type, $bytes] = readMedicalDocumentInput($_FILES['document'] ?? null, $note, $maxBytes, $limitLabel);
            $db->beginTransaction();
            $id = storeMedicalDocument($db, (int)$ids[1], (int)$ids[2], $title, $type, $bytes);
            $db->commit();

            $confirmed = anchorMedicalDocument($db, $id);
            $message = 'Private document saved. '
                . ($confirmed ? 'Fingerprint confirmed on Ethereum.' : 'Fingerprint confirmation pending.');
            if ($doctorId === null) {
                $_SESSION['staff_document_flash'] = $message;
                $location = 'document_create.php' . ($contextPatientId === null ? '' : '?patient=' . $contextPatientId);
            } else {
                $_SESSION['document_flash'] = $message;
                $location = 'documents.php?id=' . $id;
            }
            header('Location: ' . $location, true, 303);
            exit;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($e instanceof DomainException) {
                $error = $e->getMessage();
            } else {
                error_log('Medical document save failed: ' . $e->getCode());
                $error = 'Unable to save the document. Please try again.';
            }
        }
    }

    return [
        'ready' => $ready,
        'assignments' => $assignments,
        'context_patient_id' => $contextPatientId,
        'assignment' => $assignment,
        'title' => $title,
        'note' => $note,
        'error' => $error,
        'limit_label' => $limitLabel,
    ];
}

function readMedicalDocumentInput(?array $file, string $note, int $maxBytes, string $limitLabel): array
{
    $hasFile = ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($hasFile === ($note !== '')) {
        throw new DomainException('Choose one file or enter the document text.');
    }
    if (!$hasFile) {
        if (strlen($note) > $maxBytes) {
            throw new DomainException('The maximum document size is ' . $limitLabel . '.');
        }
        return ['text/plain', $note];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_string($file['tmp_name'])
        || !is_uploaded_file($file['tmp_name']) || $file['size'] < 1 || $file['size'] > $maxBytes) {
        throw new DomainException('Choose a readable file of up to ' . $limitLabel . '.');
    }
    $bytes = file_get_contents($file['tmp_name']);
    if ($bytes === false || $bytes === '' || strlen($bytes) > $maxBytes) {
        throw new DomainException('Choose a readable file of up to ' . $limitLabel . '.');
    }
    $type = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    // Fileinfo sometimes classifies short or unbroken UTF-8 text as binary.
    if ($type === 'application/octet-stream' && preg_match('//u', $bytes) === 1
        && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $bytes) === 0) {
        $type = 'text/plain';
    }
    if (!isset(MEDICAL_DOCUMENT_EXTENSIONS[$type]) || $type === 'text/html') {
        throw new DomainException('Choose a PDF, PNG, JPEG or plain text file.');
    }
    return [$type, $bytes];
}
