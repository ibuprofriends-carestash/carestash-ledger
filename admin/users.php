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
        padding: 0.55rem 0.7rem;
        vertical-align: middle;
    }
    .admin-users-actions {
        white-space: nowrap;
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
                                    <div class="dropdown d-inline-block">
                                        <button class="btn btn-sm btn-outline-secondary py-0 px-2"
                                                type="button"
                                                data-bs-toggle="dropdown"
                                                aria-expanded="false"
                                                title="Actions">
                                            &#8942;
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end small">
                                            <li>
                                                <a class="dropdown-item" href="user_edit.php?id=<?= (int)$u['id'] ?>">
                                                    Edit Account
                                                </a>
                                            </li>
                                            <?php if (strcasecmp($roleVal, 'User') === 0): ?>
                                                <li>
                                                    <a class="dropdown-item" href="link_patient.php?user_id=<?= (int)$u['id'] ?>">
                                                        Link Patient Record
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <form method="POST" action="users.php<?= $search !== '' ? '?search=' . urlencode($search) : '' ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                    <button type="submit" name="toggle_status" value="1" class="dropdown-item <?= $isActive ? 'text-danger' : 'text-success' ?>">
                                                        <?= $isActive ? 'Set Inactive' : 'Set Active' ?>
                                                    </button>
                                                </form>
                                            </li>
                                        </ul>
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