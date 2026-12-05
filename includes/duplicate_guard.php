<?php
/**
 * Duplicate record guard (User Story: duplicate detection + pop-up warning).
 *
 * Usage pattern in an insert handler:
 *
 *   require_once __DIR__ . '/../includes/duplicate_guard.php';
 *
 *   dg_lock($pdo, 'patient:' . $key);               // serialize check + insert
 *   $dups = dg_find_duplicate_patients($pdo, ...);  // look for a match
 *   if ($dups) {
 *       dg_unlock_all($pdo);
 *       dg_queue_warning('Duplicate patient record', 'Message...', dg_describe(...));
 *       // ...stop: do NOT run the INSERT, redirect back or re-render the form
 *   }
 *
 * The queued warning is rendered as a Bootstrap pop-up modal by dg_render_modal(),
 * which is called from admin/includes/footer.php and the doctor portal pages.
 */

/** Normalize a value for comparison: trim, collapse whitespace, lowercase. */
function dg_normalize(?string $value): string
{
    $value = trim((string)$value);
    $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
    return mb_strtolower($value, 'UTF-8');
}

/* -------------------------------------------------------------------------
 * Pop-up warning (stored in the session so it survives a redirect)
 * ---------------------------------------------------------------------- */

/**
 * Queue a duplicate warning to be shown as a pop-up on the next rendered page.
 *
 * @param string[] $matches Short plain-text descriptions of the existing entries.
 */
function dg_queue_warning(string $title, string $message, array $matches = []): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $_SESSION['duplicate_warning'] = [
        'title'   => $title,
        'message' => $message,
        'matches' => array_values(array_map('strval', array_slice($matches, 0, 5))),
    ];
}

/** Print the pop-up (once) if a warning is queued. Safe to call on every page. */
function dg_render_modal(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['duplicate_warning']) || !is_array($_SESSION['duplicate_warning'])) {
        return;
    }

    $warning = $_SESSION['duplicate_warning'];
    unset($_SESSION['duplicate_warning']);

    $h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    ?>
<div class="modal fade" id="duplicateWarningModal" tabindex="-1"
     aria-labelledby="duplicateWarningTitle" aria-describedby="duplicateWarningBody" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-warning">
            <div class="modal-header bg-warning-subtle">
                <h2 class="modal-title h5" id="duplicateWarningTitle">&#9888; <?= $h($warning['title'] ?? 'Duplicate entry') ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="duplicateWarningBody">
                <p class="mb-2"><?= $h($warning['message'] ?? '') ?></p>
                <?php if (!empty($warning['matches'])): ?>
                    <div class="small fw-semibold mb-1">Existing entry:</div>
                    <ul class="small mb-2">
                        <?php foreach ($warning['matches'] as $match): ?>
                            <li><?= $h($match) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <p class="small text-muted mb-0">Nothing was saved. Review the existing entry or change the details and try again.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-warning" data-bs-dismiss="modal">OK, I understand</button>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('duplicateWarningModal');
    if (!el) { return; }
    if (window.bootstrap && window.bootstrap.Modal) {
        window.bootstrap.Modal.getOrCreateInstance(el).show();
    } else {
        // Fallback if Bootstrap's script failed to load (e.g. CDN blocked).
        var text = (el.querySelector('.modal-title') || {}).textContent || 'Duplicate entry';
        text += '\n\n' + ((el.querySelector('.modal-body p') || {}).textContent || '');
        window.alert(text.trim());
    }
});
</script>
    <?php
}

/* -------------------------------------------------------------------------
 * Concurrency: serialize "check then insert" so two simultaneous submissions
 * cannot both pass the duplicate check.
 * ---------------------------------------------------------------------- */

/** @return array<string,true> Lock names held by this request. */
function &dg_held_locks(): array
{
    static $held = [];
    return $held;
}

function dg_lock(PDO $pdo, string $key, int $timeoutSeconds = 5): bool
{
    $name = 'carestash_dup_' . md5($key);
    $stmt = $pdo->prepare('SELECT GET_LOCK(?, ?)');
    $stmt->execute([$name, $timeoutSeconds]);
    $ok = (int)$stmt->fetchColumn() === 1;

    if ($ok) {
        $held = &dg_held_locks();
        $held[$name] = true;
    }

    return $ok;
}

function dg_unlock_all(PDO $pdo): void
{
    $held = &dg_held_locks();
    foreach (array_keys($held) as $name) {
        try {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$name]);
        } catch (Throwable $e) {
            // The lock is released automatically when the connection closes.
        }
        unset($held[$name]);
    }
}

/* -------------------------------------------------------------------------
 * Duplicate finders. Each returns a list of matching rows (empty = no duplicate)
 * ---------------------------------------------------------------------- */

