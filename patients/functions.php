<?php

class Patient
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function displayPatientInfo(int $uid): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, username, email, role, status, created_at
            FROM users
            WHERE id = :uid
            LIMIT 1
        ");
        $stmt->execute([':uid' => $uid]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result ?: null;
    }

    public function updatePatientInfo(int $uid, string $username, string $email): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE users
            SET username = :username, email = :email
            WHERE id = :uid
        ");

        return $stmt->execute([
            ':uid' => $uid,
            ':username' => $username,
            ':email' => $email,
        ]);
    }

    public function changePassword(int $uid, string $newPassword): bool
    {
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare("
            UPDATE users
            SET password = :password
            WHERE id = :uid
        ");

        return $stmt->execute([
            ':uid' => $uid,
            ':password' => $hashedPassword,
        ]);
    }

    public function getLinkedClinicalRecord(int $uid): ?array
    {
        try {
            $hasUserIdCol = (bool)$this->pdo->query("SHOW COLUMNS FROM patients LIKE 'user_id'")->fetch();
            if ($hasUserIdCol) {
                $stmt = $this->pdo->prepare("
                    SELECT *
                    FROM patients
                    WHERE user_id = :uid AND record_status = 'Valid'
                    ORDER BY id DESC
                    LIMIT 1
                ");
                $stmt->execute([':uid' => $uid]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    return $row;
                }
            }

            $hasPatientEmail = (bool)$this->pdo->query("SHOW COLUMNS FROM patients LIKE 'email'")->fetch();
            if ($hasPatientEmail) {
                $stmt = $this->pdo->prepare("
                    SELECT p.*
                    FROM patients p
                    INNER JOIN users u ON LOWER(TRIM(p.email)) = LOWER(TRIM(u.email))
                    WHERE u.id = :uid AND p.record_status = 'Valid'
                    ORDER BY p.id DESC
                    LIMIT 1
                ");
                $stmt->execute([':uid' => $uid]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    return $row;
                }
            }
        } catch (Throwable $e) {
            return null;
        }

        return null;
    }

    public function getDoctorsList(): array
    {
        try {
            $hasDoctorsTable = (bool)$this->pdo->query("SHOW TABLES LIKE 'doctors'")->fetch();
            if ($hasDoctorsTable) {
                $stmt = $this->pdo->query("SELECT * FROM doctors ORDER BY id ASC");
                return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            }

            $stmt = $this->pdo->query("SELECT * FROM users WHERE role = 'Doctor' ORDER BY id ASC");
            return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable $e) {
            return [];
        }
    }
}