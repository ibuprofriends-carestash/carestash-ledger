<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
$role = strtolower(trim((string)($_SESSION['ROLE'] ?? '')));
if (!isset($_SESSION['USERID']) || !in_array($role, ['doctor', 'admin'], true)) {
    header('Location: ../index.php');
    exit();
}
header('Location: ../profile.php');
exit();
