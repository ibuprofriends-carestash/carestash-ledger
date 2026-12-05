<?php
require_once __DIR__ . '/document_access.php';

function clinicalDocumentSnapshot(PDO $db, string $kind, int $sourceId): array
{
    $documentTemplate = true;
    if ($kind === 'lab') {
        $q = $db->prepare('SELECT lr.*, p.full_name, p.date_of_birth, p.gender, p.contact_number, p.blood_type, p.allergies
            FROM lab_requests lr JOIN patients p ON p.id = lr.patient_id WHERE lr.id = ?');
        $q->execute([$sourceId]);
        $request = $q->fetch(PDO::FETCH_ASSOC);
        if (!$request) { throw new DomainException('Lab request unavailable.'); }
        $patient = $request['patient_id'];
        $tests = preg_split('/\r\n|\r|\n/', trim($request['tests']));
        $title = 'Laboratory Request #' . $sourceId;
    } elseif ($kind === 'certificate') {
        $q = $db->prepare('SELECT c.*, p.full_name, p.date_of_birth FROM medical_certificates c
            JOIN patients p ON p.id = c.patient_id WHERE c.id = ?');
        $q->execute([$sourceId]);
        $certificate = $q->fetch(PDO::FETCH_ASSOC);
        if (!$certificate) { throw new DomainException('Certificate unavailable.'); }
        $patient = $certificate['patient_id'];
        $title = 'Medical Certificate Draft #' . $sourceId;
    } else { throw new InvalidArgumentException('Unknown document type.'); }
    static $styles = null;
    $styles ??= file_get_contents(__DIR__ . '/document_templates/sheet.css');
    if ($styles === false) {
        throw new RuntimeException('Document styles are unavailable.');
    }
    ob_start();
    include __DIR__ . '/document_templates/' . $kind . '.php';
    $article = ob_get_clean();
    $safeTitle = htmlspecialchars($title);
    $bytes = <<<HTML
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>$safeTitle</title>
        <style>$styles</style>
    </head>
    <body>
    $article
    </body>
    </html>
    HTML;
    return [(int)$patient, $title, $bytes];
}

function saveClinicalDocument(PDO $db, string $kind, int $sourceId, int $doctor): int
{
    [$patient, $title, $bytes] = clinicalDocumentSnapshot($db, $kind, $sourceId);
    return storeMedicalDocument($db, $patient, $doctor, $title, 'text/html', $bytes, $kind, $sourceId);
}
