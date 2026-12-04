<?php
declare(strict_types=1);

/**
 * Checks whether a table exists in the current database.
 */
function carestashTableExists(PDO $pdo, string $tableName): bool
{
    $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
    $stmt->execute([$tableName]);
    return (bool)$stmt->fetch();
}

/**
 * Checks whether a column exists on a given table.
 */
function carestashColumnExists(PDO $pdo, string $tableName, string $columnName): bool
{
    if (!carestashTableExists($pdo, $tableName)) {
        return false;
    }
    $safeCol = preg_replace('/[^a-zA-Z0-9_]/', '', $columnName);
    if ($safeCol === '') {
        return false;
    }
    $stmt = $pdo->prepare("SHOW COLUMNS FROM `{$tableName}` LIKE ?");
    $stmt->execute([$safeCol]);
    return (bool)$stmt->fetch();
}

/**
 * Normalizes phone/contact strings to digits for reliable matching.
 */
function carestashNormalizeDigits(string $value): string
{
    return preg_replace('/\D+/', '', $value) ?? '';
}

/**
 * Automatically links a newly logged patient record to a matching patient/user account
 * in `patient_accounts` when a doctor logs the patient first.
 */
function linkPatientToMatchingUserAccount(PDO $pdo, int $patientId, array $patientData): void
{
    if ($patientId <= 0 || !carestashTableExists($pdo, 'patient_accounts') || !carestashTableExists($pdo, 'users')) {
        return;
    }

    $existing = $pdo->prepare("SELECT id FROM patient_accounts WHERE patient_id = ? LIMIT 1");
    $existing->execute([$patientId]);
    if ($existing->fetch()) {
        return;
    }

    $matchedUserId = null;

    // 1. Match by email if available
    $email = trim((string)($patientData['email'] ?? ''));
    if ($email !== '' && carestashColumnExists($pdo, 'users', 'email')) {
        $uStmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(TRIM(email)) = LOWER(?) ORDER BY id ASC LIMIT 1");
        $uStmt->execute([$email]);
        $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);
        if ($uRow) {
            $matchedUserId = (int)$uRow['id'];
        }
    }

    // 2. Match by normalized contact/phone number if available
    $contactDigits = carestashNormalizeDigits((string)($patientData['contact_number'] ?? ''));
    if ($matchedUserId === null && strlen($contactDigits) >= 7) {
        foreach (['contact_number', 'phone', 'mobile'] as $phoneCol) {
            if (carestashColumnExists($pdo, 'users', $phoneCol)) {
                $pStmt = $pdo->query("SELECT id, `{$phoneCol}` AS phone_val FROM users WHERE `{$phoneCol}` IS NOT NULL AND TRIM(`{$phoneCol}`) <> ''");
                foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    if (carestashNormalizeDigits((string)($row['phone_val'] ?? '')) === $contactDigits) {
                        $matchedUserId = (int)$row['id'];
                        break 2;
                    }
                }
            }
        }
    }

    // 3. Match by exact full_name or username among patient/user accounts
    $fullName = trim((string)($patientData['full_name'] ?? ''));
    if ($matchedUserId === null && $fullName !== '') {
        $hasFullName = carestashColumnExists($pdo, 'users', 'full_name');
        $hasUsername = carestashColumnExists($pdo, 'users', 'username');
        $hasRole = carestashColumnExists($pdo, 'users', 'role');

        $nameClauses = [];
        $params = [];
        if ($hasFullName) {
            $nameClauses[] = "LOWER(TRIM(full_name)) = LOWER(?)";
            $params[] = $fullName;
        }
        if ($hasUsername) {
            $nameClauses[] = "LOWER(TRIM(username)) = LOWER(?)";
            $params[] = $fullName;
        }

        if (!empty($nameClauses)) {
            $sql = "SELECT id FROM users WHERE (" . implode(" OR ", $nameClauses) . ")";
            if ($hasRole) {
                $sql .= " AND LOWER(TRIM(role)) IN ('user', 'patient')";
            }
            $sql .= " ORDER BY id ASC LIMIT 1";

            $nStmt = $pdo->prepare($sql);
            $nStmt->execute($params);
            $nRow = $nStmt->fetch(PDO::FETCH_ASSOC);
            if ($nRow) {
                $matchedUserId = (int)$nRow['id'];
            }
        }
    }

    if ($matchedUserId !== null) {
        $dupCheck = $pdo->prepare("SELECT id FROM patient_accounts WHERE patient_id = ? AND user_id = ? LIMIT 1");
        $dupCheck->execute([$patientId, $matchedUserId]);
        if (!$dupCheck->fetch()) {
            $ins = $pdo->prepare("INSERT INTO patient_accounts (patient_id, user_id) VALUES (?, ?)");
            $ins->execute([$patientId, $matchedUserId]);
        }
    }
}

