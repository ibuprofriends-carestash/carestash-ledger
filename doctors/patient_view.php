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
require_once __DIR__ . '/includes/prescription_fields.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$doctorUserId = (int)$_SESSION['USERID'];
$doctorName = (string)($_SESSION['USERNAME'] ?? 'Doctor');
$doctorLabel = preg_match('/^Dr\.?\s+/i', $doctorName) ? $doctorName : 'Dr. ' . $doctorName;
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
    $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Doctor assignment table is missing.'];
    header('Location: patients.php');
    exit();
}
$patient = $pStmt->fetch(PDO::FETCH_ASSOC);

if (!$patient) {
    $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Patient record not found or not assigned to you.'];
    header('Location: patients.php');
    exit();
}

/**
 * Fetches visits for a patient in chronological order, computes each visit's
 * 1-based ordinal number per doctor, and returns them newest-first.
 */
function getNumberedPatientVisits(PDO $pdo, int $patientId): array
{
    $stmt = $pdo->prepare("
        SELECT id, doctor_user_id, visit_date, chief_complaint, diagnosis, medications_prescribed, clinical_notes, doctor_name, created_at
        FROM patient_visits
        WHERE patient_id = ?
        ORDER BY visit_date ASC, id ASC
    ");
    $stmt->execute([$patientId]);
    $rawVisits = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $doctorCounters = [];
    $numbered = [];
    foreach ($rawVisits as $v) {
        $docKey = !empty($v['doctor_user_id'])
            ? 'uid:' . (int)$v['doctor_user_id']
            : 'name:' . strtolower(trim((string)($v['doctor_name'] ?? 'unknown')));

        if (!isset($doctorCounters[$docKey])) {
            $doctorCounters[$docKey] = 0;
        }
        $doctorCounters[$docKey]++;
        $v['doctor_visit_number'] = $doctorCounters[$docKey];
        $numbered[] = $v;
    }

    return array_reverse($numbered);
}

header('Cache-Control: no-store');
$exportType = trim((string)($_GET['export'] ?? ''));

// Export Option 1: Download Single Patient CSV (.csv)
if ($exportType === 'csv') {
    $safeSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string)($patient['full_name'] ?? 'patient'));
    $safeSlug = trim((string)$safeSlug, '_') ?: 'patient';
    $filename = 'patient_' . (int)$patient['id'] . '_' . $safeSlug . '_' . date('Y-m-d') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    $sanitizeCell = static function ($val): string {
        $str = (string)$val;
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }
        return $str;
    };

    fputcsv($out, ['PATIENT RECORD SUMMARY']);
    fputcsv($out, [
        'Chart ID',
        'Full Name',
        'Date of Birth',
        'Gender',
        'Blood Type',
        'Known Allergies',
        'Contact Number',
        'Address',
        'Latest Visit Date',
        'Current Diagnosis',
        'Active Medications',
        'Doctor Name',
        'Record Status',
        'Last Activity',
        'Clinical Notes',
    ]);
    fputcsv($out, array_map($sanitizeCell, [
        (int)$patient['id'],
        $patient['full_name'] ?? '',
        $patient['date_of_birth'] ?? '',
        $patient['gender'] ?? '',
        $patient['blood_type'] ?? '',
        $patient['allergies'] ?? '',
        $patient['contact_number'] ?? '',
        $patient['address'] ?? '',
        $patient['admission_date'] ?? '',
        $patient['diagnosis'] ?? '',
        $patient['medications'] ?? '',
        $patient['doctor_name'] ?? '',
        $patient['record_status'] ?? 'Valid',
        $patient['updated_at'] ?? ($patient['created_at'] ?? ''),
        $patient['notes'] ?? '',
    ]));

    if ($hasVisitsTable) {
        fputcsv($out, []);
        fputcsv($out, ['LOGGED VISITS']);
        fputcsv($out, [
            'Visit # (With Doctor)',
            'Visit Date',
            'Chief Complaint',
            'Diagnosis',
            'Medications Prescribed',
            'Clinical Notes',
            'Doctor Name',
            'Logged At',
        ]);

        foreach (getNumberedPatientVisits($pdo, $patientId) as $v) {
            fputcsv($out, array_map($sanitizeCell, [
                'Visit #' . (int)$v['doctor_visit_number'],
                $v['visit_date'] ?? '',
                $v['chief_complaint'] ?? '',
                $v['diagnosis'] ?? '',
                $v['medications_prescribed'] ?? '',
                $v['clinical_notes'] ?? '',
                $v['doctor_name'] ?? '',
                $v['created_at'] ?? '',
            ]));
        }
    }

    fclose($out);
    exit();
}

