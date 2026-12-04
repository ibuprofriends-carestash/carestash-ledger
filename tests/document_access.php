<?php
// CLI regression checks. All fixtures live in connection-local temporary tables.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/document_access.php';
$db = new PDO(getenv('TEST_DB_DSN') ?: 'mysql:host=localhost;dbname=health_records_db;charset=utf8mb4',
    getenv('TEST_DB_USER') ?: 'root', getenv('TEST_DB_PASSWORD') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
foreach (['users','patients','patient_accounts','patient_doctors','medical_documents','medical_document_viewers'] as $table) {
    $db->exec("CREATE TEMPORARY TABLE qa_template LIKE $table");
    $db->exec("CREATE TEMPORARY TABLE $table LIKE qa_template");
    $db->exec('DROP TEMPORARY TABLE qa_template');
}
function expectAccess($condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
    echo "PASS $message\n";
}
foreach ([1=>'Doctor', 2=>'User', 3=>'Doctor', 4=>'Admin', 5=>'User'] as $id=>$role) {
    $db->prepare("INSERT INTO users (id, full_name,email,username,password,role,status)
        VALUES (?, 'QA',?,?, 'fixture',?, 'Active')")->execute([$id,"qa$id@example.test","qa$id",$role]);
}
$db->exec("INSERT INTO patients (id,full_name,date_of_birth,gender) VALUES
    (1,'QA','2000-01-01','Other'),(2,'QA','2000-01-01','Other')");
$db->exec('INSERT INTO patient_accounts (user_id,patient_id) VALUES (2,1),(5,2)');
$db->exec('INSERT INTO patient_doctors (patient_id,doctor_user_id) VALUES (1,1),(1,3),(2,1)');
$db->beginTransaction();
$first = storeMedicalDocument($db,1,1,'First','text/plain','identical');
$second = storeMedicalDocument($db,1,3,'Second','text/plain','identical');
$third = storeMedicalDocument($db,2,1,'Third','text/plain','another patient');
$db->commit();
$read = static function ($who,$id) use ($db) { return visibleDocuments($db,$who,$id); };
expectAccess($read(1,$first) && $read(2,$first) && !$read(3,$first) && !$read(4,$first),
    'Only the designated doctor and linked patient start with access.');
expectAccess(!$read(1,$second) && $read(3,$second), 'Identical file bytes have independent permissions.');
$listedIds = static function (int $viewer, ?int $patient = null) use ($db): array {
    return array_map('intval', array_column(visibleDocuments($db, $viewer, patient: $patient), 'id'));
};
expectAccess($listedIds(1) === [$first, $third] && $listedIds(1, 2) === [$third],
    'Patient filters keep same-name patients separate and exclude documents assigned to another doctor.');
expectAccess($listedIds(2, 1) === [$second, $first] && $listedIds(2, 2) === [],
    'A patient cannot list another patient’s documents.');
changeDocumentViewer($db,1,$first,'grant','qa5@example.test');
changeDocumentViewer($db,1,$first,'grant','qa5@example.test');
expectAccess($read(5,$first) && !$read(5,$second), 'A repeated grant applies to one document.');
expectAccess($listedIds(5, 1) === [$first] && $listedIds(5, 2) === [$third],
    'A shared document appears alongside the viewer’s own patient group with the same access rules.');
try {
    changeDocumentViewer($db,5,$first,'grant','qa4@example.test');
    throw new RuntimeException('Unexpected permission change');
} catch (DomainException $e) { expectAccess(!$read(4,$first), 'A viewer cannot delegate access.'); }
$db->exec("UPDATE users SET status='Inactive' WHERE id=5");
expectAccess(!$read(5,$first), 'A disabled recipient loses access.');
$db->exec("UPDATE users SET status='Active' WHERE id=5");
changeDocumentViewer($db,1,$first,'revoke','5');
expectAccess(!$read(5,$first) && $read(1,$first) && $read(2,$first), 'Revocation preserves default viewers.');
$db->exec('DELETE FROM patient_doctors WHERE doctor_user_id=1');
expectAccess(!$read(1,$first), 'Removing the clinical assignment ends owner access.');
$db->exec('DELETE FROM patient_accounts WHERE user_id=2');
expectAccess(!$read(2,$first), 'A removed patient link no longer authorizes reads.');
