<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header('Location: users.php');
    exit;
}

$stmt = $pdo->prepare("SELECT id, full_name, username, email, role, status FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header('Location: users.php');
    exit;
}

$page_title = 'Link Patient Record';
$errors = [];

$linkStmt = $pdo->prepare("SELECT patient_id FROM patient_accounts WHERE user_id = ?");
$linkStmt->execute([$id]);
$currentLinkedId = $linkStmt->fetchColumn();
$currentLinkedId = $currentLinkedId === false ? '' : (string)$currentLinkedId;

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$patientsStmt = $pdo->prepare("
    SELECT
        p.id,
        p.full_name,
        p.date_of_birth,
        p.gender,
        p.contact_number,
        p.doctor_name,
        p.record_status
    FROM patients p
    LEFT JOIN patient_accounts pa ON pa.patient_id = p.id
    WHERE pa.user_id IS NULL OR pa.user_id = ?
    ORDER BY p.full_name ASC, p.id ASC
");
$patientsStmt->execute([$id]);
$availablePatients = $patientsStmt->fetchAll(PDO::FETCH_ASSOC);

$selectedPatientId = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? trim((string)($_POST['patient_id'] ?? ''))
    : $currentLinkedId;

$isEligibleUser = (($user['role'] ?? '') === 'User');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = 'The request expired. Reload the page and try again.';
    }

    if (!$isEligibleUser) {
        $errors[] = 'Only accounts with the User role can be linked to a patient record.';
    }

    if ($selectedPatientId !== '') {
        if (!ctype_digit($selectedPatientId)) {
            $errors[] = 'Invalid patient record selection.';
        } else {
            $patientCheck = $pdo->prepare("SELECT id, record_status FROM patients WHERE id = ?");
            $patientCheck->execute([(int)$selectedPatientId]);
            $targetPatient = $patientCheck->fetch(PDO::FETCH_ASSOC);

            if (!$targetPatient) {
                $errors[] = 'Selected patient record does not exist.';
            } elseif (($targetPatient['record_status'] ?? 'Valid') !== 'Valid') {
                $errors[] = 'Cannot link to a record marked Invalid.';
            } else {
                $ownerCheck = $pdo->prepare("SELECT user_id FROM patient_accounts WHERE patient_id = ?");
                $ownerCheck->execute([(int)$selectedPatientId]);
                $ownerId = $ownerCheck->fetchColumn();
                if ($ownerId !== false && (int)$ownerId !== $id) {
                    $errors[] = 'That patient record is already linked to another user account.';
                }
            }
        }
    }

    if (empty($errors)) {
        $pdo->beginTransaction();
        try {
            if ($selectedPatientId === '') {
                $unlinkStmt = $pdo->prepare("DELETE FROM patient_accounts WHERE user_id = ?");
                $unlinkStmt->execute([$id]);
                $flashMessage = $currentLinkedId !== ''
                    ? 'Patient record unlinked from user account.'
                    : 'No patient link was saved.';
            } else {
                $saveStmt = $pdo->prepare("
                    INSERT INTO patient_accounts (user_id, patient_id)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE patient_id = VALUES(patient_id)
                ");
                $saveStmt->execute([$id, (int)$selectedPatientId]);
                $flashMessage = 'User account linked to Patient #' . (int)$selectedPatientId . '.';
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $_SESSION['flash'] = ['type' => 'success', 'message' => $flashMessage];
        header('Location: users.php');
        exit;
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h3 class="mb-0">Link Patient Record</h3>
        <small class="text-muted">Associate a portal login with a single patient record</small>
    </div>
    <div class="d-flex gap-2">
        <a href="user_edit.php?id=<?= (int)$id ?>" class="btn btn-sm btn-outline-secondary">Edit User</a>
        <a href="users.php" class="btn btn-sm btn-outline-secondary">&larr; Back to Users</a>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?>
                <li><?= htmlspecialchars($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card p-4 mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h4 class="h6 text-muted text-uppercase mb-0">Account Summary</h4>
        <span class="badge <?= $currentLinkedId !== '' ? 'bg-success' : 'bg-secondary' ?>">
            <?= $currentLinkedId !== '' ? 'Currently Linked: Patient #' . (int)$currentLinkedId : 'Not Linked' ?>
        </span>
    </div>

    <div class="row g-3 small">
        <div class="col-sm-6 col-md-3">
            <span class="text-muted d-block">Full Name</span>
            <strong><?= htmlspecialchars((string)($user['full_name'] ?? '')) ?></strong>
        </div>
        <div class="col-sm-6 col-md-3">
            <span class="text-muted d-block">Username</span>
            <strong><?= htmlspecialchars((string)($user['username'] ?? '')) ?></strong>
        </div>
        <div class="col-sm-6 col-md-4">
            <span class="text-muted d-block">Email</span>
            <strong><?= htmlspecialchars((string)($user['email'] ?? '')) ?></strong>
        </div>
        <div class="col-sm-6 col-md-2">
            <span class="text-muted d-block">Role &amp; Status</span>
            <span class="badge bg-secondary"><?= htmlspecialchars((string)($user['role'] ?? '')) ?></span>
            <span class="badge <?= ($user['status'] ?? '') === 'Active' ? 'bg-success' : 'bg-danger' ?>">
                <?= htmlspecialchars((string)($user['status'] ?? '')) ?>
            </span>
        </div>
    </div>
</div>

<div class="card p-4">
    <form method="POST" action="link_patient.php?id=<?= (int)$id ?>">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <?php if (!$isEligibleUser): ?>
            <div class="alert alert-warning mb-3">
                Only accounts with the <strong>User</strong> role can be linked to a patient record. Update this account's role on the <a href="user_edit.php?id=<?= (int)$id ?>">Edit User</a> page if needed.
            </div>
        <?php endif; ?>

        <div class="mb-3">
            <label class="form-label" for="patient_id">Select Patient Record</label>
            <select id="patient_id"
                    name="patient_id"
                    class="form-select"
                    <?= !$isEligibleUser ? 'disabled' : '' ?>>
                <option value="">No patient record linked (Unlink)</option>
                <?php foreach ($availablePatients as $patient): ?>
                    <?php
                    $isInvalidRecord = (($patient['record_status'] ?? 'Valid') !== 'Valid');
                    $isCurrentSelection = ((string)$patient['id'] === (string)$selectedPatientId);
                    ?>
                    <option value="<?= (int)$patient['id'] ?>"
                            <?= $isCurrentSelection ? 'selected' : '' ?>
                            <?= ($isInvalidRecord && !$isCurrentSelection) ? 'disabled' : '' ?>>
                        #<?= (int)$patient['id'] ?> · <?= htmlspecialchars((string)$patient['full_name']) ?> · DOB: <?= htmlspecialchars((string)$patient['date_of_birth']) ?><?= !empty($patient['doctor_name']) ? ' · Dr. ' . htmlspecialchars((string)$patient['doctor_name']) : '' ?><?= $isInvalidRecord ? ' [Invalid]' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <div class="form-text">
                Each patient record can be linked to only one user account. Invalid records cannot be linked.
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-success" <?= !$isEligibleUser ? 'disabled' : '' ?>>
                Save Link
            </button>
            <a href="users.php" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>