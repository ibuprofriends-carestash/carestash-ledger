<?php
session_start();
require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['USERID'])) {
    header('Location: index.php');
    exit();
}
$error = '';
$success = '';
$stmt = $pdo->prepare("SELECT full_name, email, username, role FROM users WHERE id = :id");
$stmt->execute([':id' => $_SESSION['USERID']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $passStmt = $pdo->prepare("SELECT password FROM users WHERE id = :id");
    $passStmt->execute([':id' => $_SESSION['USERID']]);
    $userData = $passStmt->fetch(PDO::FETCH_ASSOC);
    if (!$userData || empty($userData['password']) || !password_verify($current, $userData['password'])) {
        $error = 'Incorrect current password.';
    } elseif (strlen($new) < 8) {
        $error = 'New password must be at least 8 characters long.';
    } elseif ($new !== $confirm) {
        $error = 'New passwords do not match.';
    } else {
        $hashed = password_hash($new, PASSWORD_DEFAULT);
        $update = $pdo->prepare("UPDATE users SET password = :password WHERE id = :id");
        $update->execute([':password' => $hashed, ':id' => $_SESSION['USERID']]);
        $success = 'Password successfully updated!';
    }
}
$role = strtolower(trim($user['role'] ?? ($_SESSION['ROLE'] ?? 'patient')));
if ($role === 'doctor') {
    $dashboardLink = 'doctors/index.php';
    $portalName = 'Doctor';
    $links = [
        ['doctors/index.php', 'bi-grid', 'Dashboard & Calendar'],
        ['doctors/patients.php', 'bi-people', 'My Patients'],
        ['doctors/log_record.php', 'bi-clipboard-plus', 'Log Clinical Record'],
        ['doctors/documents.php', 'bi-folder2-open', 'Medical Documents'],
    ];
} elseif ($role === 'admin') {
    $dashboardLink = 'admin/dashboard.php';
    $portalName = 'Administrator';
    $links = [[$dashboardLink, 'bi-grid', 'Dashboard']];
} else {
    $dashboardLink = 'patients/index.php';
    $portalName = 'Patient';
    $links = [
        ['patients/index.php?tab=overview', 'bi-grid', 'Overview'],
        ['patients/index.php?tab=records', 'bi-file-earmark-medical', 'Medical Records'],
        ['patients/index.php?tab=documents', 'bi-folder2-open', 'Medical Documents'],
        ['patients/index.php?tab=prescriptions', 'bi-capsule', 'Prescriptions'],
        ['patients/index.php?tab=appointments', 'bi-calendar3', 'Appointments'],
    ];
}
$links[] = ['profile.php', 'bi-person-gear', 'Account Settings'];
$esc = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$name = $user['full_name'] ?? $user['username'] ?? $portalName;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Account Settings - CareStash Health</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/medical.css" rel="stylesheet">
    <link href="assets/css/doctor-portal.css" rel="stylesheet">
    <link href="assets/css/portal-unified.css" rel="stylesheet">
    <script src="assets/js/medical-theme.js" defer></script>
    <style>
        .profile-heading {margin-bottom:26px;}
        .profile-heading h1 {font-size:32px; margin:6px 0;}
        .profile-eyebrow {font-size:12px;font-weight:700;letter-spacing:.06em;color:var(--cs-accent,#24765f);}
        .profile-grid {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:24px;align-items:start;}
        .profile-card {padding:26px;min-width:0;}
        .profile-card h2 {font-size:19px;font-weight:700;margin:0;}
        .profile-avatar {width:56px;height:56px;border-radius:50%;display:grid;place-items:center;flex-shrink:0;background:var(--cs-soft,#e2f1eb);color:var(--cs-accent,#24765f);font-size:26px;}
        .profile-details {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;margin:0;}
        .profile-details dt {font-size:12px;font-weight:500;color:var(--cs-muted,#647580);margin-bottom:6px;}
        .profile-details dd {font-weight:600;margin:0;overflow-wrap:anywhere;}
        .profile-card hr {border-color:var(--cs-line,#dce5e8);opacity:1;margin:22px 0;}
        .profile-password {position:relative;}
        .profile-password input {padding-right:48px;}
        .profile-password button {position:absolute;right:4px;top:3px;bottom:3px;background:transparent;border:0;color:var(--cs-muted,#647580);padding:0 12px;}
        .profile-footer {text-align:center;margin-top:30px;color:var(--cs-muted,#647580);font-size:12px;}
        @media(max-width:1100px){.profile-grid{grid-template-columns:1fr;}}
        @media(max-width:480px){.profile-details{grid-template-columns:1fr;}.profile-card{padding:18px;}}
    </style>
</head>
<body class="doctor-portal profile-portal">
<aside class="doctor-sidebar">
    <a class="doctor-brand" href="<?= $esc($dashboardLink) ?>"><strong>CareStash</strong><small>Health Records</small></a>
    <div class="doctor-nav-label"><?= $esc(strtoupper($portalName)) ?> PORTAL</div>
    <nav class="doctor-navigation" aria-label="Portal navigation">
        <?php foreach ($links as [$href, $icon, $label]): ?>
            <a href="<?= $esc($href) ?>" class="doctor-nav-link <?= $href === 'profile.php' ? 'active' : '' ?>" <?= $href === 'profile.php' ? 'aria-current="page"' : '' ?>><i class="bi <?= $esc($icon) ?>" aria-hidden="true"></i><span><?= $esc($label) ?></span></a>
        <?php endforeach; ?>
    </nav>
    <div class="doctor-sidebar-bottom">
        <div class="doctor-account"><span class="doctor-avatar"><i class="bi bi-person" aria-hidden="true"></i></span><div><strong><?= $esc($name) ?></strong><small><?= $esc($portalName) ?> account</small></div></div>
        <a href="logout.php" class="doctor-nav-link"><i class="bi bi-box-arrow-right" aria-hidden="true"></i>Sign out</a>
    </div>
</aside>
<main class="doctor-workspace">
    <header class="doctor-topbar"><span>Workspace / <strong>Account Settings</strong></span><span><i class="bi bi-shield-check" aria-hidden="true"></i> <?= $esc($portalName) ?> workspace</span></header>
    <div class="doctor-content">
        <div class="profile-heading d-flex align-items-start justify-content-between flex-wrap gap-3">
            <div><div class="profile-eyebrow">PERSONAL WORKSPACE</div><h1>Account settings</h1><p class="text-muted mb-0">Manage your account information and security.</p></div>
            <a class="btn btn-outline-secondary btn-sm" href="<?= $esc($dashboardLink) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to dashboard</a>
        </div>
        <div class="profile-grid">
            <section class="card profile-card">
                <div class="d-flex align-items-center gap-3"><div class="profile-avatar"><i class="bi bi-person" aria-hidden="true"></i></div><div class="overflow-hidden"><h2 class="text-break"><?= $esc($name) ?></h2><p class="text-muted small mb-0"><?= $esc($portalName) ?> account</p></div></div>
                <hr>
                <h2 class="mb-4">Account profile</h2>
                <dl class="profile-details">
                    <div><dt>Full name</dt><dd><?= $esc($user['full_name'] ?? '') ?></dd></div>
                    <div><dt>Username</dt><dd><?= $esc($user['username'] ?? '') ?></dd></div>
                    <div><dt>Email address</dt><dd><?= $esc($user['email'] ?? '') ?></dd></div>
                    <div><dt>Account role</dt><dd><?= $esc($portalName) ?></dd></div>
                </dl>
            </section>
            <section class="card profile-card">
                <h2><i class="bi bi-shield-lock text-success me-2" aria-hidden="true"></i>Password &amp; security</h2>
                <p class="text-muted small mt-2 mb-0">Update your password to keep your account secure.</p>
                <hr>
                <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= $esc($error) ?></div><?php endif; ?>
                <?php if ($success !== ''): ?><div class="alert alert-success" role="status"><?= $esc($success) ?></div><?php endif; ?>
                <form method="POST" action="profile.php">
                    <?php foreach (['current_password' => 'Current password', 'new_password' => 'New password', 'confirm_password' => 'Confirm new password'] as $field => $label): ?>
                        <div class="mb-3"><label class="form-label fw-semibold" for="<?= $field ?>"><?= $esc($label) ?></label><div class="profile-password"><input id="<?= $field ?>" name="<?= $field ?>" type="password" class="form-control" autocomplete="<?= $field === 'current_password' ? 'current-password' : 'new-password' ?>" <?= $field !== 'current_password' ? 'minlength="8"' : '' ?> required><button type="button" data-password="<?= $field ?>" aria-label="Show <?= $esc(strtolower($label)) ?>" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button></div></div>
                    <?php endforeach; ?>
                    <p class="text-muted small">Use at least 8 characters for your new password.</p>
                    <div class="d-flex justify-content-end"><button type="submit" class="btn btn-success">Update password</button></div>
                </form>
            </section>
        </div>
        <footer class="profile-footer">CareStash Health · Account Settings</footer>
    </div>
</main>
<script>
document.querySelectorAll('[data-password]').forEach(button => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.password);
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(show));
        button.setAttribute('aria-label', (show ? 'Hide ' : 'Show ') + button.dataset.password.replaceAll('_', ' '));
        button.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
});
</script>
</body>
</html>