/**
 * Resolves the `patients` row for a logged-in patient user account,
 * using `patient_accounts` first and falling back to matching `email`, `contact_number`, or `full_name` / `username`.
 */
function resolvePatientRecordForUser(PDO $pdo, int $userId, string $sessionUsername = ''): ?array
{
    if ($userId <= 0 || !carestashTableExists($pdo, 'patients')) {
        return null;
    }

    $hasPatientAccounts = carestashTableExists($pdo, 'patient_accounts');

    if ($hasPatientAccounts) {
        $stmt = $pdo->prepare("
            SELECT p.*
            FROM patients p
            INNER JOIN patient_accounts pa ON pa.patient_id = p.id
            WHERE pa.user_id = ?
            ORDER BY p.id DESC
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $linked = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($linked) {
            return $linked;
        }
    }

    $user = [];
    if (carestashTableExists($pdo, 'users')) {
        $uStmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $uStmt->execute([$userId]);
        $user = $uStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    $found = null;

    // Fallback 1: match by email if both tables have email
    $userEmail = trim((string)($user['email'] ?? ''));
    if ($userEmail !== '' && carestashColumnExists($pdo, 'patients', 'email')) {
        $eStmt = $pdo->prepare("SELECT * FROM patients WHERE LOWER(TRIM(email)) = LOWER(?) ORDER BY id DESC LIMIT 1");
        $eStmt->execute([$userEmail]);
        $found = $eStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Fallback 2: match by contact number if available
    if (!$found && carestashColumnExists($pdo, 'patients', 'contact_number')) {
        $userPhoneDigits = '';
        foreach (['contact_number', 'phone', 'mobile'] as $col) {
            if (!empty($user[$col])) {
                $digits = carestashNormalizeDigits((string)$user[$col]);
                if (strlen($digits) >= 7) {
                    $userPhoneDigits = $digits;
                    break;
                }
            }
        }
        if ($userPhoneDigits !== '') {
            $pRows = $pdo->query("SELECT * FROM patients WHERE contact_number IS NOT NULL AND TRIM(contact_number) <> '' ORDER BY id DESC");
            foreach ($pRows->fetchAll(PDO::FETCH_ASSOC) as $pRow) {
                if (carestashNormalizeDigits((string)($pRow['contact_number'] ?? '')) === $userPhoneDigits) {
                    $found = $pRow;
                    break;
                }
            }
        }
    }

    // Fallback 3: match by full_name / username / session username
    if (!$found) {
        $candidates = array_values(array_filter(array_unique([
            trim((string)($user['full_name'] ?? '')),
            trim((string)($user['username'] ?? '')),
            trim($sessionUsername),
        ])));

        foreach ($candidates as $candidate) {
            $pStmt = $pdo->prepare("SELECT * FROM patients WHERE LOWER(TRIM(full_name)) = LOWER(?) ORDER BY id DESC LIMIT 1");
            $pStmt->execute([$candidate]);
            $match = $pStmt->fetch(PDO::FETCH_ASSOC);
            if ($match) {
                $found = $match;
                break;
            }
        }
    }

    if ($found && $hasPatientAccounts) {
        $pid = (int)$found['id'];
        $check = $pdo->prepare("SELECT id FROM patient_accounts WHERE patient_id = ? AND user_id = ? LIMIT 1");
        $check->execute([$pid, $userId]);
        if (!$check->fetch()) {
            $ins = $pdo->prepare("INSERT INTO patient_accounts (patient_id, user_id) VALUES (?, ?)");
            $ins->execute([$pid, $userId]);
        }
    }

    return $found;
}