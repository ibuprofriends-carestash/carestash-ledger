<?php
// Backfill immutable copies of the clinical documents predating US-07.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/clinical_document.php';

// Historical clinician names are free text. Only an explicitly verified doctor ID can gain access.
if ($argc === 4 && in_array($argv[1], ['lab','certificate'], true)) {
    $pdo->beginTransaction();
    $q = $pdo->prepare('SELECT id, patient_id FROM medical_documents WHERE source_type = ?
        AND source_id = ? AND doctor_user_id IS NULL FOR UPDATE');
    $q->execute([$argv[1], (int)$argv[2]]);
    $doc = $q->fetch();
    if (!$doc || !assignedDocumentDoctors($pdo, (int)$doc['patient_id'], (int)$argv[3])) {
        $pdo->rollBack(); fwrite(STDERR, "Select an imported document without an owner and a currently assigned doctor.\n"); exit(1);
    }
    $pdo->prepare('UPDATE medical_documents SET doctor_user_id = ? WHERE id = ?')
        ->execute([(int)$argv[3], $doc['id']]);
    $pdo->commit();
    exit("Responsible doctor recorded.\n");
}
if ($argc !== 1) { exit("Usage: php import_clinical_documents.php [lab|certificate SOURCE_ID VERIFIED_DOCTOR_USER_ID]\n"); }
foreach (['lab'=>'lab_requests','certificate'=>'medical_certificates'] as $kind => $table) {
    $last = 0;
    $scan = $pdo->prepare("SELECT s.id FROM $table s WHERE s.id > ? AND NOT EXISTS
        (SELECT 1 FROM medical_documents d WHERE d.source_type = ? AND d.source_id = s.id)
        ORDER BY s.id LIMIT 100");
    do {
        $scan->execute([$last, $kind]);
        $ids = $scan->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $last) {
            [$patient, $title, $bytes] = clinicalDocumentSnapshot($pdo, $kind, (int)$last);
            $q = $pdo->prepare("INSERT INTO medical_documents
                (patient_id,title,contents,media_type,digest,source_type,source_id,created_at)
                SELECT ?,?,?,'text/html',?,?,?,s." . ($kind === 'lab' ? 'requested_at' : 'issued_at') . "
                FROM $table s WHERE s.id = ? ON DUPLICATE KEY UPDATE id = medical_documents.id");
            $q->execute([$patient,$title,$bytes,hash('sha256',$bytes),$kind,$last,$last]);
        }
    } while ($ids);
}
echo "Clinical document import complete.\n";
