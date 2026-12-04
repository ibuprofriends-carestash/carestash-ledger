<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$page_title = 'User Accounts';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'])) {
    $postedToken = $_POST['csrf_token'] ?? '';
    $targetUserId = (int)($_POST['user_id'] ?? 0);

    if (is_string($postedToken) && hash_equals($_SESSION['csrf_token'], $postedToken) && $targetUserId > 0) {
        $uLookup = $pdo->prepare("SELECT id, username, status FROM users WHERE id = ? LIMIT 1");
        $uLookup->execute([$targetUserId]);
        $targetUser = $uLookup->fetch(PDO::FETCH_ASSOC);

        if ($targetUser) {
            $nextStatus = (($targetUser['status'] ?? 'Active') === 'Active') ? 'Inactive' : 'Active';
            $updStatus = $pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
            $updStatus->execute([$nextStatus, $targetUserId]);

            $_SESSION['flash'] = [
                'type'    => 'success',
                'message' => 'Account "' . $targetUser['username'] . '" set to ' . $nextStatus . '.',
            ];
        }
    }

    header('Location: users.php' . (!empty($_GET['search']) ? '?search=' . urlencode((string)$_GET['search']) : ''));
    exit();
}

$search = trim($_GET['search'] ?? '');
$hasPatientAccounts = (bool)$pdo->query("SHOW TABLES LIKE 'patient_accounts'")->fetch();

if ($hasPatientAccounts) {
    $sql = "
        SELECT
            u.id,
            u.full_name,
            u.username,
            u.email,
            u.role,
            u.status,
            u.created_at,
            pa.patient_id,
            p.full_name AS patient_name
        FROM users u
        LEFT JOIN patient_accounts pa ON pa.user_id = u.id
        LEFT JOIN patients p ON p.id = pa.patient_id
    ";
} else {
    $sql = "
        SELECT
            u.id,
            u.full_name,
            u.username,
            u.email,
            u.role,
            u.status,
            u.created_at,
            NULL AS patient_id,
            NULL AS patient_name
        FROM users u
    ";
}

$params = [];
if ($search !== '') {
    $sql .= " WHERE (u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= " ORDER BY u.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

include __DIR__ . '/includes/header.php';
?>


<style>

    .admin-users-fluid {
        max-width: 100%;
    }

    .admin-users-fluid .page-heading {
        margin-bottom: 1rem;
    }

    .admin-users-table th,
    .admin-users-table td {
        padding: 14px 12px;
        vertical-align: middle;
    }

    /* ACTION BUTTON CONTAINER */

    .admin-users-actions {
        min-width: 320px;
        white-space: normal;
    }

    .user-action-buttons {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        flex-wrap: wrap;
        gap: 7px;
    }

    .user-status-form {
        display: inline-flex;
        margin: 0;
    }

    /* GENERAL BUTTON DESIGN */

    .user-action-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;

        gap: 5px;

        min-height: 32px;
        padding: 7px 10px;

        border: 1px solid transparent;
        border-radius: 8px;

        font-family: inherit;
        font-size: 11px;
        font-weight: 600;

        text-decoration: none;
        white-space: nowrap;

        cursor: pointer;

        transition:
            background-color .2s ease,
            color .2s ease;
    }

    .user-action-btn i {
        font-size: 13px;
    }

    /* EDIT ACCOUNT */

    .edit-account {
        background: #eaf1fd;
        color: #376ac2;
        border-color: #dce8fc;
    }

    .edit-account:hover {
        background: #4279d6;
        color: #ffffff;
    }

    /* LINK PATIENT RECORD */

    .link-patient {
        background: #e4f4eb;
        color: #24765f;
        border-color: #d0e8dc;
    }

    .link-patient:hover {
        background: #24765f;
        color: #ffffff;
    }

    /* SET INACTIVE */

    .set-inactive {
        background: #fff0f1;
        color: #c43a4b;
        border-color: #f6dce0;
    }

    .set-inactive:hover {
        background: #d44353;
        color: #ffffff;
    }

    /* SET ACTIVE */

    .set-active {
        background: #e4f4eb;
        color: #24765f;
        border-color: #d0e8dc;
    }

    .set-active:hover {
        background: #24765f;
        color: #ffffff;
    }

    /* KEYBOARD ACCESSIBILITY */

    .user-action-btn:focus-visible {
        outline: 3px solid #71bba5;
        outline-offset: 2px;
    }

    /* DARK MODE */

    [data-theme="dark"] .edit-account {
        background: #263d60;
        color: #a7c7ff;
        border-color: #36547c;
    }

    [data-theme="dark"] .link-patient,
    [data-theme="dark"] .set-active {
        background: #24483e;
        color: #76d7be;
        border-color: #356456;
    }

    [data-theme="dark"] .set-inactive {
        background: #522e38;
        color: #ffabb7;
        border-color: #70404b;
    }

    [data-theme="dark"] .edit-account:hover {
        background: #4279d6;
        color: #ffffff;
    }

    [data-theme="dark"] .link-patient:hover,
    [data-theme="dark"] .set-active:hover {
        background: #24765f;
        color: #ffffff;
    }

    [data-theme="dark"] .set-inactive:hover {
        background: #d44353;
        color: #ffffff;
    }

    /* RESPONSIVE DESIGN */

    @media (max-width: 1200px) {

        .admin-users-actions {
            min-width: 180px;
        }

        .user-action-buttons {
            flex-direction: column;
            align-items: stretch;
        }

        .user-action-btn,
        .user-status-form,
        .user-status-form button {
            width: 100%;
        }

    }

    @media (prefers-reduced-motion: reduce) {

        .user-action-btn {
            transition: none;
        }

    }

