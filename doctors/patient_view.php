<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Manila');
$systemDate = date('Y-m-d');

$role = strtolower(trim((string)($_SESSION['ROLE'] ?? '')));
if (!isset($_SESSION['USERID']) || ($role !== 'doctor' && $role !== 'admin')) {
    header('Location: ../index.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/duplicate_guard.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$doctorUserId = (int)$_SESSION['USERID'];
$doctorLabel = 'Dr. ' . ($_SESSION['USERNAME'] ?? 'Doctor');
$displayName = ucwords(strtolower(htmlspecialchars((string)($_SESSION['USERNAME'] ?? 'Doctor'))));

$patientId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($patientId <= 0) {
    header('Location: patients.php');
    exit();
}

$hasJunction = (bool)$pdo->query("SHOW TABLES LIKE 'patient_doctors'")->fetch();
$hasVisitsTable = (bool)$pdo->query("SHOW TABLES LIKE 'patient_visits'")->fetch();
$hasHistoryTable = (bool)$pdo->query("SHOW TABLES LIKE 'patient_history'")->fetch();

if ($hasJunction) {
    $pStmt = $pdo->prepare("
        SELECT p.*
        FROM patients p
        INNER JOIN patient_doctors pd ON pd.patient_id = p.id
        WHERE p.id = ? AND pd.doctor_user_id = ?
        LIMIT 1
    ");
    $pStmt->execute([$patientId, $doctorUserId]);
} else {
    $pStmt = $pdo->prepare("SELECT * FROM patients WHERE id = ? LIMIT 1");
    $pStmt->execute([$patientId]);
}
$patient = $pStmt->fetch(PDO::FETCH_ASSOC);

if (!$patient) {
    $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Patient record not found or not assigned to you.'];
    header('Location: patients.php');
    exit();
}

function extractComplaintFromNotes(string $notes): string
{
    if (preg_match('/Chief Complaint:\s*(.*?)(?:\n\s*\n|Clinical Notes:|$)/is', $notes, $m)) {
        return trim($m[1]);
    }
    return '';
}

function extractClinicalBodyFromNotes(string $notes): string
{
    if (preg_match('/Clinical Notes:\s*(.*)$/is', $notes, $m)) {
        $body = trim($m[1]);
    } else {
        $body = trim($notes);
    }
    $cleanLines = [];
    foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
        if (!preg_match('/^\[Removed Medications on .*\]:/i', trim($line))) {
            $cleanLines[] = $line;
        }
    }
    return trim(implode("\n", $cleanLines));
}

function normalizeMedicationLines(string $raw): array
{
    $lines = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
        $trimmed = trim($line);
        if ($trimmed !== '') {
            $lines[] = $trimmed;
        }
    }
    return $lines;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Session expired. Reload and try again.'];
        header('Location: patient_view.php?id=' . $patientId);
        exit();
    }

    // 1. Log a New Visit (redirects back to patient_view.php with the new visit recorded)
    if ($action === 'log_visit') {
        if (($patient['record_status'] ?? 'Valid') !== 'Valid') {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Cannot log a new visit on an Invalid record.'];
            header('Location: patient_view.php?id=' . $patientId);
            exit();
        }

        $visitDate = trim((string)($_POST['visit_date'] ?? $systemDate));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $visitDate) || $visitDate !== $systemDate) {
            $visitDate = $systemDate;
        }

        $complaint = trim((string)($_POST['visit_complaint'] ?? ''));
        $visitDiagnosis = trim((string)($_POST['visit_diagnosis'] ?? ''));
        $visitNotes = trim((string)($_POST['visit_notes'] ?? ''));
        $visitMeds = trim((string)($_POST['visit_medications'] ?? ''));

        if ($complaint === '') {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Please enter the patient complaint for this visit.'];
            header('Location: patient_view.php?id=' . $patientId);
            exit();
        }
        if ($visitDiagnosis === '') {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Please enter a diagnosis for this visit.'];
            header('Location: patient_view.php?id=' . $patientId);
            exit();
        }

        // Duplicate check: identical visit (same date, complaint and diagnosis) already logged.
        if ($hasVisitsTable) {
            dg_lock($pdo, 'visit:' . $patientId);
            $duplicateVisits = dg_find_duplicate_visit($pdo, $patientId, $visitDate, $complaint, $visitDiagnosis);
            if (!empty($duplicateVisits)) {
                dg_unlock_all($pdo);
                dg_queue_warning(
                    'Duplicate visit entry',
                    'An identical visit (same date, complaint and diagnosis) is already logged for this patient, so nothing was saved.',
                    array_map('dg_describe_visit', $duplicateVisits)
                );
                header('Location: patient_view.php?id=' . $patientId);
                exit();
            }
        }

        $pdo->beginTransaction();
        try {
            if ($hasVisitsTable) {
                $insVisit = $pdo->prepare("
                    INSERT INTO patient_visits (
                        patient_id, doctor_user_id, doctor_name, visit_date,
                        chief_complaint, diagnosis, clinical_notes, medications_prescribed
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $insVisit->execute([
                    $patientId,
                    $doctorUserId,
                    $doctorLabel,
                    $visitDate,
                    $complaint,
                    $visitDiagnosis,
                    $visitNotes,
                    $visitMeds,
                ]);
            }

            $existingMeds = trim((string)($patient['medications'] ?? ''));
            $mergedMeds = $existingMeds;
            if ($visitMeds !== '') {
                $mergedMeds = $existingMeds !== '' ? $existingMeds . "\n" . $visitMeds : $visitMeds;
            }

            $formattedNotes = "Chief Complaint:\n" . $complaint;
            if ($visitNotes !== '') {
                $formattedNotes .= "\n\nClinical Notes:\n" . $visitNotes;
            }

            $updPatient = $pdo->prepare("
                UPDATE patients
                SET admission_date = ?, diagnosis = ?, medications = ?, notes = ?, doctor_name = ?
                WHERE id = ?
            ");
            $updPatient->execute([
                $visitDate,
                $visitDiagnosis,
                $mergedMeds,
                $formattedNotes,
                $doctorLabel,
                $patientId,
            ]);

            if ($hasHistoryTable) {
                $snap = json_encode([
                    'event' => 'new_visit',
                    'visit_date' => $visitDate,
                    'chief_complaint' => $complaint,
                    'diagnosis' => $visitDiagnosis,
                    'medications' => $visitMeds,
                    'notes' => $visitNotes,
                ], JSON_UNESCAPED_UNICODE);
                $hStmt = $pdo->prepare("INSERT INTO patient_history (patient_id, snapshot, changed_by) VALUES (?, ?, ?)");
                $hStmt->execute([$patientId, $snap ?: '{}', $doctorLabel]);
            }

            $pdo->commit();
            dg_unlock_all($pdo);
        } catch (Throwable $e) {
            $pdo->rollBack();
            dg_unlock_all($pdo);
            throw $e;
        }

        $_SESSION['flash'] = [
            'type'    => 'success',
            'message' => 'New visit logged for ' . $patient['full_name'] . ' on ' . $visitDate . ' (' . $visitDiagnosis . ').',
        ];
        header('Location: patient_view.php?id=' . $patientId);
        exit();
    }

    // 2. Save Prescription Profile (stays on patient_view.php showing updated medications & previous prescriptions)
    if ($action === 'save_prescription') {
        if (($patient['record_status'] ?? 'Valid') !== 'Valid') {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Cannot update prescriptions for an Invalid record.'];
            header('Location: patient_view.php?id=' . $patientId);
            exit();
        }

        $diagnosis = trim((string)($_POST['diagnosis'] ?? ''));
        $allergies = trim((string)($_POST['allergies'] ?? ''));
        $activeLines = normalizeMedicationLines((string)($_POST['medications'] ?? ''));
        $stagedRemovals = normalizeMedicationLines((string)($_POST['staged_removals'] ?? ''));
        $finalMeds = implode("\n", $activeLines);

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("
                UPDATE patients
                SET diagnosis = ?, allergies = ?, medications = ?, doctor_name = ?
                WHERE id = ? AND record_status = 'Valid'
            ");
            $upd->execute([$diagnosis, $allergies, $finalMeds, $doctorLabel, $patientId]);

            if ($hasVisitsTable && !empty($stagedRemovals)) {
                $vUpd = $pdo->prepare("
                    UPDATE patient_visits
                    SET medications_prescribed = ?
                    WHERE patient_id = ?
                    ORDER BY visit_date DESC, id DESC
                    LIMIT 1
                ");
                $vUpd->execute([$finalMeds, $patientId]);
            }

            if ($hasHistoryTable && !empty($stagedRemovals)) {
                $snap = json_encode([
                    'event'               => 'prescription_update',
                    'diagnosis'           => $diagnosis,
                    'allergies'           => $allergies,
                    'medications'         => $finalMeds,
                    'removed_medications' => $stagedRemovals,
                    'removed_at'          => date('Y-m-d H:i:s'),
                ], JSON_UNESCAPED_UNICODE);
                $hStmt = $pdo->prepare("INSERT INTO patient_history (patient_id, snapshot, changed_by) VALUES (?, ?, ?)");
                $hStmt->execute([$patientId, $snap ?: '{}', $doctorLabel]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $msg = 'Prescription profile updated for ' . $patient['full_name'] . ' at ' . date('Y-m-d H:i:s') . '.';
        if (!empty($stagedRemovals)) {
            $msg .= ' Moved to Previous Prescriptions: ' . implode(', ', $stagedRemovals) . '.';
        }

        $_SESSION['flash'] = ['type' => 'success', 'message' => $msg];
        header('Location: patient_view.php?id=' . $patientId);
        exit();
    }

    // 3. Mark Record Invalid
    if ($action === 'mark_invalid') {
        $reason = trim((string)($_POST['invalid_reason'] ?? ''));
        $noteAppend = $reason !== ''
            ? trim((string)($patient['notes'] ?? '')) . "\n[Marked Invalid on " . date('Y-m-d H:i:s') . "]: " . $reason
            : (string)($patient['notes'] ?? '');

        $upd = $pdo->prepare("UPDATE patients SET record_status = 'Invalid', notes = ? WHERE id = ?");
        $upd->execute([trim($noteAppend), $patientId]);

        $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Patient record #' . $patientId . ' marked as Invalid.'];
        header('Location: patients.php');
        exit();
    }
}

// Build Previous / Removed Prescriptions history
$previousPrescriptions = [];
if ($hasHistoryTable) {
    $phStmt = $pdo->prepare("
        SELECT snapshot, changed_by, changed_at
        FROM patient_history
        WHERE patient_id = ?
        ORDER BY id DESC
    ");
    $phStmt->execute([$patientId]);
    foreach ($phStmt->fetchAll(PDO::FETCH_ASSOC) as $hr) {
        $decoded = json_decode((string)($hr['snapshot'] ?? ''), true);
        if (is_array($decoded) && !empty($decoded['removed_medications']) && is_array($decoded['removed_medications'])) {
            foreach ($decoded['removed_medications'] as $rmMed) {
                $previousPrescriptions[] = [
                    'medication' => (string)$rmMed,
                    'diagnosis'  => (string)($decoded['diagnosis'] ?? ($patient['diagnosis'] ?? '')),
                    'removed_by' => (string)($hr['changed_by'] ?? $doctorLabel),
                    'removed_at' => (string)($decoded['removed_at'] ?? ($hr['changed_at'] ?? '')),
                ];
            }
        }
    }
}

foreach (preg_split('/\r\n|\r|\n/', (string)($patient['notes'] ?? '')) ?: [] as $nLine) {
    if (preg_match('/^\[Removed Medications on ([^\]]+)\](?:\s*by\s*([^\]]+))?:\s*(.+)$/i', trim($nLine), $m)) {
        $when = trim($m[1]);
        $by = trim($m[2]) !== '' ? trim($m[2]) : 'Doctor';
        foreach (explode(';', $m[3]) as $item) {
            $medClean = trim($item);
            if ($medClean !== '') {
                $previousPrescriptions[] = [
                    'medication' => $medClean,
                    'diagnosis'  => (string)($patient['diagnosis'] ?? ''),
                    'removed_by' => $by,
                    'removed_at' => $when,
                ];
            }
        }
    }
}

// Build Visit History entries
$historyEntries = [];

if ($hasVisitsTable) {
    $vStmt = $pdo->prepare("
        SELECT id, visit_date, chief_complaint, diagnosis, clinical_notes, medications_prescribed, doctor_name, created_at
        FROM patient_visits
        WHERE patient_id = ?
        ORDER BY visit_date DESC, id DESC
    ");
    $vStmt->execute([$patientId]);
    foreach ($vStmt->fetchAll(PDO::FETCH_ASSOC) as $vr) {
        $historyEntries[] = [
            'label'       => 'Visit #' . (int)$vr['id'],
            'date'        => (string)$vr['visit_date'],
            'complaint'   => (string)$vr['chief_complaint'],
            'diagnosis'   => (string)$vr['diagnosis'],
            'notes'       => (string)($vr['clinical_notes'] ?? ''),
            'medications' => (string)($vr['medications_prescribed'] ?? ''),
            'doctor'      => (string)$vr['doctor_name'],
            'status'      => (string)($patient['record_status'] ?? 'Valid'),
        ];
    }
}

$baselineNotes = (string)($patient['notes'] ?? '');
$baselineComplaint = extractComplaintFromNotes($baselineNotes);
$baselineClinical = extractClinicalBodyFromNotes($baselineNotes);
$historyEntries[] = [
    'label'       => 'Record #' . (int)$patient['id'],
    'date'        => (string)($patient['admission_date'] ?: substr((string)$patient['created_at'], 0, 10)),
    'complaint'   => $baselineComplaint !== '' ? $baselineComplaint : 'Not separately listed in notes',
    'diagnosis'   => (string)($patient['diagnosis'] ?: 'None recorded'),
    'notes'       => $baselineClinical,
    'medications' => (string)($patient['medications'] ?? ''),
    'doctor'      => (string)($patient['doctor_name'] ?: 'N/A'),
    'status'      => (string)($patient['record_status'] ?? 'Valid'),
];

$isInvalid = (($patient['record_status'] ?? 'Valid') === 'Invalid');
$rawAllergies = trim((string)($patient['allergies'] ?? ''));
$hasRealAllergies = ($rawAllergies !== '' && strcasecmp($rawAllergies, 'None') !== 0 && strcasecmp($rawAllergies, 'N/A') !== 0);
$activeMedLines = normalizeMedicationLines((string)($patient['medications'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars((string)$patient['full_name']) ?> - Patient Chart</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/medical.css" rel="stylesheet">
    <script src="../assets/js/medical-theme.js" defer></script>
    <style>
        details.visit-dropdown summary {
            cursor: pointer;
            list-style: none;
        }
        details.visit-dropdown summary::-webkit-details-marker {
            display: none;
        }
        details.visit-dropdown[open] summary .chev {
            transform: rotate(90deg);
        }
        details.visit-dropdown summary .chev {
            display: inline-block;
            transition: transform 0.15s ease;
        }
    </style>
</head>
<body class="bg-light">

    <nav class="navbar navbar-expand-lg navbar-dark bg-success shadow-sm mb-4">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">CareStash Health | Doctor Portal</a>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <span class="text-white me-2 small">Dr. <strong><?= $displayName ?></strong></span>
                <a href="index.php" class="btn btn-outline-light btn-sm">Dashboard &amp; Calendar</a>
                <a href="patients.php" class="btn btn-outline-light btn-sm">Patient Records</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">Sign out</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <a href="patients.php" class="btn btn-sm btn-outline-secondary mb-2">&larr; Back to Patient List</a>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h1 class="h3 text-success mb-0"><?= htmlspecialchars((string)$patient['full_name']) ?></h1>
                    <span class="badge <?= $isInvalid ? 'bg-danger' : 'bg-success' ?>">
                        <?= $isInvalid ? 'Invalid' : 'Valid' ?>
                    </span>
                    <span class="badge bg-light text-dark border">Record #<?= (int)$patient['id'] ?></span>
                </div>
                <div class="small text-muted mt-1">
                    Last Activity: <?= htmlspecialchars((string)($patient['updated_at'] ?? ($patient['created_at'] ?? 'N/A'))) ?>
                </div>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <?php if (!$isInvalid): ?>
                    <button type="button" class="btn btn-sm btn-success" data-bs-toggle="collapse" data-bs-target="#newVisitPanel">
                        + Log New Visit
                    </button>
                    <form method="POST" action="patient_view.php?id=<?= (int)$patient['id'] ?>" class="d-inline"
                          onsubmit="return confirm('Mark patient record #<?= (int)$patient['id'] ?> as Invalid?');">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="mark_invalid">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Mark Record Invalid</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($_SESSION['flash'])): ?>
            <?php $fl = $_SESSION['flash']; unset($_SESSION['flash']); ?>
            <div class="alert alert-<?= htmlspecialchars($fl['type'] ?? 'info') ?> border-0 shadow-sm">
                <?= htmlspecialchars($fl['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <?php if ($hasRealAllergies): ?>
            <div class="alert alert-danger border-0 shadow-sm mb-4">
                <strong>Allergy Alert:</strong> <?= htmlspecialchars($rawAllergies) ?>
            </div>
        <?php endif; ?>

        <!-- Collapsible Log New Visit Panel -->
        <?php if (!$isInvalid): ?>
            <div class="collapse mb-4" id="newVisitPanel">
                <div class="card shadow-sm border-success">
                    <div class="card-body p-4">
                        <h2 class="h5 text-success mb-1">Log New Patient Visit</h2>
                        <p class="text-muted small mb-3">Record a new consultation date, patient complaint, diagnosis, notes, and prescribed medications.</p>

                        <form method="POST" action="patient_view.php?id=<?= (int)$patient['id'] ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="log_visit">

                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label fw-semibold" for="visit_date">Visit Date *</label>
                                    <input id="visit_date" type="date" name="visit_date" class="form-control"
                                           min="<?= htmlspecialchars($systemDate) ?>"
                                           max="<?= htmlspecialchars($systemDate) ?>"
                                           value="<?= htmlspecialchars($systemDate) ?>"
                                           data-system-date="<?= htmlspecialchars($systemDate) ?>" required>
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label fw-semibold" for="visit_diagnosis">Diagnosis for This Visit *</label>
                                    <input id="visit_diagnosis" type="text" name="visit_diagnosis" class="form-control"
                                           placeholder="e.g., Acute Bronchitis, Migraine" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold" for="visit_complaint">Patient Complaint / Symptoms *</label>
                                    <input id="visit_complaint" type="text" name="visit_complaint" class="form-control"
                                           placeholder="What is the patient feeling?" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="visit_medications">Prescriptions for This Visit</label>
                                    <textarea id="visit_medications" name="visit_medications" rows="3" class="form-control"
                                              placeholder="One per line (e.g., [Acute Bronchitis] Amoxicillin — 500mg — Every 8 hours — for 7 days)"></textarea>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="visit_notes">Clinical Notes / Advice</label>
                                    <textarea id="visit_notes" name="visit_notes" rows="3" class="form-control"
                                              placeholder="Exam observations, rest/hydration advice, follow-up instructions..."></textarea>
                                </div>
                            </div>

                            <div class="mt-3 d-flex gap-2">
                                <button type="submit" class="btn btn-success">Save New Visit</button>
                                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#newVisitPanel">
                                    Cancel
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="row g-4 mb-4">
            <!-- Left: Patient Demographics, Allergies, Diagnosis & Clinical Notes -->
            <div class="col-lg-5">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body p-4">
                        <h2 class="h5 text-success mb-3">Medical Record Summary</h2>
                        <dl class="row small mb-0">
                            <dt class="col-5 text-muted mb-2">Date of Birth</dt>
                            <dd class="col-7 mb-2"><?= htmlspecialchars((string)($patient['date_of_birth'] ?? 'N/A')) ?></dd>

                            <dt class="col-5 text-muted mb-2">Gender</dt>
                            <dd class="col-7 mb-2"><?= htmlspecialchars((string)($patient['gender'] ?? 'N/A')) ?></dd>

                            <dt class="col-5 text-muted mb-2">Blood Type</dt>
                            <dd class="col-7 mb-2"><?= htmlspecialchars((string)($patient['blood_type'] ?: 'Unknown')) ?></dd>

                            <dt class="col-5 text-muted mb-2">Known Allergies</dt>
                            <dd class="col-7 mb-2 fw-semibold <?= $hasRealAllergies ? 'text-danger' : '' ?>">
                                <?= htmlspecialchars($rawAllergies !== '' ? $rawAllergies : 'None') ?>
                            </dd>

                            <dt class="col-5 text-muted mb-2">Contact</dt>
                            <dd class="col-7 mb-2"><?= htmlspecialchars((string)($patient['contact_number'] ?: 'Not provided')) ?></dd>

                            <dt class="col-5 text-muted mb-2">Address</dt>
                            <dd class="col-7 mb-2"><?= htmlspecialchars((string)($patient['address'] ?: 'Not provided')) ?></dd>

                            <dt class="col-5 text-muted mb-0">Visitation Date</dt>
                            <dd class="col-7 mb-0 fw-semibold"><?= htmlspecialchars((string)($patient['admission_date'] ?: 'Not set')) ?></dd>
                        </dl>

                        <hr class="my-3">

                        <div class="mb-3">
                            <div class="small fw-bold text-uppercase text-muted mb-1">Current Diagnosis</div>
                            <div class="p-2 rounded bg-light border small"><?= nl2br(htmlspecialchars((string)($patient['diagnosis'] ?: 'No diagnosis recorded.'))) ?></div>
                        </div>

                        <div>
                            <div class="small fw-bold text-uppercase text-muted mb-1">Clinical Notes</div>
                            <div class="p-2 rounded bg-light border small"><?= nl2br(htmlspecialchars($baselineClinical !== '' ? $baselineClinical : 'No clinical notes recorded.')) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Expandable Record & Visit History Dropdowns -->
            <div class="col-lg-7">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h2 class="h5 text-success mb-0">Previous Visits &amp; Record History</h2>
                            <span class="small text-muted">Click a visit to expand details</span>
                        </div>

                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($historyEntries as $idx => $entry): ?>
                                <details class="visit-dropdown border rounded bg-white" <?= $idx === 0 ? 'open' : '' ?>>
                                    <summary class="p-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="chev small text-muted">&#9654;</span>
                                            <span class="fw-semibold"><?= htmlspecialchars($entry['label']) ?></span>
                                            <span class="text-muted small">· <?= htmlspecialchars($entry['date']) ?></span>
                                            <span class="badge bg-light text-dark border"><?= htmlspecialchars($entry['diagnosis']) ?></span>
                                        </div>
                                        <div class="d-flex align-items-center gap-2 small">
                                            <span class="text-muted"><?= htmlspecialchars($entry['doctor']) ?></span>
                                            <span class="badge <?= $entry['status'] === 'Invalid' ? 'bg-danger' : 'bg-success' ?>">
                                                <?= htmlspecialchars($entry['status']) ?>
                                            </span>
                                        </div>
                                    </summary>

                                    <div class="px-3 pb-3 pt-2 border-top bg-light small">
                                        <div class="mb-2">
                                            <strong>Complaint:</strong>
                                            <div class="mt-1"><?= nl2br(htmlspecialchars($entry['complaint'] ?: 'None recorded')) ?></div>
                                        </div>
                                        <div class="mb-2">
                                            <strong>Medications Given:</strong>
                                            <div class="mt-1"><?= nl2br(htmlspecialchars($entry['medications'] ?: 'None recorded')) ?></div>
                                        </div>
                                        <div>
                                            <strong>Visit / Clinical Notes:</strong>
                                            <div class="mt-1"><?= nl2br(htmlspecialchars($entry['notes'] ?: 'No additional notes.')) ?></div>
                                        </div>
                                    </div>
                                </details>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Prescriptions Management Section -->
        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <div>
                        <h2 class="h5 text-success mb-0">Prescriptions</h2>
                        <p class="text-muted small mb-0">Tick Remove to move a medication to Previous Prescriptions in real time; click Put Back anytime before saving.</p>
                    </div>
                    <span class="badge bg-light text-dark border" id="activeMedCountBadge"><?= count($activeMedLines) ?> active item(s)</span>
                </div>

                <?php if ($isInvalid): ?>
                    <ul class="list-group mb-4">
                        <?php foreach ($activeMedLines as $i => $line): ?>
                            <li class="list-group-item">
                                <strong><?= $i + 1 ?>.</strong> <?= htmlspecialchars($line) ?>
                            </li>
                        <?php endforeach; ?>
                        <?php if (empty($activeMedLines)): ?>
                            <li class="list-group-item text-muted small">No active prescriptions recorded.</li>
                        <?php endif; ?>
                    </ul>
                <?php else: ?>
                    <form method="POST" action="patient_view.php?id=<?= (int)$patient['id'] ?>" id="rxForm">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="save_prescription">
                        <textarea name="medications" id="medications" class="d-none"><?= htmlspecialchars(implode("\n", $activeMedLines)) ?></textarea>
                        <textarea name="staged_removals" id="staged_removals" class="d-none"></textarea>

                        <div class="mb-4">
                            <ul class="list-group" id="activeMedList">
                                <?php foreach ($activeMedLines as $i => $line): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center gap-3 med-row"
                                        data-med-text="<?= htmlspecialchars($line, ENT_QUOTES) ?>">
                                        <span class="med-text">
                                            <strong class="med-num"><?= $i + 1 ?>.</strong> <span class="med-label"><?= htmlspecialchars($line) ?></span>
                                        </span>
                                        <div class="form-check mb-0">
                                            <input class="form-check-input remove-med-cb"
                                                   type="checkbox"
                                                   id="rm_med_<?= $i ?>">
                                            <label class="form-check-label small text-danger fw-semibold" for="rm_med_<?= $i ?>">
                                                Remove
                                            </label>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                                <?php if (empty($activeMedLines)): ?>
                                    <li class="list-group-item text-muted small" id="emptyMedPlaceholder">
                                        No active prescriptions recorded for this patient yet.
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="diagnosis">Diagnosis</label>
                                <input id="diagnosis" type="text" name="diagnosis" class="form-control"
                                       value="<?= htmlspecialchars((string)($patient['diagnosis'] ?? '')) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="allergies">Known Allergies</label>
                                <input id="allergies" type="text" name="allergies" class="form-control"
                                       value="<?= htmlspecialchars($rawAllergies !== '' ? $rawAllergies : 'None') ?>">
                            </div>
                        </div>

                        <div class="p-3 rounded bg-light border mb-4">
                            <div class="small fw-semibold text-success mb-2">Add Prescription for Diagnosis</div>
                            <div class="row g-2 align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label small mb-1" for="qf_med">Medication</label>
                                    <input id="qf_med" type="text" class="form-control form-control-sm" placeholder="e.g., Vitamin C">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small mb-1" for="qf_dose">Dosage</label>
                                    <input id="qf_dose" type="text" class="form-control form-control-sm" list="common-dosages" placeholder="e.g., 500mg">
                                    <datalist id="common-dosages">
                                        <option value="250mg">
                                        <option value="500mg">
                                        <option value="1000mg">
                                        <option value="1 tablet">
                                        <option value="5mL">
                                    </datalist>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small mb-1" for="qf_schedule">Schedule / Timing</label>
                                    <select id="qf_schedule" class="form-select form-select-sm">
                                        <option value="">Select schedule...</option>
                                        <option value="Once daily in the morning">Once daily in the morning</option>
                                        <option value="Once daily after breakfast">Once daily after breakfast</option>
                                        <option value="Twice daily (every 12 hours)">Twice daily (every 12 hours)</option>
                                        <option value="Three times daily after meals">Three times daily after meals</option>
                                        <option value="Every 8 hours as needed for symptoms">Every 8 hours as needed for symptoms</option>
                                        <option value="At bedtime">At bedtime</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-1" for="qf_duration">Duration</label>
                                    <input id="qf_duration" type="text" class="form-control form-control-sm" list="common-durations" placeholder="e.g., for 7 days">
                                    <datalist id="common-durations">
                                        <option value="for 3 days">
                                        <option value="for 5 days">
                                        <option value="for 7 days">
                                        <option value="for 14 days">
                                        <option value="ongoing">
                                    </datalist>
                                </div>
                                <div class="col-12 d-flex justify-content-end mt-2">
                                    <button type="button" id="add-rx-line" class="btn btn-sm btn-outline-success">
                                        + Add Prescription Line
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-success">Save Prescription Profile</button>
                            <a href="patients.php" class="btn btn-outline-secondary">Cancel</a>
                        </div>
                    </form>
                <?php endif; ?>

                <!-- Previous / Removed Prescriptions -->
                <hr class="my-4">
                <h3 class="h6 text-muted text-uppercase fw-bold mb-2">Previous Prescriptions / Removed Medications</h3>
                <ul class="list-group small" id="stagedRemovalsList"></ul>
                <?php if (empty($previousPrescriptions)): ?>
                    <p class="text-muted small mb-0 mt-2" id="emptyPrevRxNote">No previously removed medications recorded yet.</p>
                <?php else: ?>
                    <ul class="list-group small mt-2" id="savedPrevRxList">
                        <?php foreach ($previousPrescriptions as $prev): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2 bg-light">
                                <div>
                                    <span class="fw-semibold"><?= htmlspecialchars($prev['medication']) ?></span>
                                    <?php if (!empty($prev['diagnosis'])): ?>
                                        <span class="badge bg-secondary ms-1"><?= htmlspecialchars($prev['diagnosis']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted">
                                    Removed by <strong><?= htmlspecialchars($prev['removed_by']) ?></strong>
                                    <?= !empty($prev['removed_at']) ? ' · ' . htmlspecialchars($prev['removed_at']) : '' ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const visitDateInput = document.getElementById('visit_date');
            if (visitDateInput && visitDateInput.dataset.systemDate) {
                visitDateInput.value = visitDateInput.dataset.systemDate;
                visitDateInput.min = visitDateInput.dataset.systemDate;
                visitDateInput.max = visitDateInput.dataset.systemDate;
            }

            const addBtn = document.getElementById('add-rx-line');
            const dxInput = document.getElementById('diagnosis');
            const medInput = document.getElementById('qf_med');
            const doseInput = document.getElementById('qf_dose');
            const schedInput = document.getElementById('qf_schedule');
            const durInput = document.getElementById('qf_duration');
            const activeTextarea = document.getElementById('medications');
            const stagedTextarea = document.getElementById('staged_removals');
            const listEl = document.getElementById('activeMedList');
            const stagedListEl = document.getElementById('stagedRemovalsList');
            const countBadge = document.getElementById('activeMedCountBadge');

            if (!activeTextarea || !stagedTextarea || !listEl || !stagedListEl) return;

            let uniqueSeq = <?= count($activeMedLines) ?> + 10;

            function syncState() {
                const rows = Array.from(listEl.querySelectorAll('.med-row'));
                const activeTexts = rows.map(function (r, idx) {
                    const numEl = r.querySelector('.med-num');
                    if (numEl) numEl.textContent = (idx + 1) + '.';
                    return r.dataset.medText || '';
                }).filter(Boolean);

                activeTextarea.value = activeTexts.join('\n');

                if (countBadge) {
                    countBadge.textContent = activeTexts.length + ' active item(s)';
                }

                if (rows.length === 0 && !document.getElementById('emptyMedPlaceholder')) {
                    const ph = document.createElement('li');
                    ph.className = 'list-group-item text-muted small';
                    ph.id = 'emptyMedPlaceholder';
                    ph.textContent = 'No active prescriptions recorded for this patient yet.';
                    listEl.appendChild(ph);
                }

                const stagedItems = Array.from(stagedListEl.querySelectorAll('.staged-removal-item'))
                    .map(function (li) { return li.dataset.medText || ''; })
                    .filter(Boolean);
                stagedTextarea.value = stagedItems.join('\n');
            }

            function createActiveRow(lineText) {
                const emptyPh = document.getElementById('emptyMedPlaceholder');
                if (emptyPh) emptyPh.remove();

                const idNum = uniqueSeq++;
                const li = document.createElement('li');
                li.className = 'list-group-item d-flex justify-content-between align-items-center gap-3 med-row';
                li.dataset.medText = lineText;

                const span = document.createElement('span');
                span.className = 'med-text';

                const numStrong = document.createElement('strong');
                numStrong.className = 'med-num';
                numStrong.textContent = '1.';

                const labelSpan = document.createElement('span');
                labelSpan.className = 'med-label';
                labelSpan.textContent = ' ' + lineText;

                span.appendChild(numStrong);
                span.appendChild(labelSpan);

                const checkWrap = document.createElement('div');
                checkWrap.className = 'form-check mb-0';

                const cb = document.createElement('input');
                cb.className = 'form-check-input remove-med-cb';
                cb.type = 'checkbox';
                cb.id = 'rm_med_' + idNum;

                const lbl = document.createElement('label');
                lbl.className = 'form-check-label small text-danger fw-semibold';
                lbl.htmlFor = cb.id;
                lbl.textContent = 'Remove';

                checkWrap.appendChild(cb);
                checkWrap.appendChild(lbl);
                li.appendChild(span);
                li.appendChild(checkWrap);
                listEl.appendChild(li);

                syncState();
            }

            function moveToStagedRemovals(lineText) {
                const emptyNote = document.getElementById('emptyPrevRxNote');
                if (emptyNote) emptyNote.classList.add('d-none');

                const li = document.createElement('li');
                li.className = 'list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2 staged-removal-item bg-warning-subtle';
                li.dataset.medText = lineText;

                const left = document.createElement('div');
                const medName = document.createElement('span');
                medName.className = 'fw-semibold';
                medName.textContent = lineText;

                const badge = document.createElement('span');
                badge.className = 'badge bg-warning text-dark ms-2';
                badge.textContent = 'Pending Removal';

                left.appendChild(medName);
                left.appendChild(badge);

                const putBackBtn = document.createElement('button');
                putBackBtn.type = 'button';
                putBackBtn.className = 'btn btn-sm btn-outline-success put-back-btn';
                putBackBtn.textContent = 'Put Back';

                putBackBtn.addEventListener('click', function () {
                    li.remove();
                    createActiveRow(lineText);
                    if (stagedListEl.querySelectorAll('.staged-removal-item').length === 0 && emptyNote) {
                        emptyNote.classList.remove('d-none');
                    }
                    syncState();
                });

                li.appendChild(left);
                li.appendChild(putBackBtn);
                stagedListEl.appendChild(li);
                syncState();
            }

            listEl.addEventListener('change', function (e) {
                const target = e.target;
                if (target && target.classList.contains('remove-med-cb') && target.checked) {
                    const row = target.closest('.med-row');
                    if (!row) return;
                    const lineText = row.dataset.medText || '';
                    row.remove();
                    if (lineText !== '') {
                        moveToStagedRemovals(lineText);
                    }
                    syncState();
                }
            });

            if (addBtn && medInput) {
                addBtn.addEventListener('click', function () {
                    const dx = dxInput ? dxInput.value.trim() : '';
                    const med = medInput.value.trim();
                    const dose = doseInput ? doseInput.value.trim() : '';
                    const sched = schedInput ? schedInput.value.trim() : '';
                    const dur = durInput ? durInput.value.trim() : '';

                    if (!med) {
                        medInput.focus();
                        return;
                    }

                    const parts = [med];
                    if (dose) parts.push(dose);
                    if (sched) parts.push(sched);
                    if (dur) parts.push(dur);

                    let line = parts.join(' — ');
                    if (dx) {
                        line = '[' + dx + '] ' + line;
                    }

                    createActiveRow(line);

                    medInput.value = '';
                    if (doseInput) doseInput.value = '';
                    if (schedInput) schedInput.selectedIndex = 0;
                    if (durInput) durInput.value = '';
                    medInput.focus();
                });
            }

            syncState();
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php dg_render_modal(); ?>
</body>
</html>