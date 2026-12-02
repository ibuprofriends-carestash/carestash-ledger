<?php

function logActivity(
    PDO $pdo,
    int $patientId,
    string $action,
    string $description = ''
): void {

    if (!isset($_SESSION['admin_id'], $_SESSION['admin_username'])) {
        throw new RuntimeException(
            'Administrator session required.'
        );
    }

    $stmt = $pdo->prepare("
        INSERT INTO activity_logs (
            patient_id,
            admin_id,
            performed_by,
            action,
            description
        )
        VALUES (?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $patientId,
        (int) $_SESSION['admin_id'],
        $_SESSION['admin_username'],
        $action,
        $description
    ]);
}