// Export Option 2: Download Single Patient Table File (.html)
if ($exportType === 'report' || $exportType === 'html_table') {
    $visitRows = $hasVisitsTable ? getNumberedPatientVisits($pdo, $patientId) : [];

    $safeSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string)($patient['full_name'] ?? 'patient'));
    $safeSlug = trim((string)$safeSlug, '_') ?: 'patient';
    $filename = 'patient_' . (int)$patient['id'] . '_' . $safeSlug . '_table_' . date('Y-m-d') . '.html';

    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Patient Chart Table - <?= htmlspecialchars((string)$patient['full_name']) ?></title>
        <style>
            body { font-family: Arial, sans-serif; font-size: 12px; color: #1f2937; margin: 24px; }
            .report-header { border-bottom: 2px solid #198754; padding-bottom: 10px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: flex-end; }
            h1 { color: #198754; font-size: 18px; margin: 0 0 4px 0; }
            h2 { color: #198754; font-size: 13px; text-transform: uppercase; margin: 18px 0 8px 0; }
            .meta { color: #4b5563; font-size: 11px; }
            table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
            th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; vertical-align: top; }
            th { background-color: #f1f5f9; font-size: 11px; text-transform: uppercase; color: #334155; }
            .summary-table th { width: 18%; }
            .summary-table td { width: 32%; }
        </style>
    </head>
    <body>
        <div class="report-header">
            <div>
                <h1>CareStash Health — Patient Clinical Record</h1>
                <div class="meta">Patient: <strong><?= htmlspecialchars((string)$patient['full_name']) ?></strong> (Chart #<?= (int)$patient['id'] ?>)</div>
            </div>
            <div class="meta" style="text-align: right;">
                <div>Generated by: <strong><?= $displayName ?></strong></div>
                <div>Date: <?= htmlspecialchars(date('Y-m-d H:i:s')) ?></div>
            </div>
        </div>

        <h2>Patient Information &amp; Clinical Summary</h2>
        <table class="summary-table">
            <tbody>
                <tr>
                    <th>Full Name</th>
                    <td><?= htmlspecialchars((string)$patient['full_name']) ?></td>
                    <th>Record Status</th>
                    <td><?= htmlspecialchars((string)($patient['record_status'] ?? 'Valid')) ?></td>
                </tr>
                <tr>
                    <th>Date of Birth</th>
                    <td><?= htmlspecialchars((string)($patient['date_of_birth'] ?? 'N/A')) ?></td>
                    <th>Gender / Blood Type</th>
                    <td><?= htmlspecialchars((string)($patient['gender'] ?? 'N/A')) ?> / <?= htmlspecialchars((string)($patient['blood_type'] ?: 'Unknown')) ?></td>
                </tr>
                <tr>
                    <th>Contact Number</th>
                    <td><?= htmlspecialchars((string)($patient['contact_number'] ?: 'Not provided')) ?></td>
                    <th>Latest Visit Date</th>
                    <td><?= htmlspecialchars((string)($patient['admission_date'] ?: 'Not set')) ?></td>
                </tr>
                <tr>
                    <th>Address</th>
                    <td colspan="3"><?= htmlspecialchars((string)($patient['address'] ?: 'Not provided')) ?></td>
                </tr>
                <tr>
                    <th>Known Allergies</th>
                    <td colspan="3"><?= htmlspecialchars((string)($patient['allergies'] ?: 'None')) ?></td>
                </tr>
                <tr>
                    <th>Current Diagnosis</th>
                    <td colspan="3"><?= nl2br(htmlspecialchars((string)($patient['diagnosis'] ?: 'None recorded'))) ?></td>
                </tr>
                <tr>
                    <th>Active Medications</th>
                    <td colspan="3"><?= nl2br(htmlspecialchars((string)($patient['medications'] ?: 'None recorded'))) ?></td>
                </tr>
                <tr>
                    <th>Clinical Notes</th>
                    <td colspan="3"><?= nl2br(htmlspecialchars((string)($patient['notes'] ?: 'None recorded'))) ?></td>
                </tr>
            </tbody>
        </table>

        <h2>Visit History</h2>
        <table>
            <thead>
                <tr>
                    <th>Visit #</th>
                    <th>Visit Date</th>
                    <th>Chief Complaint</th>
                    <th>Diagnosis</th>
                    <th>Medications Prescribed</th>
                    <th>Clinical Notes</th>
                    <th>Physician</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($visitRows)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 14px; color: #64748b;">
                            No separate visit entries logged yet.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($visitRows as $v): ?>
                        <tr>
                            <td>Visit #<?= (int)$v['doctor_visit_number'] ?></td>
                            <td><?= htmlspecialchars((string)($v['visit_date'] ?? '')) ?></td>
                            <td><?= nl2br(htmlspecialchars((string)($v['chief_complaint'] ?? ''))) ?></td>
                            <td><?= htmlspecialchars((string)($v['diagnosis'] ?? '')) ?></td>
                            <td><?= nl2br(htmlspecialchars((string)($v['medications_prescribed'] ?: 'None'))) ?></td>
                            <td><?= nl2br(htmlspecialchars((string)($v['clinical_notes'] ?: 'None'))) ?></td>
                            <td><?= htmlspecialchars((string)($v['doctor_name'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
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

function parsePrescriptionRow(string $rawLine, string $fallbackLabel = ''): array
{
    $line = trim($rawLine);
    $label = trim($fallbackLabel);

    if (preg_match('/^\[([^\]]+)\]\s*(.+)$/', $line, $m)) {
        $label = trim($m[1]);
        $line = trim($m[2]);
    }

    $parts = preg_split('/\s*(?:—|–|\s-\s)\s*/u', $line) ?: [$line];
    $parts = array_values(array_map('trim', $parts));

    return [
        'label'      => $label !== '' ? $label : 'General',
        'medication' => $parts[0] ?? '',
        'dosage'     => $parts[1] ?? '—',
        'intervals'  => $parts[2] ?? '—',
        'duration'   => $parts[3] ?? '—',
        'raw'        => trim($rawLine),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Session expired. Reload and try again.'];
        header('Location: patient_view.php?id=' . $patientId);
        exit();
    }

    if ($action === 'log_visit') {
        if (!$hasVisitsTable) {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Patient visits table is missing. No visit was saved.'];
            header('Location: patient_view.php?id=' . $patientId);
            exit();
        }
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
        try {
            $visitMeds = csRxFromPost($_POST, $visitDiagnosis);
        } catch (InvalidArgumentException $e) {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => $e->getMessage()];
            header('Location: patient_view.php?id=' . $patientId);
            exit();
        }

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
            $lock = $pdo->prepare("SELECT p.* FROM patients p INNER JOIN patient_doctors pd ON pd.patient_id = p.id WHERE p.id = ? AND pd.doctor_user_id = ? AND p.record_status = 'Valid' FOR UPDATE");
            $lock->execute([$patientId, $doctorUserId]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$current) {
                throw new RuntimeException('Patient record is no longer available.');
            }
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

            $existingMeds = trim((string)($current['medications'] ?? ''));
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
                WHERE id = ? AND record_status = 'Valid'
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
            if ($pdo->inTransaction()) $pdo->rollBack();
            dg_unlock_all($pdo);
            error_log($e->getMessage());
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Unable to save visit. No changes were committed.'];
            header('Location: patient_view.php?id=' . $patientId);
            exit();
        }

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM patient_visits WHERE patient_id = ? AND doctor_user_id = ?");
        $countStmt->execute([$patientId, $doctorUserId]);
        $visitOrdinal = max(1, (int)$countStmt->fetchColumn());

        $_SESSION['flash'] = [
            'type'    => 'success',
            'message' => 'Visit #' . $visitOrdinal . ' logged for ' . $patient['full_name'] . ' on ' . $visitDate . ' (' . $visitDiagnosis . ').',
        ];
        header('Location: patient_view.php?id=' . $patientId);
        exit();
    }

    if ($action === 'save_prescription') {
        if (($patient['record_status'] ?? 'Valid') !== 'Valid') {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Cannot update prescriptions for an Invalid record.'];
            header('Location: patient_view.php?id=' . $patientId);
            exit();
        }

        $version = $_POST['rx_version'] ?? '';
        if (!is_string($version) || !hash_equals(hash('sha256', (string)($patient['medications'] ?? '') . json_encode([$patient['diagnosis'] ?? '', $patient['allergies'] ?? ''])), $version)) {
            $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Prescription chart changed. Please review and save again.'];
            header('Location: patient_view.php?id=' . $patientId);
            exit();
        }
        $diagnosis = trim((string)($_POST['diagnosis'] ?? ''));
        $allergies = trim((string)($_POST['allergies'] ?? ''));
        $activeLines = normalizeMedicationLines((string)($_POST['medications'] ?? ''));
        // Preserve incomplete legacy entries, but require complete details for every new entry.
        $oldLines = normalizeMedicationLines((string)($patient['medications'] ?? ''));
        $remainingOld = $oldLines;
        foreach ($activeLines as $line) {
            $oldIndex = array_search($line, $remainingOld, true);
            if ($oldIndex !== false) {
                unset($remainingOld[$oldIndex]);
            } elseif (!csRxCompleteLine($line)) {
                $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Every new prescription needs medication, dosage, interval and duration.'];
                header('Location: patient_view.php?id=' . $patientId);
                exit();
            }
        }
        $stagedRemovals = array_values(array_diff(normalizeMedicationLines((string)($patient['medications'] ?? '')), $activeLines));
        $finalMeds = implode("\n", $activeLines);

        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare("SELECT p.* FROM patients p INNER JOIN patient_doctors pd ON pd.patient_id = p.id WHERE p.id = ? AND pd.doctor_user_id = ? AND p.record_status = 'Valid' FOR UPDATE");
            $lock->execute([$patientId, $doctorUserId]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$current) {
                throw new RuntimeException('Patient record is no longer available.');
            }
            if (!hash_equals(hash('sha256', (string)($current['medications'] ?? '') . json_encode([$current['diagnosis'] ?? '', $current['allergies'] ?? ''])), $version)) {
                throw new RuntimeException('Prescription list changed. Reload before saving.');
            }
            $upd = $pdo->prepare("
                UPDATE patients
                SET diagnosis = ?, allergies = ?, medications = ?, doctor_name = ?
                WHERE id = ? AND record_status = 'Valid'
            ");
            $upd->execute([$diagnosis, $allergies, $finalMeds, $doctorLabel, $patientId]);


            if ($hasHistoryTable) {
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
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($e->getMessage());
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Unable to save prescriptions. Reload and review the chart.'];
            header('Location: patient_view.php?id=' . $patientId);
            exit();
        }

        $msg = 'Prescription profile updated for ' . $patient['full_name'] . ' at ' . date('Y-m-d H:i:s') . '.';
        if (!empty($stagedRemovals)) {
            $msg .= ' Moved to Previous Prescriptions: ' . implode(', ', $stagedRemovals) . '.';
        }

        $_SESSION['flash'] = ['type' => 'success', 'message' => $msg];
        header('Location: patient_view.php?id=' . $patientId);
        exit();
    }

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

$historyEntries = [];

if ($hasVisitsTable) {
    foreach (getNumberedPatientVisits($pdo, $patientId) as $vr) {
        $historyEntries[] = [
            'label'       => 'Visit #' . (int)$vr['doctor_visit_number'],
            'is_latest'   => false,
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

// Only show the master chart fallback when no separate `patient_visits` rows exist yet
// (avoids showing a duplicate card alongside Visit #1).
if (empty($historyEntries)) {
    $historyEntries[] = [
        'label'       => 'Initial Intake Chart',
        'is_latest'   => true,
        'date'        => (string)($patient['admission_date'] ?: substr((string)$patient['created_at'], 0, 10)),
        'complaint'   => $baselineComplaint !== '' ? $baselineComplaint : 'Not separately listed in notes',
        'diagnosis'   => (string)($patient['diagnosis'] ?: 'None recorded'),
        'notes'       => $baselineClinical,
        'medications' => (string)($patient['medications'] ?? ''),
        'doctor'      => (string)($patient['doctor_name'] ?: 'N/A'),
        'status'      => (string)($patient['record_status'] ?? 'Valid'),
    ];
} else {
    $historyEntries[0]['is_latest'] = true;
}

$isInvalid = (($patient['record_status'] ?? 'Valid') === 'Invalid');
$rawAllergies = trim((string)($patient['allergies'] ?? ''));
$hasRealAllergies = ($rawAllergies !== '' && strcasecmp($rawAllergies, 'None') !== 0 && strcasecmp($rawAllergies, 'N/A') !== 0);
$activeMedLines = normalizeMedicationLines((string)($patient['medications'] ?? ''));
$fallbackLabel = trim((string)($patient['diagnosis'] ?? ''));
$parsedActiveMeds = array_map(static fn(string $l) => parsePrescriptionRow($l, $fallbackLabel), $activeMedLines);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars((string)$patient['full_name']) ?> - Patient Chart</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/medical.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/doctor-portal.css">
    <link rel="stylesheet" href="../assets/css/portal-unified.css">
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
<body class="doctor-portal">
<?php require __DIR__ . '/includes/sidebar.php'; ?>
<main class="doctor-workspace">
    <header class="doctor-topbar">Workspace / Patient Chart</header>
    <div class="doctor-content">

    <div class="container pb-5">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <a href="patients.php" class="btn btn-sm btn-outline-secondary mb-2">&larr; Back to Patient List</a>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h1 class="h3 text-success mb-0"><?= htmlspecialchars((string)$patient['full_name']) ?></h1>
                    <span class="badge <?= $isInvalid ? 'bg-danger' : 'bg-success' ?>">
                        <?= $isInvalid ? 'Invalid' : 'Valid' ?>
                    </span>
                    <span class="badge bg-light text-dark border">Chart #<?= (int)$patient['id'] ?></span>
                </div>
                <div class="small text-muted mt-1">
                    Last Activity: <?= htmlspecialchars((string)($patient['updated_at'] ?? ($patient['created_at'] ?? 'N/A'))) ?>
                </div>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <?php if (!$isInvalid && $role === 'doctor'): ?>
                    <a class="btn btn-sm btn-outline-success" href="documents.php?create=1&amp;patient=<?= (int)$patient['id'] ?>">
                        Add Medical Document
                    </a>
                <?php endif; ?>
                <div class="btn-group">
                    <button type="button" class="btn btn-sm btn-outline-success dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        Export Patient Record
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end small">
                        <li>
                            <a class="dropdown-item" href="patient_view.php?id=<?= (int)$patient['id'] ?>&amp;export=csv">
                                Save CSV File (.csv)
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="patient_view.php?id=<?= (int)$patient['id'] ?>&amp;export=report">
                                Save Table File (.html)
                            </a>
                        </li>
                    </ul>
                </div>

                <?php if (!$isInvalid): ?>
                    <button type="button" class="btn btn-sm btn-success" data-bs-toggle="collapse" data-bs-target="#newVisitPanel">
                        + Log New Visit
                    </button>
                    <form method="POST" action="patient_view.php?id=<?= (int)$patient['id'] ?>" class="d-inline"
                          onsubmit="return confirm('Mark patient chart #<?= (int)$patient['id'] ?> as Invalid?');">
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
                                <div class="col-12"><?php csRenderRxFields(); ?></div>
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
                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                            <span class="chev small text-muted">&#9654;</span>
                                            <span class="fw-semibold"><?= htmlspecialchars($entry['label']) ?></span>
                                            <span class="text-muted small">&middot; <?= htmlspecialchars($entry['date']) ?></span>
                                            <span class="badge bg-light text-dark border"><?= htmlspecialchars($entry['diagnosis']) ?></span>
                                            <?php if (!empty($entry['is_latest'])): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">Latest Visit</span>
                                            <?php endif; ?>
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

        <!-- Prescriptions Management Section (Structured Table) -->
        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <div>
                        <h2 class="h5 text-success mb-0">Prescriptions</h2>
                        <p class="text-muted small mb-0">Tick Remove to move a medication to Previous Prescriptions in real time; click Put Back anytime before saving.</p>
                    </div>
                    <span class="badge bg-light text-dark border" id="activeMedCountBadge"><?= count($parsedActiveMeds) ?> <?= $isInvalid ? 'archived' : 'active' ?> item(s)</span>
                </div>

                <?php if ($isInvalid): ?>
                    <div class="table-responsive mb-4">
                        <table class="table table-hover align-middle small mb-0">
                            <thead class="table-light text-uppercase text-muted">
                                <tr>
                                    <th>#</th>
                                    <th>Label / Diagnosis</th>
                                    <th>Medication</th>
                                    <th>Dosage</th>
                                    <th>Intervals</th>
                                    <th>Duration</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($parsedActiveMeds)): ?>
                                    <tr>
                                        <td colspan="6" class="text-muted text-center py-3">No archived prescriptions recorded.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($parsedActiveMeds as $i => $rx): ?>
                                        <tr>
                                            <td class="text-muted"><?= $i + 1 ?></td>
                                            <td>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                    <?= htmlspecialchars($rx['label']) ?>
                                                </span>
                                            </td>
                                            <td class="fw-semibold"><?= htmlspecialchars($rx['medication']) ?></td>
                                            <td><?= htmlspecialchars($rx['dosage']) ?></td>
                                            <td><?= htmlspecialchars($rx['intervals']) ?></td>
                                            <td><?= htmlspecialchars($rx['duration']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <form method="POST" action="patient_view.php?id=<?= (int)$patient['id'] ?>" id="rxForm">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="save_prescription">
                        <input type="hidden" name="rx_version" value="<?= hash('sha256', (string)($patient['medications'] ?? '') . json_encode([$patient['diagnosis'] ?? '', $patient['allergies'] ?? ''])) ?>">
                        <textarea name="medications" id="medications" class="d-none"><?= htmlspecialchars(implode("\n", $activeMedLines)) ?></textarea>
                        <textarea name="staged_removals" id="staged_removals" class="d-none"></textarea>

                        <div class="table-responsive mb-4">
                            <table class="table table-hover align-middle small mb-0">
                                <thead class="table-light text-uppercase text-muted">
                                    <tr>
                                        <th>#</th>
                                        <th>Label / Diagnosis</th>
                                        <th>Medication</th>
                                        <th>Dosage</th>
                                        <th>Intervals</th>
                                        <th>Duration</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody id="activeMedList">
                                    <?php foreach ($parsedActiveMeds as $i => $rx): ?>
                                        <tr class="med-row" data-med-text="<?= htmlspecialchars($rx['raw'], ENT_QUOTES) ?>">
                                            <td class="text-muted med-num"><?= $i + 1 ?></td>
                                            <td>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                    <?= htmlspecialchars($rx['label']) ?>
                                                </span>
                                            </td>
                                            <td class="fw-semibold"><?= htmlspecialchars($rx['medication']) ?></td>
                                            <td><?= htmlspecialchars($rx['dosage']) ?></td>
                                            <td><?= htmlspecialchars($rx['intervals']) ?></td>
                                            <td><?= htmlspecialchars($rx['duration']) ?></td>
                                            <td class="text-end">
                                                <div class="form-check form-check-inline mb-0">
                                                    <input class="form-check-input remove-med-cb"
                                                           type="checkbox"
                                                           id="rm_med_<?= $i ?>">
                                                    <label class="form-check-label small text-danger fw-semibold" for="rm_med_<?= $i ?>">
                                                        Remove
                                                    </label>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($parsedActiveMeds)): ?>
                                        <tr id="emptyMedPlaceholder">
                                            <td colspan="7" class="text-muted text-center py-3">
                                                No active prescriptions recorded for this patient yet.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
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
                                    <input id="qf_med" type="text" class="form-control form-control-sm" placeholder="Medication name">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small mb-1" for="qf_dose">Dosage</label>
                                    <input id="qf_dose" type="text" class="form-control form-control-sm" placeholder="Prescribed dose">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small mb-1" for="qf_schedule">Intervals / Schedule</label>
                                    <input id="qf_schedule" type="text" class="form-control form-control-sm" placeholder="Prescribed interval">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-1" for="qf_duration">Duration</label>
                                    <input id="qf_duration" type="text" class="form-control form-control-sm" placeholder="Prescribed duration">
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
                                    <?= !empty($prev['removed_at']) ? ' &middot; ' . htmlspecialchars($prev['removed_at']) : '' ?>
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

            let uniqueSeq = <?= count($parsedActiveMeds) ?> + 10;

            function parseRxLine(rawLine) {
                let line = (rawLine || '').trim();
                let label = (dxInput && dxInput.value.trim()) ? dxInput.value.trim() : 'General';
                const bracketMatch = line.match(/^\[([^\]]+)\]\s*(.+)$/);
                if (bracketMatch) {
                    label = bracketMatch[1].trim();
                    line = bracketMatch[2].trim();
                }
                const parts = line.split(/\s*(?:—|–|\s-\s)\s*/).map(function (p) { return p.trim(); });
                return {
                    label: label || 'General',
                    medication: parts[0] || '',
                    dosage: parts[1] || '—',
                    intervals: parts[2] || '—',
                    duration: parts[3] || '—'
                };
            }

            function syncState() {
                const rows = Array.from(listEl.querySelectorAll('.med-row'));
                const activeTexts = rows.map(function (r, idx) {
                    const numEl = r.querySelector('.med-num');
                    if (numEl) numEl.textContent = String(idx + 1);
                    return r.dataset.medText || '';
                }).filter(Boolean);

                activeTextarea.value = activeTexts.join('\n');

                if (countBadge) {
                    countBadge.textContent = activeTexts.length + ' active item(s)';
                }

                if (rows.length === 0 && !document.getElementById('emptyMedPlaceholder')) {
                    const tr = document.createElement('tr');
                    tr.id = 'emptyMedPlaceholder';
                    const td = document.createElement('td');
                    td.colSpan = 7;
                    td.className = 'text-muted text-center py-3';
                    td.textContent = 'No active prescriptions recorded for this patient yet.';
                    tr.appendChild(td);
                    listEl.appendChild(tr);
                }

                const stagedItems = Array.from(stagedListEl.querySelectorAll('.staged-removal-item'))
                    .map(function (li) { return li.dataset.medText || ''; })
                    .filter(Boolean);
                stagedTextarea.value = stagedItems.join('\n');
            }

            function createActiveRow(lineText) {
                const emptyPh = document.getElementById('emptyMedPlaceholder');
                if (emptyPh) emptyPh.remove();

                const parsed = parseRxLine(lineText);
                const idNum = uniqueSeq++;

                const tr = document.createElement('tr');
                tr.className = 'med-row';
                tr.dataset.medText = lineText;

                const tdNum = document.createElement('td');
                tdNum.className = 'text-muted med-num';
                tdNum.textContent = '1';

                const tdLabel = document.createElement('td');
                const badge = document.createElement('span');
                badge.className = 'badge bg-success-subtle text-success border border-success-subtle';
                badge.textContent = parsed.label;
                tdLabel.appendChild(badge);

                const tdMed = document.createElement('td');
                tdMed.className = 'fw-semibold';
                tdMed.textContent = parsed.medication;

                const tdDose = document.createElement('td');
                tdDose.textContent = parsed.dosage;

                const tdIntervals = document.createElement('td');
                tdIntervals.textContent = parsed.intervals;

                const tdDuration = document.createElement('td');
                tdDuration.textContent = parsed.duration;

                const tdAction = document.createElement('td');
                tdAction.className = 'text-end';

                const checkWrap = document.createElement('div');
                checkWrap.className = 'form-check form-check-inline mb-0';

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
                tdAction.appendChild(checkWrap);

                tr.appendChild(tdNum);
                tr.appendChild(tdLabel);
                tr.appendChild(tdMed);
                tr.appendChild(tdDose);
                tr.appendChild(tdIntervals);
                tr.appendChild(tdDuration);
                tr.appendChild(tdAction);

                listEl.appendChild(tr);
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

                    if (!med || !dose || !sched || !dur) {
                        alert('Complete all four prescription fields before adding.');
                        medInput.focus();
                        return;
                    }

                    if ([med, dose, sched, dur].some(v => v === '-' || /[—–]|\s-\s/.test(v))) {
                        alert('Do not use dash separators inside prescription fields.');
                        return;
                    }
                    const parts = [
                        med,
                        dose || '—',
                        sched || '—',
                        dur || '—'
                    ];

                    let line = parts.join(' — ');
                    if (dx) {
                        line = '[' + dx.replace(/[\[\]\r\n]+/g, ' ') + '] ' + line;
                    }

                    createActiveRow(line);

                    medInput.value = '';
                    if (doseInput) doseInput.value = '';
                    if (schedInput) schedInput.value = '';
                    if (durInput) durInput.value = '';
                    medInput.focus();
                });
            }

            syncState();
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php dg_render_modal(); ?>
    </div>
</main>
</body>
</html>