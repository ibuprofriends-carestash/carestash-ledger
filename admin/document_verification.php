
<?php

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/blockchain.php';
require_once __DIR__ . '/../includes/duplicate_guard.php';

$page_title = 'Blockchain Verification';

$errors = [];
$message = '';
$verification = null;
$health = null;
$connected = false;
$schemaReady = false;

// ========================================
// HELPER FUNCTIONS
// ========================================

function bcEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function bcDisplayDocumentStatus(array $document): string
{
    if (($document['status'] ?? '') === 'Revoked') {
        return 'Revoked';
    }

    if (!empty($document['expires_at'])) {
        $expiresAt = strtotime((string)$document['expires_at']);

        if ($expiresAt !== false && $expiresAt <= time()) {
            return 'Expired';
        }
    }

    return 'Valid';
}

// ========================================
// CSRF PROTECTION
// ========================================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));
}

// ========================================
// CHECK DATABASE MIGRATION
// ========================================

try {

    $pdo->query("
        SELECT transaction_hash,
               block_number,
               contract_address,
               chain_id,
               revoke_transaction_hash,
               revoke_block_number
        FROM blockchain_documents
        LIMIT 0
    ");

    $schemaReady = true;

} catch (Throwable $e) {

    error_log($e->getMessage());

    $errors[] =
        'Blockchain database migration is missing.';

}

// ========================================
// CHECK ETHEREUM CONNECTION
// ========================================

try {

    $health = blockchainHealth();

    $connected =
        !empty($health['connected']);

} catch (Throwable $e) {

    error_log($e->getMessage());

    $errors[] =
        'Blockchain is offline or unavailable. '
        . 'Check Hardhat and the Express API.';

}

// ========================================
// GET PATIENT RECORDS
// ========================================

$patients = $pdo->query("
    SELECT id, full_name
    FROM patients
    ORDER BY full_name
")->fetchAll(PDO::FETCH_ASSOC);

$registeredBy = (string)(
    $_SESSION['staff_name']
    ?? $_SESSION['admin_username']
    ?? 'staff'
);

// ========================================
// PROCESS FORM REQUESTS
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $token
        )
    ) {

        $errors[] =
            'Invalid request. Reload the page.';

    } elseif (!$connected || !$schemaReady) {

        $errors[] =
            'Blockchain operations are unavailable.';

    } else {

        $action = $_POST['action'] ?? '';

        // ====================================
        // REGISTER DOCUMENT ON ETHEREUM
        // ====================================

        if ($action === 'register') {

            $chainAttempted = false;
            $chainResult = null;

            try {

                $name = trim(
                    (string)($_POST['document_name'] ?? '')
                );

                $hash = normalizeBlockchainHash(
                    (string)($_POST['document_hash'] ?? '')
                );

                $patientId = (int)(
                    $_POST['patient_id'] ?? 0
                );

                $expiration = trim(
                    (string)($_POST['expires_at'] ?? '')
                );

                if (
                    $name === '' ||
                    strlen($name) > 150
                ) {

                    throw new RuntimeException(
                        'Enter a valid document name.'
                    );

                }

                // Validate selected patient.

                if ($patientId > 0) {

                    $check = $pdo->prepare("
                        SELECT id
                        FROM patients
                        WHERE id = ?
                    ");

                    $check->execute([$patientId]);

                    if (!$check->fetch()) {

                        throw new RuntimeException(
                            'Patient record does not exist.'
                        );

                    }

                }

                // Convert expiration to Unix timestamp.

                $expiresTimestamp = 0;
                $expiresAtValue = null;

                if ($expiration !== '') {

                    $timezone = new DateTimeZone(
                        'Asia/Manila'
                    );

                    $date = DateTimeImmutable::createFromFormat(
                        '!Y-m-d',
                        $expiration,
                        $timezone
                    );

                    if (
                        !$date ||
                        $date->format('Y-m-d') !== $expiration
                    ) {

                        throw new RuntimeException(
                            'Invalid expiration date.'
                        );

                    }

                    $date = $date->setTime(23, 59, 59);

                    $expiresTimestamp =
                        $date->getTimestamp();

                    $expiresAtValue =
                        $date->format('Y-m-d H:i:s');

                    if ($expiresTimestamp <= time()) {

                        throw new RuntimeException(
                            'Expiration must be in the future.'
                        );

                    }

                }

                // Prevent duplicate local records.
                dg_lock($pdo, 'doc:' . $hash);

                $localDuplicates = dg_find_duplicate_document_hash($pdo, $hash);

                if ($localDuplicates) {
                    throw new DuplicateRecordException(
                        'That document hash is already registered on the ledger, so it was not added again.',
                        0,
                        null
                    );
                }

                // Prevent duplicate blockchain records.
                $existing = blockchainVerifyDocument($hash);

                if (!empty($existing['exists'])) {
                    throw new DuplicateRecordException(
                        'This hash is already registered on Ethereum, so it was not added again.'
                    );
                }

                // =================================
                // EXECUTE ETHEREUM TRANSACTION
                // =================================

                $chainAttempted = true;

                $chainResult =
                    blockchainRegisterDocument(
                        $hash,
                        $expiresTimestamp
                    );

                // =================================
                // STORE LOCAL TRANSACTION REFERENCES
                // =================================

                $previous = $pdo->query("
                    SELECT chain_hash
                    FROM blockchain_documents
                    ORDER BY id DESC
                    LIMIT 1
                ")->fetchColumn()
                    ?: str_repeat('0', 64);

                // Preserve the legacy local hash field.

                $localChainHash = hash(
                    'sha256',
                    $previous . '|'
                    . $hash . '|'
                    . $name . '|'
                    . $registeredBy . '|'
                    . gmdate('c')
                );

                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    INSERT INTO blockchain_documents (
                        patient_id,
                        document_name,
                        document_hash,
                        chain_hash,
                        registered_by,
                        expires_at,
                        status,
                        transaction_hash,
                        block_number,
                        contract_address,
                        chain_id
                    )
                    VALUES (
                        ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?
                    )
                ");

                $stmt->execute([

                    $patientId > 0
                        ? $patientId
                        : null,

                    $name,

                    $hash,

                    $localChainHash,

                    $registeredBy,

                    $expiresAtValue,

                    $chainResult['status'],

                    $chainResult['transactionHash'],

                    $chainResult['blockNumber'],

                    $chainResult['contractAddress'],

                    $health['chainId']

                ]);

                $documentId =
                    (int)$pdo->lastInsertId();

                audit_log(
                    $pdo,
                    'register_document_hash',
                    'blockchain_document',
                    $documentId,
                    'Registered document on Ethereum. '
                    . 'Transaction: '
                    . $chainResult['transactionHash']
                );

                $pdo->commit();
                dg_unlock_all($pdo);

                $message =
                    'Document successfully registered on blockchain. '
                    . 'Block #'
                    . $chainResult['blockNumber']
                    . '. Transaction: '
                    . $chainResult['transactionHash'];

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                
                dg_unlock_all($pdo);

                if ($e instanceof DuplicateRecordException) {
                    dg_queue_warning(
                        'Duplicate document hash',
                        $e->getMessage(),
                        isset($localDuplicates) && $localDuplicates
                            ? array_map('dg_describe_document', $localDuplicates)
                            : []
                    );
                } elseif ($chainResult !== null) {

                error_log($e->getMessage());

                    $errors[] =
                        'Ethereum registration succeeded, '
                        . 'but saving the local database record failed. '
                        . 'Do not register the document again. '
                        . 'Reconciliation is required. Transaction: '
                        . $chainResult['transactionHash'];

                } elseif ($chainAttempted) {

                    $errors[] =
                        'Registration could not be confirmed. '
                        . 'Verify the hash on Ethereum before retrying.';

                } elseif ($e instanceof PDOException) {

                    $errors[] =
                        'Unable to read the document database.';

                } else {

                    $errors[] = $e->getMessage();

                }

            }

        }

        // ====================================
        // VERIFY DOCUMENT USING ETHEREUM
        // ====================================

        elseif ($action === 'verify') {

            try {

                $hash = normalizeBlockchainHash(
                    (string)($_POST['verify_hash'] ?? '')
                );

                // Ethereum is the source of truth.

                $verification =
                    blockchainVerifyDocument($hash);

                // Retrieve optional local metadata.

                $stmt = $pdo->prepare("
                    SELECT bd.*, p.full_name
                    FROM blockchain_documents bd
                    LEFT JOIN patients p
                        ON p.id = bd.patient_id
                    WHERE bd.document_hash = ?
                    LIMIT 1
                ");

                $stmt->execute([$hash]);

                $localDocument =
                    $stmt->fetch(PDO::FETCH_ASSOC);

                $verification['localDocument'] =
                    $localDocument ?: null;

                if ($localDocument) {
                    $verifiedStatus =
                        (string)($verification['status'] ?? '');

                    if (in_array(
                        $verifiedStatus,
                        ['Valid', 'Expired', 'Revoked'],
                        true
                    )) {
                        $sync = $pdo->prepare("
                            UPDATE blockchain_documents
                            SET status = ?
                            WHERE id = ?
                        ");

                        $sync->execute([
                            $verifiedStatus,
                            (int)$localDocument['id']
                        ]);

                        $localDocument['status'] =
                            $verifiedStatus;

                        $verification['localDocument'] =
                            $localDocument;
                    }
                }

                try {

                    audit_log(
                        $pdo,
                        'verify_document_hash',
                        'blockchain_document',
                        $localDocument
                            ? (int)$localDocument['id']
                            : null,
                        'Verified SHA-256 hash on Ethereum.'
                    );

                } catch (Throwable $auditError) {

                    error_log(
                        $auditError->getMessage()
                    );

                    $errors[] =
                        'Verification completed, '
                        . 'but audit logging failed.';

                }

            } catch (Throwable $e) {

                error_log($e->getMessage());

                $errors[] =
                    'Unable to verify the document. '
                    . 'Check the submitted hash and blockchain connection.';

            }

        }

        // ====================================
        // REVOKE DOCUMENT ON ETHEREUM
        // ====================================

        elseif ($action === 'revoke') {

            $chainAttempted = false;
            $chainResult = null;

            try {

                $documentId = (int)(
                    $_POST['document_id'] ?? 0
                );

                $reason = trim(
                    (string)($_POST['revoke_reason'] ?? '')
                );

                if (
                    $documentId <= 0 ||
                    $reason === '' ||
                    strlen($reason) > 255
                ) {

                    throw new RuntimeException(
                        'Provide a valid revocation reason.'
                    );

                }

                $stmt = $pdo->prepare("
                    SELECT *
                    FROM blockchain_documents
                    WHERE id = ?
                ");

                $stmt->execute([$documentId]);

                $document =
                    $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$document) {

                    throw new RuntimeException(
                        'Document record not found.'
                    );

                }

                if (
                    empty($document['transaction_hash']) ||
                    strcasecmp(
                        (string)$document['contract_address'],
                        (string)$health['contractAddress']
                    ) !== 0 ||
                    (string)$document['chain_id']
                        !== (string)$health['chainId']
                ) {

                    throw new RuntimeException(
                        'This record is not linked to the active Ethereum contract.'
                    );

                }

                $hash = normalizeBlockchainHash(
                    $document['document_hash']
                );

                $existing =
                    blockchainVerifyDocument($hash);

                if (empty($existing['exists'])) {

                    throw new RuntimeException(
                        'Document not found on the active blockchain.'
                    );

                }

                if ($existing['status'] === 'Revoked') {

                    throw new RuntimeException(
                        'Document is already revoked on Ethereum. '
                        . 'Local records may require reconciliation.'
                    );

                }

                // Execute the blockchain revocation.

                $chainAttempted = true;

                $chainResult =
                    blockchainRevokeDocument($hash);

                // Save local revocation references.

                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    UPDATE blockchain_documents
                    SET status = 'Revoked',
                        revoked_at = CURRENT_TIMESTAMP,
                        revoked_by = ?,
                        revoke_reason = ?,
                        revoke_transaction_hash = ?,
                        revoke_block_number = ?
                    WHERE id = ?
                ");

                $stmt->execute([

                    $registeredBy,

                    $reason,

                    $chainResult['transactionHash'],

                    $chainResult['blockNumber'],

                    $documentId

                ]);

                audit_log(
                    $pdo,
                    'revoke_document_hash',
                    'blockchain_document',
                    $documentId,
                    'Revoked document on Ethereum. '
                    . 'Reason: ' . $reason
                    . ' | Transaction: '
                    . $chainResult['transactionHash']
                );

                $pdo->commit();

                $message =
                    'Document successfully revoked on blockchain. '
                    . 'Block #'
                    . $chainResult['blockNumber'];

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($e->getMessage());

                if ($chainResult !== null) {

                    $errors[] =
                        'Ethereum revocation succeeded, '
                        . 'but the local database update failed. '
                        . 'Reconciliation is required. Transaction: '
                        . $chainResult['transactionHash'];

                } elseif ($chainAttempted) {

                    $errors[] =
                        'Revocation could not be confirmed. '
                        . 'Verify the document on Ethereum before retrying.';

                } elseif ($e instanceof PDOException) {

                    $errors[] =
                        'Unable to read the document database.';

                } else {

                    $errors[] = $e->getMessage();

                }

            }

        }

    }

}

// ========================================
// REFRESH NETWORK STATISTICS
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $health = blockchainHealth();

        $connected =
            !empty($health['connected']);

    } catch (Throwable $e) {

        $connected = false;

    }

}

// ========================================
// FETCH REGISTERED DOCUMENTS
// ========================================

$registered = [];

if ($schemaReady) {

    $registered = $pdo->query("
        SELECT bd.*, p.full_name
        FROM blockchain_documents bd
        LEFT JOIN patients p
            ON p.id = bd.patient_id
        ORDER BY bd.registered_at DESC, bd.id DESC
        LIMIT 100
    ")->fetchAll(PDO::FETCH_ASSOC);

}

include __DIR__ . '/includes/header.php';

?>

<style>

    /* BLOCKCHAIN DASHBOARD */

    .blockchain-workspace {
        width: 100%;
        padding-bottom: 100px;
    }

    .blockchain-workspace h1 {
        font-weight: 750;
        letter-spacing: -.8px;
    }

    .blockchain-card {
        border-radius: 18px;
        padding: 25px;
        height: 100%;
    }

    .network-card {
        border-radius: 18px;
        padding: 25px;
        margin-bottom: 25px;
    }

    .network-header {
        display: flex;
        align-items: center;
        gap: 15px;
        flex-wrap: wrap;
        margin-bottom: 20px;
    }

    .network-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 50px;
        height: 50px;
        border-radius: 13px;
        background: #e4f4eb;
        color: #24765f;
        font-size: 25px;
    }

    .network-stat {
        padding: 15px;
        border-radius: 12px;
        background: rgba(100, 150, 140, .07);
    }

    .network-stat strong {
        display: block;
        font-size: 28px;
        font-weight: 750;
        color: #24765f;
    }

    .network-stat small {
        font-size: 12px;
        opacity: .8;
    }

    .network-status {
        margin-left: auto;
        font-size: 12px;
        font-weight: 650;
    }

    .network-connected {
        color: #24765f;
    }

    .network-offline {
        color: #d44353;
    }

    /* FILE SELECTION */

    .file-picker {
        text-align: center;
        border: 2px dashed #a8cfc2;
        border-radius: 14px;
        padding: 24px 16px;
        background: rgba(36, 118, 95, .04);
        margin-bottom: 18px;
    }

    .file-picker > i {
        display: block;
        color: #24765f;
        font-size: 34px;
        margin-bottom: 8px;
    }

    .file-picker strong {
        display: block;
        margin-bottom: 5px;
    }

    .file-picker input {
        margin-top: 12px;
    }

    .file-picker small {
        font-size: 12px;
    }

    .hash-input {
        font-family: Consolas, monospace;
        font-size: 12px;
    }

    .blockchain-button {
        width: 100%;
        padding: 12px;
        border-radius: 10px;
        font-weight: 650;
    }

    /* VERIFICATION RESULT */

    .verification-result {
        padding: 24px;
        border-radius: 14px;
        margin-top: 24px;
        text-align: center;
    }

    .verification-result > i {
        display: block;
        font-size: 42px;
        margin-bottom: 12px;
    }

    .verification-details {
        text-align: left;
        font-size: 13px;
        overflow-wrap: anywhere;
    }

    /* DOCUMENT TABLE */

    .blockchain-table th {
        white-space: nowrap;
        font-size: 11px;
        text-transform: uppercase;
        padding: 14px;
    }

    .blockchain-table td {
        font-size: 13px;
        padding: 16px 14px;
        vertical-align: middle;
    }

    .transaction-reference {
        display: block;
        max-width: 210px;
        overflow-wrap: anywhere;
        font-family: Consolas, monospace;
        font-size: 11px;
    }

    .revoke-form {
        min-width: 180px;
    }

    .revoke-form input {
        margin-bottom: 7px;
    }

    /* DARK MODE */

    [data-theme="dark"] .network-icon {
        background: #24483e;
        color: #76d7be;
    }

    [data-theme="dark"] .network-stat strong,
    [data-theme="dark"] .network-connected,
    [data-theme="dark"] .file-picker > i {
        color: #76d7be;
    }

    [data-theme="dark"] .file-picker {
        background: #172420;
        border-color: #41554f;
    }

    [data-theme="dark"] .network-offline {
        color: #ffabb7;
    }

    @media (max-width: 768px) {

        .blockchain-card,
        .network-card {
            padding: 18px;
        }

        .network-stat strong {
            font-size: 22px;
        }

    }

</style>

<main class="blockchain-workspace medical-documents">

    <!-- PAGE HEADING -->

    <div class="page-heading mb-4">

        <p class="text-success fw-semibold
                  text-uppercase small mb-1">

            Integrity ledger

        </p>

        <h1 class="h2 mb-2">

            Blockchain verification

        </h1>

        <p class="text-muted">

            Register, verify and revoke document
            fingerprints using Ethereum smart contracts.

        </p>

    </div>

    <!-- NETWORK INFORMATION -->

    <div class="card network-card">

        <div class="network-header">

            <div class="network-icon">
                <i class="bi bi-boxes"></i>
            </div>

            <div>

                <h5 class="mb-1">

                    Ethereum development network

                </h5>

                <small class="text-muted">

                    Smart contract document registry

                </small>

            </div>

            <span class="network-status
                <?= $connected
                    ? 'network-connected'
                    : 'network-offline' ?>">

                <i class="bi bi-circle-fill"></i>

                <?= $connected
                    ? 'Connected'
                    : 'Offline' ?>

            </span>

        </div>

        <div class="row g-3">

            <div class="col-4">

                <div class="network-stat">

                    <small>Chain ID</small>

                    <strong>
                        <?= $connected
                            ? bcEscape($health['chainId'])
                            : '—' ?>
                    </strong>

                </div>

            </div>

            <div class="col-4">

                <div class="network-stat">

                    <small>Latest block</small>

                    <strong>
                        <?= $connected
                            ? bcEscape($health['blockNumber'])
                            : '—' ?>
                    </strong>

                </div>

            </div>

            <div class="col-4">

                <div class="network-stat">

                    <small>On-chain documents</small>

                    <strong>
                        <?= $connected
                            ? bcEscape($health['totalDocuments'])
                            : '—' ?>
                    </strong>

                </div>

            </div>

        </div>

        <?php if ($connected): ?>

            <div class="small text-muted mt-3"
                 style="overflow-wrap:anywhere">

                Contract:
                <?= bcEscape($health['contractAddress']) ?>

            </div>

        <?php endif; ?>

    </div>

    <!-- SUCCESS MESSAGE -->

    <?php if ($message !== ''): ?>

        <div class="alert alert-success"
             style="overflow-wrap:anywhere">

            <i class="bi bi-check-circle"></i>

            <?= bcEscape($message) ?>

        </div>

    <?php endif; ?>

    <!-- ERROR MESSAGES -->

    <?php if (!empty($errors)): ?>

        <div class="alert alert-danger"
             style="overflow-wrap:anywhere">

            <ul class="mb-0">

                <?php foreach ($errors as $error): ?>

                    <li><?= bcEscape($error) ?></li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>

    <div class="row g-4">

        <!-- REGISTER DOCUMENT -->

        <div class="col-lg-6">

            <div class="card blockchain-card">

                <h2 class="h5 section-heading mb-4">

                    <i class="bi bi-file-earmark-plus"></i>

                    Register document

                </h2>

                <a class="btn btn-outline-success mb-3" href="document_create.php">
                    Create or upload a private medical document
                </a>

                <form method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= bcEscape(
                               $_SESSION['csrf_token']
                           ) ?>">

                    <input type="hidden"
                           name="action"
                           value="register">

                    <label class="form-label"
                           for="document_name">

                        Document name

                    </label>

                    <input type="text"
                           id="document_name"
                           name="document_name"
                           class="form-control mb-3"
                           maxlength="150"
                           placeholder="Medical certificate"
                           required>

                    <label class="form-label"
                           for="patient_id">

                        Patient record (optional)

                    </label>

                    <select id="patient_id"
                            name="patient_id"
                            class="form-select mb-3">

                        <option value="0">

                            Not linked to a patient

                        </option>

                        <?php foreach ($patients as $patient): ?>

                            <option value="<?= (int)$patient['id'] ?>">

                                #<?= (int)$patient['id'] ?>

                                · <?= bcEscape($patient['full_name']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <!-- LOCAL FILE HASHING -->

                    <div class="file-picker">

                        <i class="bi bi-cloud-arrow-up"></i>

                        <strong>Choose document</strong>

                        <small class="text-muted">

                            This form hashes the file in your browser and submits only its fingerprint.

                        </small>

                        <input type="file"
                               id="registerFile"
                               class="form-control"
                               aria-label="Choose document to register">

                        <div id="registerFileStatus"
                             class="small mt-2"
                             aria-live="polite"></div>

                    </div>

                    <label class="form-label"
                           for="document_hash">

                        SHA-256 document hash

                    </label>

                    <input type="text"
                           id="document_hash"
                           name="document_hash"
                           class="form-control hash-input mb-3"
                           pattern="[A-Fa-f0-9]{64}"
                           maxlength="64"
                           placeholder="Automatically generated"
                           required>

                    <label class="form-label"
                           for="expires_at">

                        Expiration date (optional)

                    </label>

                    <input type="date"
                           id="expires_at"
                           name="expires_at"
                           class="form-control mb-4"
                           min="<?= bcEscape(
                               (new DateTimeImmutable(
                                   'now',
                                   new DateTimeZone('Asia/Manila')
                               ))->format('Y-m-d')
                           ) ?>">

                    <button type="submit"
                            class="btn btn-success blockchain-button"
                            <?= !$connected || !$schemaReady
                                ? 'disabled'
                                : '' ?>>

                        <i class="bi bi-boxes"></i>

                        Register on blockchain

                    </button>

                </form>

            </div>

        </div>

        <!-- VERIFY DOCUMENT -->

        <div class="col-lg-6">

            <div class="card blockchain-card">

                <h2 class="h5 section-heading mb-4">

                    <i class="bi bi-shield-check"></i>

                    Verify document

                </h2>

                <form method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= bcEscape(
                               $_SESSION['csrf_token']
                           ) ?>">

                    <input type="hidden"
                           name="action"
                           value="verify">

                    <div class="file-picker">

                        <i class="bi bi-file-earmark-check"></i>

                        <strong>Choose document</strong>

                        <small class="text-muted">

                            Compare its fingerprint
                            against Ethereum.

                        </small>

                        <input type="file"
                               id="verifyFile"
                               class="form-control"
                               aria-label="Choose document to verify">

                        <div id="verifyFileStatus"
                             class="small mt-2"
                             aria-live="polite"></div>

                    </div>

                    <label class="form-label"
                           for="verify_hash">

                        SHA-256 document hash

                    </label>

                    <input type="text"
                           id="verify_hash"
                           name="verify_hash"
                           class="form-control hash-input mb-4"
                           pattern="[A-Fa-f0-9]{64}"
                           maxlength="64"
                           placeholder="Automatically generated"
                           required>

                    <button type="submit"
                            class="btn btn-primary blockchain-button"
                            <?= !$connected || !$schemaReady
                                ? 'disabled'
                                : '' ?>>

                        <i class="bi bi-shield-check"></i>

                        Verify on blockchain

                    </button>

                </form>

                <!-- VERIFICATION RESULT -->

                <?php if ($verification !== null): ?>

                    <?php

                    $status =
                        $verification['status'];

                    $valid =
                        !empty($verification['exists'])
                        && $status === 'Valid';

                    $alertClass = $valid
                        ? 'alert-success'
                        : 'alert-warning';

                    $local =
                        $verification['localDocument']
                        ?? null;

                    ?>

                    <div class="alert
                         <?= $alertClass ?>
                         verification-result">

                        <i class="bi <?= $valid
                            ? 'bi-shield-check'
                            : 'bi-shield-exclamation' ?>"></i>

                        <h4>

                            <?= $valid
                                ? 'Verified on blockchain'
                                : bcEscape($status) ?>

                        </h4>

                        <?php if (!empty($verification['exists'])): ?>

                            <p>

                                Document status:

                                <strong>
                                    <?= bcEscape($status) ?>
                                </strong>

                            </p>

                            <div class="verification-details">

                                <?php if ($local): ?>

                                    <p>

                                        Local document name:
                                        <?= bcEscape(
                                            $local['document_name']
                                        ) ?>

                                    </p>

                                <?php endif; ?>

                                <p>

                                    Registered at:
                                    <?= bcEscape(
                                        $verification['registeredAt']
                                        ?? '—'
                                    ) ?>

                                </p>

                                <p>

                                    Registered by wallet:
                                    <?= bcEscape(
                                        $verification['registeredBy']
                                        ?? '—'
                                    ) ?>

                                </p>

                                <?php if (
                                    !empty($verification['expiresAt'])
                                    && $verification['expiresAt'] !== '1970-01-01T00:00:00.000Z'
                                ): ?>

                                    <p>

                                        Expiration:
                                        <?= bcEscape(
                                            $verification['expiresAt']
                                        ) ?>

                                    </p>

                                <?php endif; ?>

                                <?php if (
                                    $status === 'Revoked'
                                    && !empty($verification['revokedAt'])
                                ): ?>

                                    <p>

                                        Revoked at:
                                        <?= bcEscape(
                                            $verification['revokedAt']
                                        ) ?>

                                    </p>

                                <?php endif; ?>

                                <p class="mb-0">

                                    Contract:
                                    <?= bcEscape(
                                        $verification['contractAddress']
                                    ) ?>

                                </p>

                            </div>

                        <?php else: ?>

                            <p class="mb-0">

                                This document fingerprint
                                is not registered on the
                                active Ethereum contract.

                            </p>

                        <?php endif; ?>

                    </div>

                <?php else: ?>

                    <div class="text-center
                                text-muted mt-5">

                        <i class="bi bi-shield-check"
                           style="font-size:48px"></i>

                        <p class="mt-2">

                            Ready for blockchain verification.

                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </div>

    <!-- REGISTERED DOCUMENT TABLE -->

    <div class="card blockchain-card mt-4">

        <div class="d-flex justify-content-between
                    align-items-center mb-3">

            <h2 class="h5 mb-0">

                Registered documents

            </h2>

            <small class="text-muted">

                <?= count($registered) ?> shown

            </small>

        </div>

        <p class="small text-muted">

            Transaction references are stored locally.
            Use Verify on blockchain to confirm
            the current on-chain status.

        </p>

        <div class="table-responsive">

            <table class="table table-hover
                          blockchain-table">

                <thead>

                    <tr>
                        <th>Document</th>
                        <th>Patient</th>
                        <th>SHA-256 hash</th>
                        <th>Transaction</th>
                        <th>Block</th>
                        <th>Document status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($registered as $document): ?>

                        <?php

                        $hasTransaction =
                            !empty($document['transaction_hash']);

                        $matchesNetwork =
                            $connected &&
                            $hasTransaction &&
                            strcasecmp(
                                (string)$document['contract_address'],
                                (string)$health['contractAddress']
                            ) === 0 &&
                            (string)$document['chain_id']
                                === (string)$health['chainId'];

                        ?>

                        <tr>

                            <td>

                                <strong>

                                    <?= bcEscape(
                                        $document['document_name']
                                    ) ?>

                                </strong>

                                <div class="small text-muted">

                                    <?= bcEscape(
                                        $document['registered_at']
                                    ) ?>

                                </div>

                            </td>

                            <td>

                                <?= bcEscape(
                                    $document['full_name']
                                    ?? 'Not linked'
                                ) ?>

                            </td>

                            <td>

                                <span class="transaction-reference">

                                    <?= bcEscape(
                                        $document['document_hash']
                                    ) ?>

                                </span>

                            </td>

                            <td>

                                <?php if ($hasTransaction): ?>

                                    <span class="transaction-reference">

                                        <?= bcEscape(
                                            $document['transaction_hash']
                                        ) ?>

                                    </span>

                                    <?php if (!empty(
                                        $document['revoke_transaction_hash']
                                    )): ?>

                                        <small class="text-muted">

                                            Revocation transaction

                                        </small>

                                        <span class="transaction-reference">

                                            <?= bcEscape(
                                                $document['revoke_transaction_hash']
                                            ) ?>

                                        </span>

                                    <?php endif; ?>

                                <?php else: ?>

                                    <span class="text-muted">

                                        Legacy local record

                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <?= $hasTransaction
                                    ? '#' . bcEscape(
                                        $document['block_number']
                                    )
                                    : '—' ?>

                            </td>

                            <td>

                                <?php if (!$hasTransaction): ?>

                                    <span class="badge bg-secondary">

                                        Legacy

                                    </span>

                                <?php else: ?>

                                    <?php
                                    $displayStatus =
                                        bcDisplayDocumentStatus(
                                            $document
                                        );

                                    $statusClass =
                                        $displayStatus === 'Valid'
                                            ? 'bg-success'
                                            : (
                                                $displayStatus === 'Expired'
                                                    ? 'bg-warning text-dark'
                                                    : 'bg-danger'
                                            );
                                    ?>

                                    <span class="badge <?= $statusClass ?>">

                                        <?= bcEscape(
                                            $displayStatus
                                        ) ?>

                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <!-- VERIFY ACTION -->

                                <form method="POST" class="mb-2">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= bcEscape(
                                               $_SESSION['csrf_token']
                                           ) ?>">

                                    <input type="hidden"
                                           name="action"
                                           value="verify">

                                    <input type="hidden"
                                           name="verify_hash"
                                           value="<?= bcEscape(
                                               $document['document_hash']
                                           ) ?>">

                                    <button type="submit"
                                            class="btn btn-outline-primary btn-sm"
                                            <?= !$connected
                                                ? 'disabled'
                                                : '' ?>>

                                        <i class="bi bi-shield-check"></i>

                                        Verify

                                    </button>

                                </form>

                                <!-- REVOKE ACTION -->

                                <?php if (
                                    $matchesNetwork &&
                                    $document['status'] !== 'Revoked'
                                ): ?>

                                    <form method="POST"
                                          class="revoke-form"
                                          onsubmit="return confirm(
                                              'Revoke this document on Ethereum?'
                                          );">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= bcEscape(
                                                   $_SESSION['csrf_token']
                                               ) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="revoke">

                                        <input type="hidden"
                                               name="document_id"
                                               value="<?= (int)$document['id'] ?>">

                                        <input type="text"
                                               name="revoke_reason"
                                               class="form-control form-control-sm"
                                               placeholder="Revocation reason"
                                               maxlength="255"
                                               required>

                                        <button type="submit"
                                                class="btn btn-outline-danger btn-sm">

                                            <i class="bi bi-x-circle"></i>

                                            Revoke

                                        </button>

                                    </form>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (!$registered): ?>

                        <tr>

                            <td colspan="7"
                                class="text-center text-muted py-5">

                                <i class="bi bi-files"
                                   style="font-size:30px"></i>

                                <p class="mt-2 mb-0">

                                    No documents registered yet.

                                </p>

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</main>

