
<?php

class RecordValidityException extends RuntimeException
{
}

function requireValidPatient(
    PDO $pdo,
    int $patientId
): array {

    if (!$pdo->inTransaction()) {
        throw new LogicException(
            'An active transaction is required.'
        );
    }

    $stmt = $pdo->prepare("
        SELECT id, record_status
        FROM patients
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$patientId]);

    $patient = $stmt->fetch();

    if (!$patient) {
        throw new RecordValidityException(
            'Patient record not found.'
        );
    }

    if ($patient['record_status'] !== 'Valid') {
        throw new RecordValidityException(
            'This patient record is invalid. New clinical actions are not allowed.'
        );
    }

    return $patient;
}
