<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/document_access.php';

header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');

$actor = documentAccount($pdo);
if (!$actor) {
    http_response_code(403);
    exit('Sign in with an active CareStash account to view medical documents.');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$download = isset($_GET['download']);
if (!isset($_GET['open']) && !$download) {
    $location = in_array($actor['role'], ['Patient', 'User'], true)
        ? 'patients/index.php?tab=documents'
        : 'doctors/documents.php';
    $params = array_filter([
        'id' => $id,
        'patient' => filter_input(INPUT_GET, 'patient', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]),
    ]);
    if ($params) {
        $location .= (str_contains($location, '?') ? '&' : '?') . http_build_query($params);
    }
    header('Location: ' . $location, true, 303);
    exit;
}

$document = $id && medicalDocumentsAvailable($pdo)
    ? (visibleDocuments($pdo, (int)$actor['id'], $id, true)[0] ?? null)
    : null;
$type = $document['media_type'] ?? '';
if (!isset(MEDICAL_DOCUMENT_EXTENSIONS[$type])) {
    http_response_code(404);
    exit('Document unavailable.');
}

header('Content-Type: ' . $type . (str_starts_with($type, 'text/') ? '; charset=UTF-8' : ''));
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
if ($type === 'text/html') {
    header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'");
}
$disposition = $download ? 'attachment' : 'inline';
header('Content-Disposition: ' . $disposition . '; filename="medical-document-' . $id . '.'
    . MEDICAL_DOCUMENT_EXTENSIONS[$type] . '"');
echo $document['contents'];