<!-- AUTOMATIC SHA-256 FILE HASHING -->

<script>

function setupFileHasher(
    fileInputId,
    hashInputId,
    statusId,
    nameInputId = null
) {

    const fileInput =
        document.getElementById(fileInputId);

    const hashInput =
        document.getElementById(hashInputId);

    const status =
        document.getElementById(statusId);

    const form =
        fileInput.closest('form');

    const submitButton =
        form.querySelector('button[type="submit"]');

    const initiallyDisabled =
        submitButton.disabled;

    let hashing = false;
    let generation = 0;

    hashInput.addEventListener('input', function () {

        if (!hashing) {

            fileInput.value = '';

            status.textContent =
                'Using manually entered hash.';

        }

    });

    form.addEventListener('submit', function (event) {

        if (hashing) {
            event.preventDefault();
        }

    });

    fileInput.addEventListener('change', async function () {

        const currentGeneration = ++generation;

        const file = fileInput.files[0];

        hashInput.value = '';
        hashInput.readOnly = false;

        hashing = false;

        if (!file) {

            status.textContent = '';

            submitButton.disabled =
                initiallyDisabled;

            return;

        }

        hashing = true;

        hashInput.readOnly = true;

        submitButton.disabled = true;

        status.textContent =
            'Generating SHA-256 fingerprint...';

        status.className =
            'small text-muted mt-2';

        try {

            // Limit memory usage in the browser.

            if (file.size > 25 * 1024 * 1024) {

                throw new Error(
                    'Maximum file size is 25 MB.'
                );

            }

            if (!window.crypto?.subtle) {

                throw new Error(
                    'Automatic hashing requires localhost or HTTPS.'
                );

            }

            const buffer = await file.arrayBuffer();

            const digest =
                await crypto.subtle.digest(
                    'SHA-256',
                    buffer
                );

            const hash =
                Array.from(new Uint8Array(digest))
                    .map(byte =>
                        byte.toString(16)
                            .padStart(2, '0')
                    )
                    .join('');

            if (currentGeneration !== generation) {
                return;
            }

            hashInput.value = hash;

            status.textContent =
                'SHA-256 fingerprint generated successfully.';

            status.className =
                'small text-success mt-2';

            if (nameInputId) {

                const nameInput =
                    document.getElementById(nameInputId);

                if (!nameInput.value.trim()) {

                    nameInput.value =
                        file.name.slice(0, 150);

                }

            }

        } catch (error) {

            if (currentGeneration !== generation) {
                return;
            }

            hashInput.value = '';

            status.textContent =
                error.message;

            status.className =
                'small text-danger mt-2';

        } finally {

            if (currentGeneration === generation) {

                hashing = false;

                hashInput.readOnly = false;

                submitButton.disabled =
                    initiallyDisabled;

            }

        }

    });

}

// Register document file picker.

setupFileHasher(
    'registerFile',
    'document_hash',
    'registerFileStatus',
    'document_name'
);

// Verify document file picker.

setupFileHasher(
    'verifyFile',
    'verify_hash',
    'verifyFileStatus'
);

</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
