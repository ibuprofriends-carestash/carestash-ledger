<?php
declare(strict_types=1);

/**
 * CareStash Ledger
 * Patient Account Linking
 *
 * Patient records must be explicitly linked
 * to authorized patient accounts.
 */

// ========================================
// CHECK IF A DATABASE TABLE EXISTS
// ========================================

function carestashTableExists(
    PDO $pdo,
    string $tableName
): bool {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
    ");

    $stmt->execute([$tableName]);

    return (int)$stmt->fetchColumn() > 0;
}


// ========================================
// CHECK IF A DATABASE COLUMN EXISTS
// ========================================

function carestashColumnExists(
    PDO $pdo,
    string $tableName,
    string $columnName
): bool {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
    ");

    $stmt->execute([
        $tableName,
        $columnName
    ]);

    return (int)$stmt->fetchColumn() > 0;
}


// ========================================
// NORMALIZE CONTACT NUMBER
// ========================================

function carestashNormalizeDigits(
    string $value
): string {

    return preg_replace(
        '/\D+/',
        '',
        $value
    ) ?? '';
}


// ========================================
// AUTOMATIC PATIENT ACCOUNT LINKING
// ========================================

/**
 * Retained for compatibility with existing
 * doctor and patient creation pages.
 *
 * Automatic account linking is disabled
 * because matching names, phone numbers,
 * or unverified emails is not sufficient
 * to establish patient identity.
 *
 * An authorized administrator must link
 * the correct patient account manually.
 */

function linkPatientToMatchingUserAccount(
    PDO $pdo,
    int $patientId,
    array $patientData
): void {

    // Intentionally disabled for patient privacy.
    //
    // Use Admin > Users > Link Patient Record
    // to establish an approved association.

    return;
}


// ========================================
// RESOLVE LINKED PATIENT RECORD
// ========================================

/**
 * Retrieves the patient record explicitly
 * associated with the logged-in user.
 *
 * Returns null if the account is inactive,
 * unauthorized, or not linked.
 */

function resolvePatientRecordForUser(
    PDO $pdo,
    int $userId,
    string $sessionUsername = ''
): ?array {

    // Validate user ID.

    if ($userId <= 0) {

        return null;

    }

    // Ensure required database tables exist.

    if (
        !carestashTableExists($pdo, 'patients') ||
        !carestashTableExists($pdo, 'patient_accounts') ||
        !carestashTableExists($pdo, 'users')
    ) {

        return null;

    }

    // Retrieve only the explicitly linked
    // patient record belonging to this user.

    $stmt = $pdo->prepare("
        SELECT p.*

        FROM patients p

        INNER JOIN patient_accounts pa
            ON pa.patient_id = p.id

        INNER JOIN users u
            ON u.id = pa.user_id

        WHERE pa.user_id = ?

          AND u.status = 'Active'

          AND LOWER(TRIM(u.role))
              IN ('user', 'patient')

        ORDER BY p.id DESC

        LIMIT 1
    ");

    $stmt->execute([$userId]);

    $patient = $stmt->fetch(PDO::FETCH_ASSOC);

    // Return the linked record if available.

    if ($patient) {

        return $patient;

    }

    // No approved patient record is linked.

    return null;
}
