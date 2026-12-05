<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/document_access.php';
redirectClinicalDocument($pdo, 'certificate', (int)($_GET['id'] ?? 0));
