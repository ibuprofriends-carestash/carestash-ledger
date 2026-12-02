<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header('Location: users.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header('Location: users.php');
    exit;
}

$page_title = 'Edit User';
$errors = [];

$linkStmt = $pdo->prepare("SELECT patient_id FROM patient_accounts WHERE user_id = ?");
$linkStmt->execute([$id]);
$linkedPatientId = $linkStmt->fetchColumn();
$linkedPatientId = $linkedPatientId === false ? '' : (string)$linkedPatientId;

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$allowedRoles = ['User', 'Admin', 'Doctor'];
$allowedStatuses = ['Active', 'Inactive'];

$form = [
    'full_name' => (string)($user['full_name'] ?? ''),
    'email'     => (string)($user['email'] ?? ''),
    'username'  => (string)($user['username'] ?? ''),
    'password'  => '',
    'role'      => in_array((string)($user['role'] ?? ''), $allowedRoles, true) ? (string)$user['role'] : 'User',
    'status'    => in_array((string)($user['status'] ?? ''), $allowedStatuses, true) ? (string)$user['status'] : 'Active',
];

$currentAdminId = (int)($_SESSION['USERID'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['full_name', 'email', 'username', 'password', 'role', 'status'] as $field) {
        $form[$field] = trim((string)($_POST[$field] ?? ''));
    }

    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = 'The request expired. Reload the page and try again.';
    }

    if ($form['full_name'] === '') {
        $errors[] = 'Full name is required.';
    } elseif (mb_strlen($form['full_name']) > 100) {
        $errors[] = 'Full name must be 100 characters or fewer.';
    }

    if ($form['email'] === '') {
        $errors[] = 'Email is required.';
    } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    } else {
        $emailCheck = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $emailCheck->execute([$form['email'], $id]);
        if ($emailCheck->fetch()) {
            $errors[] = 'This email is already registered.';
        }
    }

    if ($form['username'] === '') {
        $errors[] = 'Username is required.';
    } else {
        $userCheck = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $userCheck->execute([$form['username'], $id]);
        if ($userCheck->fetch()) {
            $errors[] = 'This username is already taken.';
        }
    }

    if ($form['password'] !== '' && strlen($form['password']) < 8) {
        $errors[] = 'New password must be at least 8 characters long.';
    }

    if (!in_array($form['role'], $allowedRoles, true)) {
        $errors[] = 'Please select a valid role.';
    }

    if (!in_array($form['status'], $allowedStatuses, true)) {
        $errors[] = 'Please select a valid account status.';
    }

    if ($id === $currentAdminId && $form['status'] !== 'Active') {
        $errors[] = 'You cannot deactivate your own currently signed-in account.';
    }

    if (empty($errors)) {
        $sql = "UPDATE users SET full_name = ?, email = ?, username = ?, role = ?, status = ?";
        $params = [
            $form['full_name'],
            $form['email'],
            $form['username'],
            $form['role'],
            $form['status'],
        ];

        if ($form['password'] !== '') {
            $sql .= ", password = ?";
            $params[] = password_hash($form['password'], PASSWORD_DEFAULT);
        }

        $sql .= " WHERE id = ?";
        $params[] = $id;

        $pdo->beginTransaction();
        try {
            $updateStmt = $pdo->prepare($sql);
            $updateStmt->execute($params);

            $unlinkedDueToRole = false;
            if ($form['role'] !== 'User' && $linkedPatientId !== '') {
                $unlinkStmt = $pdo->prepare("DELETE FROM patient_accounts WHERE user_id = ?");
                $unlinkStmt->execute([$id]);
                $unlinkedDueToRole = true;
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $message = $unlinkedDueToRole
            ? 'User updated and patient record link removed because role is no longer User.'
            : 'User updated successfully.';

        $_SESSION['flash'] = ['type' => 'success', 'message' => $message];
        header('Location: users.php');
        exit;
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h3 class="mb-0">Edit User</h3>
        <small class="text-muted">User ID #<?= (int)$id ?></small>
    </div>
    <div class="d-flex gap-2">
        <?php if ($form['role'] === 'User'): ?>
            <a href="link_patient.php?id=<?= (int)$id ?>" class="btn btn-sm btn-outline-success">
                <?= $linkedPatientId !== '' ? 'Manage Patient Link (#' . (int)$linkedPatientId . ')' : 'Link Patient Record' ?>
            </a>
        <?php endif; ?>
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

<div class="card p-4">
    <form method="POST" action="user_edit.php?id=<?= (int)$id ?>" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="full_name">Full Name <span class="text-danger">*</span></label>
                <input id="full_name"
                       type="text"
                       name="full_name"
                       class="form-control"
                       autocomplete="name"
                       maxlength="100"
                       value="<?= htmlspecialchars($form['full_name']) ?>"
                       required>
            </div>

            <div class="col-md-6">
                <label class="form-label" for="email">Email <span class="text-danger">*</span></label>
                <input id="email"
                       type="email"
                       name="email"
                       class="form-control"
                       autocomplete="email"
                       value="<?= htmlspecialchars($form['email']) ?>"
                       required>
            </div>

            <div class="col-md-4">
                <label class="form-label" for="username">Username <span class="text-danger">*</span></label>
                <input id="username"
                       type="text"
                       name="username"
                       class="form-control"
                       autocomplete="username"
                       value="<?= htmlspecialchars($form['username']) ?>"
                       required>
            </div>

            <div class="col-md-4">
                <label class="form-label" for="password">New Password</label>
                <input id="password"
                       type="password"
                       name="password"
                       class="form-control"
                       autocomplete="new-password"
                       minlength="8"
                       placeholder="Leave blank to keep current password">
                <div class="form-text">Minimum 8 characters when setting a new password.</div>
            </div>

            <div class="col-md-2">
                <label class="form-label" for="role">Role</label>
                <select id="role" name="role" class="form-select">
                    <?php foreach ($allowedRoles as $roleOption): ?>
                        <option value="<?= htmlspecialchars($roleOption) ?>" <?= $form['role'] === $roleOption ? 'selected' : '' ?>>
                            <?= htmlspecialchars($roleOption) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($linkedPatientId !== ''): ?>
                    <div class="form-text text-warning">Changing from User unlinks patient #<?= (int)$linkedPatientId ?>.</div>
                <?php endif; ?>
            </div>

            <div class="col-md-2">
                <label class="form-label" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <?php foreach ($allowedStatuses as $statusOption): ?>
                        <option value="<?= htmlspecialchars($statusOption) ?>" <?= $form['status'] === $statusOption ? 'selected' : '' ?>>
                            <?= htmlspecialchars($statusOption) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-success">Save Changes</button>
            <a href="users.php" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>