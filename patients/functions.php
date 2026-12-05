
<?php

require_once __DIR__ . '/../includes/patient_link.php';

class Patient
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // ========================================
    // GET PATIENT ACCOUNT INFORMATION
    // ========================================

    public function displayPatientInfo(int $uid): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                id,
                username,
                full_name,
                email,
                role,
                status,
                created_at
            FROM users
            WHERE id = :uid
              AND status = 'Active'
            LIMIT 1
        ");

        $stmt->execute([
            ':uid' => $uid
        ]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result ?: null;
    }

    // ========================================
    // UPDATE PATIENT ACCOUNT INFORMATION
    // ========================================

    public function updatePatientInfo(
        int $uid,
        string $username,
        string $email
    ): bool {

        $stmt = $this->pdo->prepare("
            UPDATE users
            SET username = :username,
                email = :email
            WHERE id = :uid
              AND status = 'Active'
        ");

        return $stmt->execute([

            ':uid' => $uid,
            ':username' => $username,
            ':email' => $email

        ]);
    }

    // ========================================
    // CHANGE PASSWORD
    // ========================================

    public function changePassword(
        int $uid,
        string $newPassword
    ): bool {

        $hashedPassword = password_hash(
            $newPassword,
            PASSWORD_DEFAULT
        );

        $stmt = $this->pdo->prepare("
            UPDATE users
            SET password = :password
            WHERE id = :uid
              AND status = 'Active'
        ");

        return $stmt->execute([

            ':uid' => $uid,
            ':password' => $hashedPassword

        ]);
    }

    // ========================================
    // GET APPROVED LINKED CLINICAL RECORD
    // ========================================

    public function getLinkedClinicalRecord(
        int $uid
    ): ?array {

        return resolvePatientRecordForUser(
            $this->pdo,
            $uid
        );
    }

    // ========================================
    // GET PATIENT PRESCRIPTIONS
    // ========================================

    public function getPrescriptions(
        int $uid
    ): array {

        $patient = $this->getLinkedClinicalRecord(
            $uid
        );

        if (!$patient) {
            return [];
        }

        if (
            ($patient['record_status'] ?? '') !== 'Valid'
        ) {
            return [];
        }

        $rawMedications = (string)(
            $patient['medications'] ?? ''
        );

        $diagnosis = (string)(
            $patient['diagnosis'] ?? 'General'
        );

        $prescriptions = [];

        $lines = preg_split(
            '/\r\n|\r|\n/',
            $rawMedications
        ) ?: [];

        foreach ($lines as $rawLine) {

            $line = trim($rawLine);

            if ($line === '') {
                continue;
            }

            if (
                preg_match(
                    '/^\[Removed Medications/i',
                    $line
                )
            ) {
                continue;
            }

            $label = $diagnosis ?: 'General';

            if (
                preg_match(
                    '/^\[([^\]]+)\]\s*(.+)$/',
                    $line,
                    $matches
                )
            ) {

                $label = trim($matches[1]);
                $line = trim($matches[2]);

            }

            $parts = preg_split(
                '/\s*(?:—|–|\s-\s)\s*/u',
                $line
            ) ?: [$line];

            $parts = array_map('trim', $parts);

            $prescriptions[] = [

                'label' => $label,

                'medication' =>
                    $parts[0] ?? '',

                'dosage' =>
                    $parts[1] ?? 'Not specified',

                'intervals' =>
                    $parts[2] ?? 'Not specified',

                'duration' =>
                    $parts[3] ?? 'Not specified',

                'raw' => $rawLine

            ];

        }

        return $prescriptions;
    }

    // ========================================
    // GET REGISTERED DOCTORS
    // ========================================

    public function getDoctorsList(): array
    {
        try {

            $stmt = $this->pdo->query("
                SELECT
                    id,
                    full_name,
                    username
                FROM users
                WHERE role = 'Doctor'
                  AND status = 'Active'
                ORDER BY full_name ASC
            ");

            return $stmt
                ? $stmt->fetchAll(PDO::FETCH_ASSOC)
                : [];

        } catch (Throwable $e) {

            error_log($e->getMessage());

            return [];

        }
    }
}
