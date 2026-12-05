<?php
$doctorPage = basename($_SERVER['SCRIPT_NAME']);
$sidebarName = (string)($_SESSION['USERNAME'] ?? 'Doctor');
$sidebarLinks = [
    'index.php' => ['bi-grid', 'Dashboard & Calendar'],
    'patients.php' => ['bi-people', 'My Patients'],
    'log_record.php' => ['bi-clipboard-plus', 'Log Clinical Record'],
    'documents.php' => ['bi-folder2-open', 'Medical Documents'],
    'account.php' => ['bi-person-gear', 'Account Settings'],
];
?>
<aside class="doctor-sidebar">
    <a class="doctor-brand" href="index.php"><strong>CareStash</strong><small>Health Records</small></a>
    <div class="doctor-nav-label">DOCTOR PORTAL</div>
    <nav class="doctor-navigation" aria-label="Doctor navigation">
        <?php foreach ($sidebarLinks as $file => [$icon, $label]): ?>
            <?php $active = $doctorPage === $file || ($doctorPage === 'patient_view.php' && $file === 'patients.php'); ?>
            <a href="<?= htmlspecialchars($file) ?>" class="doctor-nav-link <?= $active ? 'active' : '' ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                <i class="bi <?= htmlspecialchars($icon) ?>" aria-hidden="true"></i><span><?= htmlspecialchars($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="doctor-sidebar-bottom">
        <div class="doctor-account"><span class="doctor-avatar"><i class="bi bi-person"></i></span><div><strong><?= htmlspecialchars($sidebarName) ?></strong><small>Doctor account</small></div></div>
        <a href="../logout.php" class="doctor-nav-link"><i class="bi bi-box-arrow-right"></i>Sign out</a>
    </div>
</aside>