/** Same patient identity: full name (case/space-insensitive) + date of birth. */
function dg_find_duplicate_patients(PDO $pdo, string $fullName, string $dateOfBirth): array
{
    $stmt = $pdo->prepare("
        SELECT id, full_name, date_of_birth, record_status
        FROM patients
        WHERE LOWER(TRIM(full_name)) = ? AND date_of_birth = ?
        ORDER BY id
        LIMIT 5
    ");
    $stmt->execute([dg_normalize($fullName), $dateOfBirth]);
    return $stmt->fetchAll();
}

function dg_describe_patient(array $row): string
{
    return 'Patient #' . (int)$row['id'] . ' - ' . $row['full_name']
        . ' (DOB ' . $row['date_of_birth'] . ', status: ' . $row['record_status'] . ')';
}

/** Same patient, identical consultation + tests, and that request is still open. */
function dg_find_duplicate_lab_request(PDO $pdo, int $patientId, string $consultation, string $tests): array
{
    $stmt = $pdo->prepare("
        SELECT id, requested_at
        FROM lab_requests
        WHERE patient_id = ?
          AND status = 'Requested'
          AND LOWER(TRIM(consultation)) = ?
          AND LOWER(TRIM(tests)) = ?
        ORDER BY id
        LIMIT 5
    ");
    $stmt->execute([$patientId, dg_normalize($consultation), dg_normalize($tests)]);
    return $stmt->fetchAll();
}

function dg_describe_lab_request(array $row): string
{
    return 'Laboratory request #' . (int)$row['id'] . ' (requested ' . $row['requested_at'] . ', still open)';
}

/** Same patient, exam date, purpose, findings, recommendation and leave dates. */
function dg_find_duplicate_certificate(
    PDO $pdo,
    int $patientId,
    string $examinationDate,
    string $purpose,
    string $findings,
    string $recommendation,
    ?string $leaveFrom,
    ?string $leaveTo
): array {
    $stmt = $pdo->prepare("
        SELECT id, issued_at
        FROM medical_certificates
        WHERE patient_id = ?
          AND examination_date = ?
          AND LOWER(TRIM(purpose)) = ?
          AND LOWER(TRIM(findings)) = ?
          AND LOWER(TRIM(recommendation)) = ?
          AND leave_from <=> ?
          AND leave_to <=> ?
        ORDER BY id
        LIMIT 5
    ");
    $stmt->execute([
        $patientId,
        $examinationDate,
        dg_normalize($purpose),
        dg_normalize($findings),
        dg_normalize($recommendation),
        $leaveFrom,
        $leaveTo,
    ]);
    return $stmt->fetchAll();
}

function dg_describe_certificate(array $row): string
{
    return 'Medical certificate #' . (int)$row['id'] . ' (issued ' . $row['issued_at'] . ')';
}

/** Same patient, visit date, complaint and diagnosis. */
function dg_find_duplicate_visit(
    PDO $pdo,
    int $patientId,
    string $visitDate,
    string $complaint,
    string $diagnosis
): array {
    $stmt = $pdo->prepare("
        SELECT id, visit_date
        FROM patient_visits
        WHERE patient_id = ?
          AND visit_date = ?
          AND LOWER(TRIM(chief_complaint)) = ?
          AND LOWER(TRIM(diagnosis)) = ?
        ORDER BY id
        LIMIT 5
    ");
    $stmt->execute([$patientId, $visitDate, dg_normalize($complaint), dg_normalize($diagnosis)]);
    return $stmt->fetchAll();
}

function dg_describe_visit(array $row): string
{
    return 'Visit #' . (int)$row['id'] . ' on ' . $row['visit_date'];
}

/** Same patient already has a scheduled appointment at the same start time. */
function dg_find_duplicate_appointment(PDO $pdo, int $patientId, string $startsAt): array
{
    $stmt = $pdo->prepare("
        SELECT id, starts_at
        FROM appointments
        WHERE patient_id = ?
          AND starts_at = ?
          AND status = 'Scheduled'
        ORDER BY id
        LIMIT 5
    ");
    $stmt->execute([$patientId, $startsAt]);
    return $stmt->fetchAll();
}

function dg_describe_appointment(array $row): string
{
    return 'Appointment #' . (int)$row['id'] . ' scheduled for ' . $row['starts_at'];
}

/** A document hash that is already on the chain. */
function dg_find_duplicate_document_hash(PDO $pdo, string $hash): array
{
    $stmt = $pdo->prepare("
        SELECT id, document_name, registered_at
        FROM blockchain_documents
        WHERE document_hash = ?
        LIMIT 1
    ");
    $stmt->execute([$hash]);
    return $stmt->fetchAll();
}

function dg_describe_document(array $row): string
{
    return 'Document #' . (int)$row['id'] . ' "' . $row['document_name'] . '" (registered ' . $row['registered_at'] . ')';
}

class DuplicateRecordException extends RuntimeException {}