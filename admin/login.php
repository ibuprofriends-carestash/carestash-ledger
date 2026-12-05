
<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Redirect if administrator is already signed in.

if (isset($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$username = '';

// Process administrator login.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {

        $error = 'Please enter both username and password.';

    } else {

        $stmt = $pdo->prepare("
            SELECT id, username, password
            FROM admins
            WHERE username = ?
        ");

        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if (
            $admin &&
            password_verify(
                $password,
                $admin['password']
            )
        ) {

            // Start the staff login with a clean session.
            $_SESSION = [];
            session_regenerate_id(true);

            $_SESSION['admin_id'] = $admin['id'];

            $_SESSION['admin_username'] =
                $admin['username'];

            header('Location: dashboard.php');
            exit;

        } else {

            $error = 'Invalid username or password.';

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

    <title>Administrator Login | CareStash Health</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="../assets/css/medical.css"
          rel="stylesheet">

    <link href="../assets/css/auth.css"
          rel="stylesheet">

    <script src="../assets/js/medical-theme.js"
            defer></script>

</head>

<body class="auth-page">

    <main class="auth-container">

        <!-- LEFT WELCOME PANEL -->

        <section class="auth-welcome">

            <div class="auth-circle one"></div>
            <div class="auth-circle two"></div>
            <div class="auth-circle three"></div>

            <div class="welcome-copy">

                <div class="brand-label">
                    CARESTASH HEALTH
                </div>

                <h1>WELCOME<span>!</span></h1>

                <p>
                    Manage patient records and clinic
                    activities in one secure workspace.
                </p>

            </div>

            <?php include __DIR__ . '/../includes/auth_doctor.php'; ?>

            <div class="welcome-footer">
                Secure records. Connected healthcare.
            </div>

        </section>

        <!-- RIGHT ADMIN LOGIN PANEL -->

        <section class="auth-panel">

            <div class="auth-content">

                <!-- BRAND LOGO -->

                <div class="auth-brand">

                    <div>
                        <strong>CareStash</strong>
                        <span>Health</span>
                    </div>

                </div>

                <!-- ADMIN LABEL -->

                <div class="admin-label">

                    ADMINISTRATOR PORTAL

                </div>

                <!-- HEADING -->

                <div class="auth-heading">

                    <h2>Administrator sign in</h2>

                    <p>
                        Authorized personnel only.
                    </p>

                </div>

                <!-- ERROR MESSAGE -->

                <?php if ($error): ?>

                    <div class="auth-error" role="alert">

                        <?= htmlspecialchars($error) ?>

                    </div>

                <?php endif; ?>

                <!-- LOGIN FORM -->

                <form method="POST"
                      action="login.php">

                    <!-- USERNAME -->

                    <div class="auth-field">

                        <label for="username">
                            Username
                        </label>

                        <input
                            id="username"
                            type="text"
                            name="username"
                            placeholder="Enter your username"
                            autocomplete="username"
                            value="<?= htmlspecialchars($username) ?>"
                            required
                            autofocus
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
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >

                            <button
                                type="button"
                                class="password-toggle"
                                id="passwordToggle"
                                aria-label="Show password"
                                aria-pressed="false"
                            >
                                Show
                            </button>

                        </div>

                    </div>

                    <!-- SUBMIT BUTTON -->

                    <button type="submit"
                            class="auth-submit">

                        Sign in

                    </button>

                </form>

                <!-- BACK TO USER LOGIN -->

                <div class="auth-links">

                    <a href="../index.php">

                        &larr; Back to user sign in

                    </a>

                </div>

            </div>

        </section>

    </main>

    <!-- SHOW / HIDE PASSWORD -->

    <script>

        const password =
            document.getElementById('password');

        const toggle =
            document.getElementById('passwordToggle');

        toggle.addEventListener('click', function () {

            const hidden =
                password.type === 'password';

            password.type =
                hidden ? 'text' : 'password';

            toggle.textContent =
                hidden ? 'Hide' : 'Show';

            toggle.setAttribute(
                'aria-pressed',
                String(hidden)
            );

            toggle.setAttribute(
                'aria-label',
                hidden ? 'Hide password' : 'Show password'
            );

        });

    </script>

</body>

</html>
