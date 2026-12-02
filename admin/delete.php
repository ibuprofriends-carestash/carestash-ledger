
<?php
require_once __DIR__ . '/auth_check.php';

// US-11: Preserve patient records and their history.
// Permanent deletion through this endpoint is disabled.

$_SESSION['flash'] = [
    'type' => 'warning',
    'message' => 'Permanent deletion is disabled. Please use Mark Invalid instead.'
];

header('Location: dashboard.php');
exit;