</style>


<div class="container-fluid admin-users-fluid px-2 px-lg-3 pb-3">

    <div class="page-heading d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <p class="text-success fw-semibold text-uppercase small mb-1">
                Account administration
            </p>
            <h1 class="h3 mb-0">User Accounts</h1>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="user_create.php" class="btn btn-success btn-sm px-3">
                + Add User
            </a>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> py-2 px-3 small">
            <?= htmlspecialchars($flash['message']) ?>
        </div>
    <?php endif; ?>

    <div class="card p-3 mb-3">
        <form method="GET" action="users.php" class="row g-2 align-items-end">
            <div class="col-sm-8 col-md-5 col-lg-4">
                <label for="user-search" class="form-label small fw-semibold mb-1">
                    Find a user
                </label>
                <input id="user-search"
                       type="search"
                       name="search"
                       class="form-control form-control-sm"
                       placeholder="Search by name, username, or email"
                       value="<?= htmlspecialchars($search) ?>">
            </div>

            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm px-4">
                    Search
                </button>
            </div>

            <?php if ($search !== ''): ?>
                <div class="col-auto">
                    <a href="users.php" class="btn btn-outline-secondary btn-sm">
                        Clear filters
                    </a>
                </div>
            <?php endif; ?>
        </form>
    </div>

    <div class="card p-3">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
            <h2 class="h6 fw-bold mb-0">Registered accounts</h2>
            <span class="small text-muted">
                <?= count($users) ?> shown
            </span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover table-sm admin-users-table align-middle mb-0">
                <thead>
                    <tr class="small text-uppercase text-muted">
                        <th>#</th>
                        <th>Full Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Patient Record</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>

                <tbody class="small">
                    <?php if (count($users) === 0): ?>
                        <tr>
                            <td colspan="9" class="text-center py-5">
                                <p class="text-muted mb-0">
                                    No user accounts found.
                                </p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $u): ?>
                            <?php
                            $roleVal = (string)($u['role'] ?? 'User');
                            $statusVal = (string)($u['status'] ?? 'Active');
                            $isActive = (strcasecmp($statusVal, 'Active') === 0);

                            if (strcasecmp($roleVal, 'Doctor') === 0) {
                                $patientLinkLabel = 'Not applicable';
                            } elseif (!empty($u['patient_name'])) {
                                $patientLinkLabel = (string)$u['patient_name'];
                            } elseif (!empty($u['patient_id'])) {
                                $patientLinkLabel = 'Patient #' . (int)$u['patient_id'];
                            } else {
                                $patientLinkLabel = 'Not linked';
                            }
                            ?>
                            <tr>
                                <td><?= (int)$u['id'] ?></td>
                                <td class="fw-semibold text-nowrap">
                                    <?= htmlspecialchars((string)$u['full_name']) ?>
                                </td>
                                <td class="text-nowrap">
                                    <?= htmlspecialchars((string)$u['username']) ?>
                                </td>
                                <td class="text-nowrap">
                                    <?= htmlspecialchars((string)$u['email']) ?>
                                </td>
                                <td>
                                    <span class="badge bg-secondary">
                                        <?= htmlspecialchars($roleVal) ?>
                                    </span>
                                </td>
                                <td class="text-nowrap">
                                    <?= htmlspecialchars($patientLinkLabel) ?>
                                </td>
                                <td>
                                    <span class="badge <?= $isActive ? 'bg-success' : 'bg-secondary' ?>">
                                        <?= htmlspecialchars($statusVal) ?>
                                    </span>
                                </td>
                                <td class="text-nowrap">
                                    <?= htmlspecialchars((string)($u['created_at'] ?? '')) ?>
                                </td>
                                
<td class="text-end admin-users-actions">

    <div class="user-action-buttons">

        <!-- EDIT ACCOUNT -->

        <a href="user_edit.php?id=<?= (int)$u['id'] ?>"
           class="user-action-btn edit-account">

            <i class="bi bi-pencil-square"></i>

            Edit Account

        </a>

       
<!-- LINK PATIENT RECORD -->

<?php if (strcasecmp($roleVal, 'User') === 0): ?>

    <a href="link_patient.php?id=<?= (int)$u['id'] ?>"
       class="user-action-btn link-patient">

        <i class="bi bi-link-45deg"></i>

        <?= !empty($u['patient_id'])
            ? 'Manage Link'
            : 'Link Patient Record' ?>

    </a>

<?php endif; ?>


        <form method="POST"
              action="users.php<?= $search !== '' ? '?search=' . urlencode($search) : '' ?>"
              class="user-status-form">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <input type="hidden"
                   name="user_id"
                   value="<?= (int)$u['id'] ?>">

            <button type="submit"
                    name="toggle_status"
                    value="1"
                    class="user-action-btn <?= $isActive ? 'set-inactive' : 'set-active' ?>">

                <i class="bi <?= $isActive ? 'bi-person-x' : 'bi-person-check' ?>"></i>

                <?= $isActive ? 'Set Inactive' : 'Set Active' ?>

            </button>

        </form>

    </div>

</td>

                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>