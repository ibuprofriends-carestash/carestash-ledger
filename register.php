
<?php
session_start();
require_once __DIR__ . '/config/database.php';

$errors = [];

$form = [
    'full_name' => '',
    'email' => '',
    'username' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $form['full_name'] = trim($_POST['full_name'] ?? '');
    $form['email'] = trim($_POST['email'] ?? '');
    $form['username'] = trim($_POST['username'] ?? '');

    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    // Validate registration information.

    if ($form['full_name'] === '') {
        $errors[] = 'Full name is required.';
    }

    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (!preg_match(
        '/^[A-Za-z0-9_.]{3,30}$/',
        $form['username']
    )) {
        $errors[] = 'Username must be 3-30 characters using letters, numbers, underscores or dots.';
    }

    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    // Check existing accounts.

    if (empty($errors)) {

        $check = $pdo->prepare("
            SELECT email, username
            FROM users
            WHERE email = :email
               OR username = :username
        ");

        $check->execute([
            ':email' => $form['email'],
            ':username' => $form['username']
        ]);

        $rows = $check->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {

            if (strcasecmp(
                $row['email'],
                $form['email']
            ) === 0) {
                $errors[] = 'That email is already registered.';
            }

            if (strcasecmp(
                $row['username'],
                $form['username']
            ) === 0) {
                $errors[] = 'That username is already taken.';
            }
        }
    }

    // Create account.

    if (empty($errors)) {

        $hashed = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        $role = 'User';

        try {

            $insert = $pdo->prepare("
                INSERT INTO users (
                    full_name,
                    email,
                    username,
                    password,
                    role
                )
                VALUES (
                    :full_name,
                    :email,
                    :username,
                    :password,
                    :role
                )
            ");

            $insert->execute([
                ':full_name' => $form['full_name'],
                ':email' => $form['email'],
                ':username' => $form['username'],
                ':password' => $hashed,
                ':role' => $role
            ]);

            echo "<script>
                alert('Account created! You can now sign in.');
                window.location='index.php';
            </script>";

            exit;

        } catch (PDOException $e) {

            $errors[] = 'Unable to create your account. Please check your information and try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Create Account | CareStash Health</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="assets/css/medical.css"
          rel="stylesheet">

    <link href="assets/css/auth.css"
          rel="stylesheet">

    <script src="assets/js/medical-theme.js"
            defer></script>

</head>

<body class="auth-page">

    <main class="auth-container register-container">

        <!-- LEFT WELCOME PANEL -->

        <section class="auth-welcome">

            <div class="auth-circle one"></div>
            <div class="auth-circle two"></div>
            <div class="auth-circle three"></div>

            <div class="welcome-copy">

                <div class="brand-label">
                    CARESTASH HEALTH
                </div>

                <h1>JOIN US<span>!</span></h1>

                <p>
                    Your journey to connected healthcare
                    starts here.
                </p>

            </div>

            <?php include __DIR__ . '/includes/auth_doctor.php'; ?>

            <div class="welcome-footer">
                Your health, securely connected.
            </div>

        </section>

        <!-- RIGHT REGISTRATION PANEL -->

        <section class="auth-panel">

            <div class="auth-content">

                <div class="auth-brand">

                    <div>
                        <strong>CareStash</strong>
                        <span>Health</span>
                    </div>

                </div>

                <div class="auth-heading">

                    <h2>Create your account</h2>

                    <p>
                        Enter your details to get started.
                    </p>

                </div>

                <!-- VALIDATION ERRORS -->

                <?php if (!empty($errors)): ?>

                    <div class="auth-error" role="alert">

                        <ul>

                            <?php foreach ($errors as $error): ?>

                                <li>
                                    <?= htmlspecialchars($error) ?>
                                </li>

                            <?php endforeach; ?>

                        </ul>

                    </div>

                <?php endif; ?>

                <!-- SIGN UP FORM -->

                <form method="POST"
                      action="register.php">

                    <!-- FULL NAME -->

                    <div class="auth-field">

                        <label for="full_name">
                            Full name
                        </label>

                        <input
                            id="full_name"
                            type="text"
                            name="full_name"
                            placeholder="Enter your full name"
                            autocomplete="name"
                            maxlength="100"
                            value="<?= htmlspecialchars($form['full_name']) ?>"
                            required
                        >

                    </div>

                    <!-- EMAIL -->

                    <div class="auth-field">

                        <label for="email">
                            Email address
                        </label>

                        <input
                            id="email"
                            type="email"
                            name="email"
                            placeholder="Enter your email"
                            autocomplete="email"
                            maxlength="100"
                            value="<?= htmlspecialchars($form['email']) ?>"
                            required
                        >

                    </div>

                    <!-- USERNAME -->

                    <div class="auth-field">

                        <label for="username">
                            Username
                        </label>

                        <input
                            id="username"
                            type="text"
                            name="username"
                            placeholder="Choose a username"
                            autocomplete="username"
                            minlength="3"
                            maxlength="30"
                            pattern="[A-Za-z0-9_.]{3,30}"
                            value="<?= htmlspecialchars($form['username']) ?>"
                            required
                        >

                    </div>

                    <!-- PASSWORD -->

                    <div class="auth-field">

                        <label for="password">
                            Password
                        </label>

                        <div class="auth-password">

                            <input
                                id="password"
                                type="password"
                                name="password"
                                placeholder="Create a password"
                                autocomplete="new-password"
                                minlength="8"
                                required
                            >

                            <button
                                type="button"
                                class="password-toggle"
                                data-target="password"
                                aria-label="Show password"
                                aria-pressed="false"
                            >
                                Show
                            </button>

                        </div>

                        <small class="field-hint">
                            Use at least 8 characters.
                        </small>

                    </div>

                    <!-- CONFIRM PASSWORD -->

                    <div class="auth-field">

                        <label for="confirm_password">
                            Confirm password
                        </label>

                        <div class="auth-password">

                            <input
                                id="confirm_password"
                                type="password"
                                name="confirm_password"
                                placeholder="Re-enter your password"
                                autocomplete="new-password"
                                minlength="8"
                                required
                            >

                            <button
                                type="button"
                                class="password-toggle"
                                data-target="confirm_password"
                                aria-label="Show confirmation password"
                                aria-pressed="false"
                            >
                                Show
                            </button>

                        </div>

                    </div>

                    <!-- SUBMIT BUTTON -->

                    <button type="submit"
                            class="auth-submit">

                        Create account

                    </button>

                </form>

                <div class="auth-links">

                    Already have an account?

                    <a href="index.php">
                        Sign in
                    </a>

                </div>

            </div>

        </section>

    </main>

    <script>

        document.querySelectorAll('.password-toggle')
            .forEach(function (button) {

                button.addEventListener('click', function () {

                    const input = document.getElementById(
                        button.dataset.target
                    );

                    const hidden = input.type === 'password';

                    input.type = hidden
                        ? 'text'
                        : 'password';

                    button.textContent = hidden
                        ? 'Hide'
                        : 'Show';

                    button.setAttribute(
                        'aria-pressed',
                        String(hidden)
                    );

                    button.setAttribute(
                        'aria-label',
                        hidden ? 'Hide password' : 'Show password'
                    );

                });

            });

    </script>

</body>

</html>
