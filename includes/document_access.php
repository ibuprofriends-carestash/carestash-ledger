<?php
require_once __DIR__ . '/blockchain.php';
require_once __DIR__ . '/duplicate_guard.php';
require_once __DIR__ . '/patient_link.php';

const MEDICAL_DOCUMENT_MAX_BYTES = 2 * 1024 * 1024;
const MEDICAL_DOCUMENT_EXTENSIONS = [
    'application/pdf' => 'pdf',
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'text/plain' => 'txt',
    'text/html' => 'html',
];

function medicalDocumentsAvailable(PDO $db): bool
{
    return carestashTableExists($db, 'medical_documents')
        && carestashTableExists($db, 'medical_document_viewers');
}

function documentAccount(PDO $db): ?array
{
    // Staff IDs in admins and account IDs in users are separate identity domains.
    if (isset($_SESSION['admin_id']) || empty($_SESSION['USERID'])) {
        return null;
    }
    $stmt = $db->prepare("SELECT id, role FROM users WHERE id = ? AND status = 'Active'");
    $stmt->execute([$_SESSION['USERID']]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function documentDoctorCondition(): string
{
    return "(u.role = 'Doctor' AND d.doctor_user_id = u.id AND EXISTS
        (SELECT 1 FROM patient_doctors pd WHERE pd.patient_id = d.patient_id AND pd.doctor_user_id = u.id))";
}

function visibleDocuments(PDO $db, int $user, ?int $id = null, bool $withContents = false, ?int $patient = null): array
{
    $doctor = documentDoctorCondition();
    $sql = "SELECT d.id, d.patient_id, p.full_name AS patient_name,
                   d.title, d.media_type, d.created_at, d.anchored_at, d.transaction_hash,
                   d.digest, $doctor AS can_manage" . ($withContents ? ', d.contents' : '') . "
            FROM medical_documents d JOIN users u ON u.id = ? AND u.status = 'Active'
            JOIN patients p ON p.id = d.patient_id
            WHERE ($doctor OR (u.role IN ('User','Patient') AND EXISTS
                (SELECT 1 FROM patient_accounts a WHERE a.patient_id = d.patient_id AND a.user_id = u.id))
                OR (u.role IN ('Doctor','Admin') AND EXISTS
                    (SELECT 1 FROM medical_document_viewers v WHERE v.document_id = d.id AND v.user_id = u.id)))";
    $args = [$user];
    if ($id !== null) {
        $sql .= ' AND d.id = ?';
        $args[] = $id;
    }
    if ($patient !== null) {
        $sql .= ' AND d.patient_id = ?';
        $args[] = $patient;
    }
    $stmt = $db->prepare($sql . ' ORDER BY p.full_name, d.patient_id, d.id DESC');
    $stmt->execute($args);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function assignedDocumentDoctors(PDO $db, ?int $patient = null, ?int $doctor = null, bool $validOnly = true): array
{
    $sql = "SELECT p.id AS patient_id, p.full_name AS patient_name, u.id AS doctor_id, u.full_name AS doctor_name
            FROM patient_doctors pd JOIN users u ON u.id = pd.doctor_user_id
            JOIN patients p ON p.id = pd.patient_id
            WHERE u.role = 'Doctor' AND u.status = 'Active'";
    if ($validOnly) {
        $sql .= " AND p.record_status = 'Valid'";
    }
    $args = [];
    if ($patient !== null) { $sql .= ' AND p.id = ?'; $args[] = $patient; }
    if ($doctor !== null) { $sql .= ' AND u.id = ?'; $args[] = $doctor; }
    $q = $db->prepare($sql . ' ORDER BY p.full_name, u.full_name');
    $q->execute($args);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

// Caller owns the transaction, including any source record being created.
function storeMedicalDocument(PDO $db, int $patient, int $doctor, string $title, string $type,
                              string $bytes, ?string $source = null, ?int $sourceId = null): int
{
    if (!$db->inTransaction()) {
        throw new LogicException('Saving a medical document requires an active transaction.');
    }
    $q = $db->prepare("SELECT pd.doctor_user_id FROM patient_doctors pd
        JOIN users u ON u.id = pd.doctor_user_id JOIN patients p ON p.id = pd.patient_id
        WHERE pd.patient_id = ? AND u.id = ? AND u.role = 'Doctor' AND u.status = 'Active'
        AND p.record_status = 'Valid' FOR UPDATE");
    $q->execute([$patient, $doctor]);
    if (!$q->fetchColumn()) {
        throw new DomainException('Select an active doctor assigned to this patient.');
    }
    // Send the bytes as a bound binary value so SQL escaping does not inflate the packet.
    $emulatePrepares = (bool)$db->getAttribute(PDO::ATTR_EMULATE_PREPARES);
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    try {
        $q = $db->prepare('INSERT INTO medical_documents
            (patient_id, doctor_user_id, title, media_type, contents, digest, source_type, source_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $q->bindValue(1, $patient, PDO::PARAM_INT);
        $q->bindValue(2, $doctor, PDO::PARAM_INT);
        $q->bindValue(3, $title);
        $q->bindValue(4, $type);
        $q->bindValue(5, $bytes, PDO::PARAM_LOB);
        $q->bindValue(6, hash('sha256', $bytes));
        $q->bindValue(7, $source, $source === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $q->bindValue(8, $sourceId, $sourceId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $q->execute();
    } finally {
        $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, $emulatePrepares);
    }
    return (int)$db->lastInsertId();
}

// Saving the document commits first. An offline chain must not lose the original or its permissions.
function anchorMedicalDocument(PDO $db, int $id): bool
{
    $locked = false;
    try {
        $q = $db->prepare('SELECT digest, anchored_at FROM medical_documents WHERE id = ?');
        $q->execute([$id]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) { return false; }
        if ($row['anchored_at'] !== null) { return true; }
        $locked = dg_lock($db, 'doc:' . $row['digest']);
        if (!$locked) {
            return false;
        }
        $proof = blockchainVerifyDocument($row['digest'], true);
        if (!empty($proof['exists'])) {
            $receipt = $proof;
        } else {
            try {
                $receipt = blockchainRegisterDocument($row['digest']);
            } catch (RuntimeException $exception) {
                // Another request may have registered the same fingerprint first.
                $receipt = blockchainVerifyDocument($row['digest'], true);
                if (empty($receipt['exists'])) {
                    throw $exception;
                }
            }
        }
        if (empty($receipt['transactionHash']) || !isset($receipt['chainId'], $receipt['blockNumber'])) {
            throw new RuntimeException('Incomplete blockchain receipt.');
        }
        $db->beginTransaction();
        // The verification register contains the receipt. Clinical identities and viewers stay private.
        $previous = $db->query('SELECT chain_hash FROM blockchain_documents ORDER BY id DESC LIMIT 1')
            ->fetchColumn() ?: str_repeat('0', 64);
        $index = $db->prepare("INSERT INTO blockchain_documents (document_name, document_hash, chain_hash,
            registered_by, status, transaction_hash, block_number, contract_address, chain_id)
            VALUES ('Private medical document', ?, ?, 'CareStash', ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE id = blockchain_documents.id");
        $index->execute([$row['digest'], hash('sha256', $previous . '|' . $row['digest'] . '|' . $receipt['transactionHash']),
            $receipt['status'], $receipt['transactionHash'], $receipt['blockNumber'], $receipt['contractAddress'], $receipt['chainId']]);
        $db->prepare('UPDATE medical_documents SET anchored_at = UTC_TIMESTAMP(), transaction_hash = ? WHERE id = ?')
            ->execute([$receipt['transactionHash'], $id]);
        $db->commit();
        return true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        error_log('Medical document fingerprint confirmation pending for document ' . $id);
        return false;
    } finally {
        if ($locked) {
            dg_unlock_all($db);
        }
    }
}

function changeDocumentViewer(PDO $db, int $actor, int $document, string $action, string $recipient): void
{
    $db->beginTransaction();
    try {
        $q = $db->prepare("SELECT d.id FROM medical_documents d JOIN users u ON u.id = ?
            WHERE u.status = 'Active' AND d.id = ? AND " . documentDoctorCondition() . ' FOR UPDATE');
        $q->execute([$actor, $document]);
        if (!$q->fetchColumn()) { throw new DomainException('This document is unavailable.'); }
        if ($action === 'grant') {
            $q = $db->prepare("SELECT id FROM users
                WHERE email = ? AND status = 'Active' AND role IN ('Doctor','Admin') FOR UPDATE");
            $q->execute([$recipient]);
            $viewer = (int)$q->fetchColumn();
            if (!$viewer) { throw new DomainException('Enter the email of an active CareStash doctor or administrator account.'); }
            if ($viewer === $actor) {
                throw new DomainException('This account already has access by default.');
            }
            $db->prepare('INSERT INTO medical_document_viewers (document_id,user_id) VALUES (?,?)
                ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)')->execute([$document, $viewer]);
        } elseif ($action === 'revoke') {
            $db->prepare('DELETE FROM medical_document_viewers WHERE document_id = ? AND user_id = ?')
                ->execute([$document, (int)$recipient]);
        } else {
            throw new DomainException('Unknown permission change.');
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        throw $e;
    }
}

function redirectClinicalDocument(PDO $db, string $kind, int $source): void
{
    header('Cache-Control: private, no-store');
    $account = documentAccount($db);
    if (!$account || $source < 1 || !medicalDocumentsAvailable($db)) {
        http_response_code(404);
        exit('Document unavailable.');
    }
    $q = $db->prepare('SELECT id FROM medical_documents WHERE source_type = ? AND source_id = ?');
    $q->execute([$kind, $source]);
    $id = (int)$q->fetchColumn();
    if (!$id || !visibleDocuments($db, (int)$account['id'], $id)) {
        http_response_code(404); exit('Document unavailable.');
    }
    header('Location: ../documents.php?id=' . $id . '&open=1');
    exit;
}
