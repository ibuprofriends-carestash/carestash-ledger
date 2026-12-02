<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$allowedRoles = ['User', 'Admin', 'Doctor'];
$allowedStatuses = ['Active', 'Inactive'];

$preselectedRole = trim((string)($_GET['role'] ?? 'User'));
if (!in_array($preselectedRole, $allowedRoles, true)) {
    $preselectedRole = 'User';
}

$page_title = $preselectedRole === 'Doctor' ? 'Add Doctor' : 'Create User';
$errors = [];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$form = [
    'full_name' => '',
    'email'     => '',
    'username'  => '',
    'password'  => '',
    'role'      => $preselectedRole,
    'status'    => 'Active',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['full_name', 'email', 'username', 'password', 'role', 'status'] as $key) {
        $form[$key] = trim((string)($_POST[$key] ?? ''));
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
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$form['email']]);
        if ($stmt->fetch()) {
            $errors[] = 'This email is already registered.';
        }
    }

    if ($form['username'] === '') {
        $errors[] = 'Username is required.';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$form['username']]);
        if ($stmt->fetch()) {
            $errors[] = 'This username is already taken.';
        }
    }

    if ($form['password'] === '') {
        $errors[] = 'Password is required.';
    } elseif (strlen($form['password']) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }

    if (!in_array($form['role'], $allowedRoles, true)) {
        $errors[] = 'Please select a valid role.';
    }

    if (!in_array($form['status'], $allowedStatuses, true)) {
        $errors[] = 'Please select a valid status.';
    }

    if (empty($errors)) {
        $hashedPassword = password_hash($form['password'], PASSWORD_DEFAULT);

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO users (full_name, email, username, password, role, status) VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                $form['full_name'],
                $form['email'],
                $form['username'],
                $hashedPassword,
                $form['role'],
                $form['status'],
            ]);

            $newUserId = (int)$pdo->lastInsertId();

            // Sync with the doctors table if role is Doctor and the table exists
            if ($form['role'] === 'Doctor') {
                $hasDoctorsTable = (bool)$pdo->query("SHOW TABLES LIKE 'doctors'")->fetch();
                if ($hasDoctorsTable) {
                    $docCols = $pdo->query("SHOW COLUMNS FROM doctors")->fetchAll(PDO::FETCH_COLUMN);
                    $cols = [];
                    $placeholders = [];
                    $params = [];

                    if (in_array('user_id', $docCols, true)) {
                        $cols[] = 'user_id';
                        $placeholders[] = '?';
                        $params[] = $newUserId;
                    }
                    if (in_array('full_name', $docCols, true)) {
                        $cols[] = 'full_name';
                        $placeholders[] = '?';
                        $params[] = $form['full_name'];
                    } elseif (in_array('name', $docCols, true)) {
                        $cols[] = 'name';
                        $placeholders[] = '?';
                        $params[] = $form['full_name'];
                    }
                    if (in_array('email', $docCols, true)) {
                        $cols[] = 'email';
                        $placeholders[] = '?';
                        $params[] = $form['email'];
                    }

                    if (!empty($cols)) {
                        $docSql = "INSERT INTO doctors (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
                        $pdo->prepare($docSql)->execute($params);
                    }
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $msg = $form['role'] === 'Doctor'
            ? 'Doctor account created successfully.'
            : 'User created successfully.';

        $_SESSION['flash'] = ['type' => 'success', 'message' => $msg];
        header('Location: users.php');
        exit;
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h3 class="mb-0"><?= $form['role'] === 'Doctor' ? 'Add New Doctor' : 'Add New User' ?></h3>
    <a href="users.php" class="btn btn-sm btn-outline-secondary">&larr; Back to Users</a>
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
    <form method="POST" action="user_create.php<?= $preselectedRole !== 'User' ? '?role=' . urlencode($preselectedRole) : '' ?>" novalidate>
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
                       placeholder="<?= $form['role'] === 'Doctor' ? 'e.g., Dr. Mia Kyla' : '' ?>"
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
                <label class="form-label" for="password">Password <span class="text-danger">*</span></label>
                <input id="password"
                       type="password"
                       name="password"
                       class="form-control"
                       autocomplete="new-password"
                       minlength="8"
                       required>
                <div class="form-text">Minimum 8 characters.</div>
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
            <button type="submit" class="btn btn-success">
                <?= $form['role'] === 'Doctor' ? 'Save Doctor' : 'Save User' ?>
            </button>
            <a href="users.php" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>