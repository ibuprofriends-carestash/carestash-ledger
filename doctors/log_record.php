<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Manila');

$systemDate = date('Y-m-d');

$role = strtolower(
    trim((string)($_SESSION['ROLE'] ?? ''))
);

if (
    !isset($_SESSION['USERID']) ||
    ($role !== 'doctor' && $role !== 'admin')
) {
    header('Location: ../index.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/duplicate_guard.php';
require_once __DIR__ . '/includes/prescription_fields.php';
require_once __DIR__ . '/../includes/patient_link.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$doctorUserId = (int)$_SESSION['USERID'];
$doctorUsername = (string)($_SESSION['USERNAME'] ?? 'Doctor');
$doctorLabel = preg_match('/^Dr\.?\s+/i', $doctorUsername) ? $doctorUsername : 'Dr. ' . $doctorUsername;
$displayName = ucwords(strtolower(htmlspecialchars($doctorUsername)));

$hasJunction = carestashTableExists($pdo, 'patient_doctors');
$hasVisitsTable = carestashTableExists($pdo, 'patient_visits');
$hasHistoryTable = carestashTableExists($pdo, 'patient_history');
$hasAccounts = carestashTableExists($pdo, 'patient_accounts');
$hasUsersTable = carestashTableExists($pdo, 'users');

// Remove any zero-visit accidental links in `patient_doctors` for this doctor
if ($hasJunction && $hasVisitsTable) {
    $cleanupOrphans = $pdo->prepare("
        DELETE pd
        FROM patient_doctors pd
        INNER JOIN patients p ON p.id = pd.patient_id
        WHERE pd.doctor_user_id = ?
          AND NOT EXISTS (
              SELECT 1
              FROM patient_visits pv
              WHERE pv.patient_id = pd.patient_id
                AND pv.doctor_user_id = pd.doctor_user_id
          )
          AND LOWER(TRIM(COALESCE(p.doctor_name, ''))) NOT IN (
              LOWER(TRIM(?)),
              LOWER(TRIM(?))
          )
    ");
    $cleanupOrphans->execute([$doctorUserId, $doctorUsername, $doctorLabel]);
}

header('Cache-Control: no-store');
$postAction = trim((string)($_POST['action'] ?? ''));
$mode = ($_GET['mode'] ?? '') === 'new' || ($_SERVER['REQUEST_METHOD'] === 'POST' && $postAction !== 'log_visit') ? 'new' : 'existing';
$search = trim((string)($_GET['search'] ?? ''));
$selectedId = max(0, (int)($_GET['patient_id'] ?? ($_POST['patient_id'] ?? 0)));
$selectedUserId = max(0, (int)($_GET['user_id'] ?? ($_POST['selected_user_id'] ?? 0)));
$targetSelection = trim((string)($_GET['target'] ?? ''));

if ($targetSelection !== '') {
    if (str_starts_with($targetSelection, 'patient:')) {
        $selectedId = max(0, (int)substr($targetSelection, 8));
        $selectedUserId = 0;
    } elseif (str_starts_with($targetSelection, 'user:')) {
        $selectedUserId = max(0, (int)substr($targetSelection, 5));
        $selectedId = 0;
    }
}

$errors = [];
if (!$hasJunction) {
    $errors[] = 'Doctor assignment configuration is unavailable. Please contact your system administrator.';
}

$searchResults = [];
$selectedPatient = null;
$selectedUserAccount = null;

$hasUserFullName = carestashColumnExists($pdo, 'users', 'full_name');
$hasUserEmail = carestashColumnExists($pdo, 'users', 'email');
$hasUserStatus = carestashColumnExists($pdo, 'users', 'status');
$hasUserContact = carestashColumnExists($pdo, 'users', 'contact_number');

if ($mode === 'existing' && $hasJunction) {
    $linkExpr = $hasAccounts
        ? "EXISTS (SELECT 1 FROM patient_accounts pa INNER JOIN users u ON u.id = pa.user_id WHERE pa.patient_id = p.id"
          . ($hasUserStatus ? " AND LOWER(TRIM(COALESCE(u.status, 'active'))) = 'active'" : '')
          . " AND LOWER(TRIM(u.role)) IN ('user','patient'))"
        : '0';

    $assignedExpr = "EXISTS (SELECT 1 FROM patient_doctors pd WHERE pd.patient_id = p.id AND pd.doctor_user_id = ?)";

    // Base query used both when searching and when loading a selected patient
    $base = "SELECT p.id, p.full_name, p.date_of_birth, p.allergies, {$linkExpr} AS account_linked, {$assignedExpr} AS is_assigned
             FROM patients p
             WHERE p.record_status = 'Valid'";

    // Only populate $searchResults when a search query is actually submitted
    if ($search !== '') {
        $lowerLike = '%' . mb_strtolower($search, 'UTF-8') . '%';

        // 1. Search valid patient records in `patients` (read-only: does NOT assign on view/select)
        $pSql = $base . " AND (LOWER(p.full_name) LIKE ? OR CAST(p.id AS CHAR) LIKE ?)
                  ORDER BY is_assigned DESC, p.full_name ASC, p.id DESC
                  LIMIT 100";
        $stmt = $pdo->prepare($pSql);
        $stmt->execute([$doctorUserId, $lowerLike, $lowerLike]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $pRow) {
            $searchResults[] = [
                'target'         => 'patient:' . (int)$pRow['id'],
                'kind'           => 'patient',
                'id'             => (int)$pRow['id'],
                'full_name'      => (string)$pRow['full_name'],
                'date_of_birth'  => (string)($pRow['date_of_birth'] ?? ''),
                'account_linked' => !empty($pRow['account_linked']),
                'is_assigned'    => !empty($pRow['is_assigned']),
            ];
        }

        // 2. Search registered patient accounts in `users` without a valid chart yet
        if ($hasUsersTable) {
            $uNameExpr = $hasUserFullName ? "COALESCE(NULLIF(TRIM(u.full_name), ''), u.username)" : "u.username";
            $uEmailExpr = $hasUserEmail ? "u.email" : "''";
            $uWhere = ["LOWER(TRIM(u.role)) IN ('user','patient')"];
            if ($hasUserStatus) {
                $uWhere[] = "LOWER(TRIM(COALESCE(u.status, 'active'))) = 'active'";
            }
            if ($hasAccounts) {
                $uWhere[] = "NOT EXISTS (SELECT 1 FROM patient_accounts pa INNER JOIN patients p2 ON p2.id = pa.patient_id WHERE pa.user_id = u.id AND p2.record_status = 'Valid')";
            }

            $uSearchParts = ["LOWER(u.username) LIKE ?", "CAST(u.id AS CHAR) LIKE ?"];
            $uParams = [$lowerLike, $lowerLike];
            if ($hasUserFullName) {
                $uSearchParts[] = "LOWER(COALESCE(u.full_name, '')) LIKE ?";
                $uParams[] = $lowerLike;
            }
            if ($hasUserEmail) {
                $uSearchParts[] = "LOWER(COALESCE(u.email, '')) LIKE ?";
                $uParams[] = $lowerLike;
            }
            $uWhere[] = '(' . implode(' OR ', $uSearchParts) . ')';

            $uSql = "SELECT u.id, u.username, {$uNameExpr} AS display_name, {$uEmailExpr} AS user_email
                     FROM users u
                     WHERE " . implode(' AND ', $uWhere) . "
                     ORDER BY display_name ASC, u.id DESC
                     LIMIT 100";
            $uStmt = $pdo->prepare($uSql);
            $uStmt->execute($uParams);
            foreach ($uStmt->fetchAll(PDO::FETCH_ASSOC) as $uRow) {
                $searchResults[] = [
                    'target'         => 'user:' . (int)$uRow['id'],
                    'kind'           => 'user',
                    'id'             => (int)$uRow['id'],
                    'username'       => (string)$uRow['username'],
                    'full_name'      => (string)$uRow['display_name'],
                    'email'          => (string)($uRow['user_email'] ?? ''),
                    'account_linked' => true,
                    'is_assigned'    => false,
                ];
            }
        }
    }

    if ($selectedId > 0) {
        $stmt = $pdo->prepare($base . ' AND p.id = ? LIMIT 1');
        $stmt->execute([$doctorUserId, $selectedId]);
        $selectedPatient = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } elseif ($selectedUserId > 0 && $hasUsersTable) {
        $uCols = ['id', 'username'];
        if ($hasUserFullName) {
            $uCols[] = 'full_name';
        }
        if ($hasUserEmail) {
            $uCols[] = 'email';
        }
        if ($hasUserContact) {
            $uCols[] = 'contact_number';
        }
        $uOne = $pdo->prepare("SELECT " . implode(', ', $uCols) . " FROM users WHERE id = ? AND LOWER(TRIM(role)) IN ('user','patient') LIMIT 1");
        $uOne->execute([$selectedUserId]);
        $selectedUserAccount = $uOne->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($selectedUserAccount) {
            $existingLinked = resolvePatientRecordForUser($pdo, $selectedUserId, (string)$selectedUserAccount['username']);
            if ($existingLinked && ($existingLinked['record_status'] ?? 'Valid') === 'Valid') {
                $selectedId = (int)$existingLinked['id'];
                $chkAssigned = $pdo->prepare("SELECT 1 FROM patient_doctors WHERE patient_id = ? AND doctor_user_id = ? LIMIT 1");
                $chkAssigned->execute([$selectedId, $doctorUserId]);
                $selectedPatient = $existingLinked;
                $selectedPatient['account_linked'] = 1;
                $selectedPatient['is_assigned'] = $chkAssigned->fetch() ? 1 : 0;
                $selectedUserAccount = null;
            } else {
                $mode = 'new';
            }
        }
    }
}

/**
 * Inserts only columns that actually exist in the target table and supplies
 * safe defaults for any NOT NULL column without a database default.
 */
function carestashInsertAvailableColumns(PDO $pdo, string $tableName, array $columnValueMap): int
{
    $columnsMeta = $pdo->query("SHOW COLUMNS FROM `{$tableName}`")->fetchAll(PDO::FETCH_ASSOC);
    $lookup = [];
    foreach ($columnValueMap as $k => $v) {
        $lookup[strtolower($k)] = $v;
    }

    $cols = [];
    $placeholders = [];
    $values = [];

    foreach ($columnsMeta as $meta) {
        $field = (string)$meta['Field'];
        $key = strtolower($field);
        $extra = strtolower((string)($meta['Extra'] ?? ''));

        if (strpos($extra, 'auto_increment') !== false) {
            continue;
        }

        if (array_key_exists($key, $lookup)) {
            $val = $lookup[$key];
            if ($val === null && strtoupper((string)$meta['Null']) === 'NO') {
                $val = '';
            }
            $cols[] = "`{$field}`";
            $placeholders[] = '?';
            $values[] = $val;
        } elseif (strtoupper((string)$meta['Null']) === 'NO' && $meta['Default'] === null) {
            $type = strtolower((string)$meta['Type']);
            if (preg_match('/int|decimal|float|double|numeric|bit|bool/', $type)) {
                $fallback = 0;
            } elseif (strpos($type, 'datetime') !== false || strpos($type, 'timestamp') !== false) {
                $fallback = date('Y-m-d H:i:s');
            } elseif (strpos($type, 'date') !== false) {
                $fallback = date('Y-m-d');
            } else {
                $fallback = '';
            }
            $cols[] = "`{$field}`";
            $placeholders[] = '?';
            $values[] = $fallback;
        }
    }

    if (empty($cols)) {
        throw new RuntimeException("No matching columns found for table {$tableName}.");
    }

    $sql = "INSERT INTO `{$tableName}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);
    return (int)$pdo->lastInsertId();
}

/**
 * Dynamically creates a patient user account in `users` (if no matching user exists)
 * and links it to `patient_accounts` so it appears in the Admin Users list.
 */
function carestashProvisionPatientUserAccount(
    PDO $pdo,
    int $patientId,
    string $fullName,
    string $email,
    string $contactNumber,
    string $dateOfBirth,
    bool $hasAccountsTable,
    bool $hasUsersTable
): array {
    if (!$hasUsersTable) {
        return ['created' => false, 'username' => '', 'temp_password' => ''];
    }

    $hasFullNameCol = carestashColumnExists($pdo, 'users', 'full_name');
    $hasEmailCol    = carestashColumnExists($pdo, 'users', 'email');
    $hasContactCol  = carestashColumnExists($pdo, 'users', 'contact_number');
    $hasStatusCol   = carestashColumnExists($pdo, 'users', 'status');

    // 1. Check if a patient user already exists by email or exact full_name/username
    $matchedUserId = 0;
    $matchedUsername = '';

    if ($email !== '' && $hasEmailCol) {
        $chkEmail = $pdo->prepare("SELECT id, username FROM users WHERE LOWER(TRIM(email)) = LOWER(TRIM(?)) LIMIT 1");
        $chkEmail->execute([$email]);
        if ($row = $chkEmail->fetch(PDO::FETCH_ASSOC)) {
            $matchedUserId = (int)$row['id'];
            $matchedUsername = (string)$row['username'];
        }
    }

    if ($matchedUserId === 0) {
        if ($hasFullNameCol) {
            $chkName = $pdo->prepare("
                SELECT id, username
                FROM users
                WHERE LOWER(TRIM(role)) IN ('user','patient')
                  AND (LOWER(TRIM(COALESCE(full_name, ''))) = LOWER(TRIM(?)) OR LOWER(TRIM(username)) = LOWER(TRIM(?)))
                LIMIT 1
            ");
            $chkName->execute([$fullName, $fullName]);
        } else {
            $chkName = $pdo->prepare("
                SELECT id, username
                FROM users
                WHERE LOWER(TRIM(role)) IN ('user','patient')
                  AND LOWER(TRIM(username)) = LOWER(TRIM(?))
                LIMIT 1
            ");
            $chkName->execute([$fullName]);
        }
        if ($row = $chkName->fetch(PDO::FETCH_ASSOC)) {
            $matchedUserId = (int)$row['id'];
            $matchedUsername = (string)$row['username'];
        }
    }

    $createdNewUser = false;
    $tempPassword = '';

    // 2. Dynamically create a new patient user account in `users` if none matched
    if ($matchedUserId === 0) {
        $baseSlug = strtolower((string)preg_replace('/[^a-zA-Z0-9]+/', '', $fullName));
        if ($baseSlug === '') {
            $baseSlug = 'patient';
        }
        $baseSlug = substr($baseSlug, 0, 18);

        $candidate = $baseSlug;
        $suffix = 1;
        $chkUser = $pdo->prepare("SELECT 1 FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1");
        while (true) {
            $chkUser->execute([$candidate]);
            if (!$chkUser->fetch()) {
                break;
            }
            $suffix++;
            $candidate = $baseSlug . $suffix;
        }

        $dobCompact = str_replace('-', '', $dateOfBirth);
        $tempPassword = $dobCompact !== '' ? ('Care' . $dobCompact) : ('Care' . random_int(100000, 999999));

        $userPayload = [
            'username' => $candidate,
            'password' => password_hash($tempPassword, PASSWORD_DEFAULT),
            'role'     => 'user',
        ];
        if ($hasFullNameCol) {
            $userPayload['full_name'] = $fullName;
        }
        if ($hasEmailCol) {
            $userPayload['email'] = $email !== '' ? $email : ($candidate . '@patient.carestash.local');
        }
        if ($hasContactCol) {
            $userPayload['contact_number'] = $contactNumber;
        }
        if ($hasStatusCol) {
            $userPayload['status'] = 'active';
        }

        $matchedUserId = carestashInsertAvailableColumns($pdo, 'users', $userPayload);
        $matchedUsername = $candidate;
        $createdNewUser = true;
    }

    // 3. Link `patient_accounts` to the matched or newly created user account
    if ($matchedUserId > 0 && $hasAccountsTable) {
        $chkLink = $pdo->prepare("SELECT patient_id FROM patient_accounts WHERE user_id = ? LIMIT 1");
        $chkLink->execute([$matchedUserId]);
        if (!$chkLink->fetch()) {
            $insLink = $pdo->prepare("INSERT INTO patient_accounts (patient_id, user_id) VALUES (?, ?)");
            $insLink->execute([$patientId, $matchedUserId]);
        } else {
            $updLink = $pdo->prepare("UPDATE patient_accounts SET patient_id = ? WHERE user_id = ?");
            $updLink->execute([$patientId, $matchedUserId]);
        }
    }

    return [
        'created'       => $createdNewUser,
        'username'      => $matchedUsername,
        'temp_password' => $tempPassword,
    ];
}

/**
 * Maps internal database exceptions to clean, user-friendly clinical messages
 * while logging full details silently with a support reference ID.
 */
function carestashFriendlySaveError(Throwable $e, string $contextLabel = 'clinical record'): string
{
    $raw = $e->getMessage();
    $refId = strtoupper(substr(hash('sha256', $raw . microtime(true)), 0, 8));
    error_log("[CareStash][Ref:{$refId}] {$raw}");

    if (preg_match("/Column '([^']+)' cannot be null/i", $raw, $m)) {
        $fieldLabels = [
            'full_name'       => 'Patient full name',
            'date_of_birth'   => 'Date of birth',
            'gender'          => 'Gender',
            'blood_type'      => 'Blood type',
            'contact_number'  => 'Contact number',
            'email'           => 'Patient email',
            'address'         => 'Address',
            'admission_date'  => 'Visit / admission date',
            'chief_complaint' => 'Chief complaint',
            'complaint'       => 'Chief complaint',
            'diagnosis'       => 'Diagnosis',
        ];
        $colKey = strtolower($m[1]);
        $label = $fieldLabels[$colKey] ?? ucwords(str_replace('_', ' ', $colKey));
        return "{$label} is required. Please complete that field and try again.";
    }

    if (stripos($raw, 'Duplicate entry') !== false) {
        return "This {$contextLabel} conflicts with an existing record or linked account. Please verify the patient's existing chart before saving.";
    }

    if (stripos($raw, 'Data too long') !== false || stripos($raw, 'Out of range') !== false) {
        return "One or more entered values exceed the maximum allowed length. Please shorten your notes or text fields and try again.";
    }

    if (stripos($raw, 'Incorrect date value') !== false) {
        return "One of the entered dates is invalid. Please verify the Date of Birth and Visit Date.";
    }

    return "We couldn't save the {$contextLabel} at this time. Please review your entries and try again (Ref #{$refId}).";
}

// Handle logging a visit on an existing patient chart (`action=log_visit`)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $postAction === 'log_visit') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = 'Your session has expired. Please reload the page and try again.';
    } elseif (!$selectedPatient || !$hasVisitsTable) {
        $errors[] = 'The selected patient record is unavailable. Please select the patient again.';
    } else {
        $visitDate = trim((string)($_POST['visit_date'] ?? $systemDate));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $visitDate)) {
            $visitDate = $systemDate;
        }
        $visitComplaint = trim((string)($_POST['visit_complaint'] ?? ''));
        $visitDiagnosis = trim((string)($_POST['visit_diagnosis'] ?? ''));
        $visitNotes = trim((string)($_POST['visit_notes'] ?? ''));
        $visitMeds = '';

        try {
            $visitMeds = csRxFromPost($_POST, $visitDiagnosis);
        } catch (InvalidArgumentException $e) {
            $errors[] = $e->getMessage();
        }

        if ($visitComplaint === '') {
            $errors[] = 'Chief complaint is required.';
        }
        if ($visitDiagnosis === '') {
            $errors[] = 'Diagnosis is required.';
        }

        if (empty($errors)) {
            $pdo->beginTransaction();
            try {
                // Assign the patient to this doctor now that a visit is actually being saved
                $chkAssign = $pdo->prepare("SELECT 1 FROM patient_doctors WHERE patient_id = ? AND doctor_user_id = ? LIMIT 1");
                $chkAssign->execute([$selectedId, $doctorUserId]);
                if (!$chkAssign->fetch()) {
                    $insAssign = $pdo->prepare("INSERT INTO patient_doctors (patient_id, doctor_user_id) VALUES (?, ?)");
                    $insAssign->execute([$selectedId, $doctorUserId]);
                }

                carestashInsertAvailableColumns($pdo, 'patient_visits', [
                    'patient_id'             => $selectedId,
                    'doctor_user_id'         => $doctorUserId,
                    'doctor_name'            => $doctorLabel,
                    'visit_date'             => $visitDate,
                    'chief_complaint'        => $visitComplaint,
                    'diagnosis'              => $visitDiagnosis,
                    'clinical_notes'         => $visitNotes,
                    'notes'                  => $visitNotes,
                    'medications_prescribed' => $visitMeds,
                ]);

                $curStmt = $pdo->prepare("SELECT medications FROM patients WHERE id = ? LIMIT 1");
                $curStmt->execute([$selectedId]);
                $existingMeds = trim((string)($curStmt->fetchColumn() ?: ''));
                $mergedMeds = $existingMeds;
                if ($visitMeds !== '') {
                    $mergedMeds = $existingMeds !== '' ? $existingMeds . "\n" . $visitMeds : $visitMeds;
                }

                $formattedNotes = "Chief Complaint:\n" . $visitComplaint;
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
                    $selectedId,
                ]);

                if ($hasHistoryTable) {
                    $snap = json_encode([
                        'event'           => 'visit_logged',
                        'visit_date'      => $visitDate,
                        'chief_complaint' => $visitComplaint,
                        'diagnosis'       => $visitDiagnosis,
                        'medications'     => $visitMeds,
                        'notes'           => $visitNotes,
                    ], JSON_UNESCAPED_UNICODE);
                    carestashInsertAvailableColumns($pdo, 'patient_history', [
                        'patient_id' => $selectedId,
                        'snapshot'   => $snap ?: '{}',
                        'changed_by' => $doctorLabel,
                    ]);
                }

                $pdo->commit();

                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM patient_visits WHERE patient_id = ? AND doctor_user_id = ?");
                $countStmt->execute([$selectedId, $doctorUserId]);
                $visitOrdinal = max(1, (int)$countStmt->fetchColumn());

                $_SESSION['flash'] = [
                    'type'    => 'success',
                    'message' => 'Visit #' . $visitOrdinal . ' logged for ' . $selectedPatient['full_name'] . ' (Chart #' . $selectedId . ').',
                ];
                header('Location: patient_view.php?id=' . $selectedId);
                exit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = carestashFriendlySaveError($e, 'clinical visit');
            }
        }
    }
}

$prefillName = '';
$prefillEmail = '';
$prefillContact = '';
if ($selectedUserAccount) {
    $prefillName = trim((string)($selectedUserAccount['full_name'] ?? ''));
    if ($prefillName === '') {
        $prefillName = trim((string)($selectedUserAccount['username'] ?? ''));
    }
    $prefillEmail = trim((string)($selectedUserAccount['email'] ?? ''));
    $prefillContact = trim((string)($selectedUserAccount['contact_number'] ?? ''));
}

$form = [
    'full_name'      => $prefillName,
    'date_of_birth'  => '',
    'gender'         => '',
    'blood_type'     => '',
    'contact_number' => $prefillContact,
    'email'          => $prefillEmail,
    'address'        => '',
    'admission_date' => $systemDate,
    'complaint'      => '',
    'diagnosis'      => '',
    'allergies'      => '',
    'medications'    => '',
    'notes'          => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $postAction !== 'log_visit') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = 'Your session has expired. Please reload the page and try again.';
    } else {
        $form['full_name']      = trim((string)($_POST['full_name'] ?? ''));
        $form['date_of_birth']  = trim((string)($_POST['date_of_birth'] ?? ''));
        $form['gender']         = trim((string)($_POST['gender'] ?? ''));
        $form['blood_type']     = trim((string)($_POST['blood_type'] ?? ''));
        $form['contact_number'] = trim((string)($_POST['contact_number'] ?? ''));
        $form['email']          = trim((string)($_POST['email'] ?? ''));
        $form['address']        = trim((string)($_POST['address'] ?? ''));
        $form['admission_date'] = trim((string)($_POST['admission_date'] ?? $systemDate));
        $form['complaint']      = trim((string)($_POST['complaint'] ?? ($_POST['chief_complaint'] ?? '')));
        $form['diagnosis']      = trim((string)($_POST['diagnosis'] ?? ''));
        $form['allergies']      = trim((string)($_POST['allergies'] ?? ''));
        try {
            $form['medications'] = csRxFromPost($_POST, $form['diagnosis']);
        } catch (InvalidArgumentException $e) {
            $errors[] = $e->getMessage();
        }
        $form['notes']          = trim((string)($_POST['notes'] ?? ''));

        if ($form['full_name'] === '') {
            $errors[] = 'Patient full name is required.';
        }
        if ($form['date_of_birth'] === '') {
            $errors[] = 'Date of birth is required.';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['date_of_birth'])) {
            $errors[] = 'Please enter a valid date of birth.';
        } elseif ($form['date_of_birth'] > $systemDate) {
            $errors[] = 'Date of birth cannot be in the future.';
        }
        if ($form['gender'] === '') {
            $errors[] = 'Gender is required.';
        }
        if ($form['complaint'] === '') {
            $errors[] = 'Patient complaint / symptoms are required.';
        }
        if ($form['diagnosis'] === '') {
            $errors[] = 'Diagnosis is required.';
        }

        if ($form['admission_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['admission_date'])) {
            $form['admission_date'] = $systemDate;
        } elseif ($form['admission_date'] === '') {
            $form['admission_date'] = $systemDate;
        }

        // Duplicate check: same full name + date of birth as an existing record.
        // Execution stops before any insert and a pop-up warning is shown instead.
        $duplicateMatches = [];
        if (empty($errors)) {
            dg_lock($pdo, 'patient:' . dg_normalize($form['full_name']) . '|' . $form['date_of_birth']);
            $duplicateMatches = dg_find_duplicate_patients($pdo, $form['full_name'], $form['date_of_birth']);

            if (!empty($duplicateMatches)) {
                dg_unlock_all($pdo);
                dg_queue_warning(
                    'Duplicate patient record',
                    'A patient record with the same name and date of birth already exists, so this record was not saved.',
                    array_map('dg_describe_patient', $duplicateMatches)
                );
            }
        }

        if (empty($errors) && empty($duplicateMatches)) {
            $patientCols = $pdo->query("SHOW COLUMNS FROM patients")->fetchAll(PDO::FETCH_COLUMN);
            $hasComplaintCol = in_array('chief_complaint', $patientCols, true)
                ? 'chief_complaint'
                : (in_array('complaint', $patientCols, true) ? 'complaint' : null);

            $notesToSave = $form['notes'];
            if ($hasComplaintCol === null && $form['complaint'] !== '') {
                $complaintBlock = "Chief Complaint:\n" . $form['complaint'];
                $notesToSave = $notesToSave !== '' ? $complaintBlock . "\n\nClinical Notes:\n" . $notesToSave : $complaintBlock;
            }

            $fullName = $form['full_name'];
            $email = $form['email'];

            $pdo->beginTransaction();
            try {
                $patientPayload = [
                    'full_name'      => $fullName,
                    'date_of_birth'  => $form['date_of_birth'],
                    'gender'         => $form['gender'] !== '' ? $form['gender'] : 'Other',
                    'blood_type'     => $form['blood_type'] !== '' ? $form['blood_type'] : 'Unknown',
                    'contact_number' => $form['contact_number'],
                    'email'          => $email,
                    'address'        => $form['address'],
                    'admission_date' => $form['admission_date'],
                    'diagnosis'      => $form['diagnosis'],
                    'allergies'      => $form['allergies'] !== '' ? $form['allergies'] : 'Unknown',
                    'medications'    => $form['medications'],
                    'notes'          => $notesToSave,
                    'doctor_name'    => $doctorLabel,
                    'record_status'  => 'Valid',
                ];
                if ($hasComplaintCol !== null) {
                    $patientPayload[$hasComplaintCol] = $form['complaint'];
                }

                $patientId = carestashInsertAvailableColumns($pdo, 'patients', $patientPayload);

                if ($hasJunction) {
                    $chkDoc = $pdo->prepare("SELECT 1 FROM patient_doctors WHERE patient_id = ? AND doctor_user_id = ? LIMIT 1");
                    $chkDoc->execute([$patientId, $doctorUserId]);
                    if (!$chkDoc->fetch()) {
                        $linkDoc = $pdo->prepare("INSERT INTO patient_doctors (patient_id, doctor_user_id) VALUES (?, ?)");
                        $linkDoc->execute([$patientId, $doctorUserId]);
                    }
                }

                $provisionedInfo = ['created' => false, 'username' => '', 'temp_password' => ''];
                if ($selectedUserId > 0 && $hasAccounts) {
                    $chkUserLink = $pdo->prepare("SELECT patient_id FROM patient_accounts WHERE user_id = ? LIMIT 1");
                    $chkUserLink->execute([$selectedUserId]);
                    $existingLinkRow = $chkUserLink->fetch(PDO::FETCH_ASSOC);
                    if (!$existingLinkRow) {
                        $insLink = $pdo->prepare("INSERT INTO patient_accounts (patient_id, user_id) VALUES (?, ?)");
                        $insLink->execute([$patientId, $selectedUserId]);
                    } else {
                        $updLink = $pdo->prepare("UPDATE patient_accounts SET patient_id = ? WHERE user_id = ?");
                        $updLink->execute([$patientId, $selectedUserId]);
                    }
                } else {
                    $provisionedInfo = carestashProvisionPatientUserAccount(
                        $pdo,
                        $patientId,
                        $fullName,
                        $email,
                        $form['contact_number'],
                        $form['date_of_birth'],
                        $hasAccounts,
                        $hasUsersTable
                    );
                }

                if ($hasVisitsTable) {
                    carestashInsertAvailableColumns($pdo, 'patient_visits', [
                        'patient_id'             => $patientId,
                        'doctor_user_id'         => $doctorUserId,
                        'doctor_name'            => $doctorLabel,
                        'visit_date'             => $form['admission_date'],
                        'chief_complaint'        => $form['complaint'],
                        'diagnosis'              => $form['diagnosis'],
                        'clinical_notes'         => $form['notes'],
                        'notes'                  => $form['notes'],
                        'medications_prescribed' => $form['medications'],
                    ]);
                }

                if ($hasHistoryTable) {
                    $snap = json_encode([
                        'event'           => 'initial_record',
                        'full_name'       => $fullName,
                        'admission_date'  => $form['admission_date'],
                        'chief_complaint' => $form['complaint'],
                        'diagnosis'       => $form['diagnosis'],
                        'allergies'       => $form['allergies'],
                        'medications'     => $form['medications'],
                        'notes'           => $form['notes'],
                    ], JSON_UNESCAPED_UNICODE);
                    carestashInsertAvailableColumns($pdo, 'patient_history', [
                        'patient_id' => $patientId,
                        'snapshot'   => $snap ?: '{}',
                        'changed_by' => $doctorLabel,
                    ]);
                }

                $pdo->commit();
                dg_unlock_all($pdo);

                $flashMsg = 'Initial clinical chart and Visit #1 logged for ' . $fullName . '.';
                if (!empty($provisionedInfo['created'])) {
                    $flashMsg .= ' Patient portal account created (Username: ' . $provisionedInfo['username']
                        . ' | Temporary Password: ' . $provisionedInfo['temp_password'] . ').';
                }

                $_SESSION['flash'] = [
                    'type'    => 'success',
                    'message' => $flashMsg,
                ];
                header('Location: patient_view.php?id=' . $patientId);
                exit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                dg_unlock_all($pdo);
                $errors[] = carestashFriendlySaveError($e, 'clinical record');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Clinical Record - Doctor Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/medical.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/doctor-portal.css">
    <link rel="stylesheet" href="../assets/css/portal-unified.css">
    <script src="../assets/js/medical-theme.js" defer></script>
</head>
<body class="doctor-portal">
<?php require __DIR__ . '/includes/sidebar.php'; ?>
<main class="doctor-workspace">
    <header class="doctor-topbar">Workspace / Log Clinical Record</header>
    <div class="doctor-content">

    <div class="container pb-5">
        <div class="mb-3">
            <a href="patients.php" class="btn btn-sm btn-outline-secondary">&larr; Back to Assigned Patients</a>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h1 class="h4 text-success mb-1">Log Clinical Record</h1>
                <p class="text-muted small mb-4">Select an existing patient account/chart or create a new chart for a first-time patient.</p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger border-0 border-start border-4 border-danger shadow-sm mb-4" role="alert">
                        <div class="d-flex align-items-start gap-2">
                            <i class="bi bi-exclamation-circle-fill text-danger fs-5 mt-1"></i>
                            <div class="flex-grow-1">
                                <div class="fw-semibold mb-1">Please review the following before saving</div>
                                <ul class="mb-0 ps-3 small">
                                    <?php foreach ($errors as $err): ?>
                                        <li><?= htmlspecialchars($err) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-2 mb-4">
                    <a href="log_record.php" class="btn <?= $mode === 'existing' ? 'btn-success' : 'btn-outline-success' ?>">Existing patient</a>
                    <a href="log_record.php?mode=new" class="btn <?= $mode === 'new' ? 'btn-success' : 'btn-outline-success' ?>">New patient</a>
                </div>
                <?php if ($mode === 'existing'): ?>
                    <form method="GET" action="log_record.php" class="row g-2 mb-3">
                        <div class="col-md-9">
                            <label for="patient_search" class="form-label fw-semibold">Search existing patients &amp; patient accounts</label>
                            <input id="patient_search" name="search" class="form-control" type="search" placeholder="Name, username, email, account ID, or chart ID" value="<?= htmlspecialchars($search) ?>">
                        </div>
                        <div class="col-md-3 align-self-end"><button class="btn btn-success w-100">Search</button></div>
                    </form>

                    <?php if ($search !== ''): ?>
                        <?php if ($searchResults): ?>
                            <div class="mb-4">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-semibold small text-muted">
                                        <?= count($searchResults) ?> matching patient<?= count($searchResults) === 1 ? '' : 's' ?> found for "<?= htmlspecialchars($search) ?>" — click a patient to select:
                                    </span>
                                    <a href="log_record.php" class="btn btn-sm btn-link text-decoration-none p-0">Clear search</a>
                                </div>
                                <div class="list-group shadow-sm">
                                    <?php foreach ($searchResults as $row): ?>
                                        <?php
                                        $isSelected = ($row['kind'] === 'patient' && $selectedId === (int)$row['id'])
                                            || ($row['kind'] === 'user' && $selectedUserId === (int)$row['id']);
                                        $selectUrl = 'log_record.php?search=' . urlencode($search) . '&target=' . urlencode($row['target']);
                                        ?>
                                        <a href="<?= htmlspecialchars($selectUrl) ?>"
                                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center flex-wrap gap-2 <?= $isSelected ? 'active' : '' ?>">
                                            <div>
                                                <div class="fw-semibold">
                                                    <?= htmlspecialchars($row['full_name']) ?>
                                                    <?php if ($row['kind'] === 'user'): ?>
                                                        <span class="small opacity-75">(@<?= htmlspecialchars($row['username']) ?>)</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="small <?= $isSelected ? 'text-white-50' : 'text-muted' ?>">
                                                    <?php if ($row['kind'] === 'patient'): ?>
                                                        Chart #<?= (int)$row['id'] ?>
                                                        <?php if ($row['date_of_birth'] !== ''): ?>
                                                            &middot; DOB: <?= htmlspecialchars($row['date_of_birth']) ?>
                                                        <?php endif; ?>
                                                        &middot; <?= $row['account_linked'] ? 'Account linked' : 'Chart only' ?>
                                                        <?= $row['is_assigned'] ? ' &middot; Assigned to you' : '' ?>
                                                    <?php else: ?>
                                                        Patient Account #<?= (int)$row['id'] ?>
                                                        <?php if ($row['email'] !== ''): ?>
                                                            &middot; <?= htmlspecialchars($row['email']) ?>
                                                        <?php endif; ?>
                                                        &middot; Registered account (no chart yet)
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <span class="btn btn-sm <?= $isSelected ? 'btn-light text-success fw-semibold' : 'btn-outline-success' ?>">
                                                <?= $isSelected ? 'Selected' : 'Select' ?>
                                            </span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <p class="text-muted">No patient records or registered patient accounts matched "<?= htmlspecialchars($search) ?>". Switch to <strong>New patient</strong> to create a standalone chart, or try a different search.</p>
                        <?php endif; ?>
                    <?php elseif (!$selectedPatient): ?>
                        <p class="text-muted small mb-0">Enter a patient's name, username, email, account ID, or chart ID and click <strong>Search</strong>.</p>
                    <?php endif; ?>

                    <?php if ($selectedId && !$selectedPatient): ?>
                        <div class="alert alert-warning mt-3">This record is unavailable or not valid.</div>
                    <?php endif; ?>
                    <?php if ($selectedPatient): ?>
                        <div class="border rounded p-3 my-4">
                            <h2 class="h5 mb-2"><?= htmlspecialchars($selectedPatient['full_name']) ?></h2>
                            <p class="mb-1">Chart #<?= (int)$selectedPatient['id'] ?> · DOB: <?= htmlspecialchars((string)$selectedPatient['date_of_birth']) ?></p>
                            <p class="mb-1"><?= $selectedPatient['account_linked'] ? 'Patient account linked' : 'Patient account not yet linked.' ?></p>
                            <p class="mb-0">Recorded allergies: <?= htmlspecialchars((string)($selectedPatient['allergies'] ?: 'Not recorded')) ?></p>
                        </div>
                        <?php if (!empty($selectedPatient['is_assigned'])): ?>
                            <a class="btn btn-outline-success mb-3" href="patient_view.php?id=<?= (int)$selectedPatient['id'] ?>">Open full patient chart</a>
                        <?php endif; ?>
                        <form method="POST" action="log_record.php?search=<?= urlencode($search) ?>&amp;patient_id=<?= (int)$selectedPatient['id'] ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="log_visit">
                            <input type="hidden" name="patient_id" value="<?= (int)$selectedPatient['id'] ?>">
                            <input type="hidden" name="visit_date" value="<?= htmlspecialchars($systemDate) ?>">
                            <h2 class="h5">Clinical information</h2>
                            <div class="row g-3">
                                <div class="col-md-6"><label for="visit_complaint" class="form-label">Chief complaint *</label><input id="visit_complaint" name="visit_complaint" class="form-control" required></div>
                                <div class="col-md-6"><label for="visit_diagnosis" class="form-label">Diagnosis *</label><input id="visit_diagnosis" name="visit_diagnosis" class="form-control" required></div>
                                <div class="col-12"><label for="visit_notes" class="form-label">Clinical notes</label><textarea id="visit_notes" name="visit_notes" class="form-control" rows="3"></textarea></div>
                                <div class="col-12"><?php csRenderRxFields(is_array($_POST['rx'] ?? null) ? $_POST['rx'] : []); ?></div>
                            </div>
                            <button class="btn btn-success mt-4" type="submit" <?= !$hasVisitsTable ? 'disabled' : '' ?>>Save clinical record and prescriptions</button>
                            <?php if (!$hasVisitsTable): ?><p class="text-danger mt-2">Patient visits table is unavailable. Please contact your system administrator.</p><?php endif; ?>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                <?php if ($selectedUserAccount): ?>
                    <div class="alert alert-success border-0 shadow-sm small d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            Creating initial clinical chart for registered patient account <strong>#<?= (int)$selectedUserAccount['id'] ?></strong> (@<?= htmlspecialchars((string)$selectedUserAccount['username']) ?>). It will link automatically on save.
                        </div>
                        <a href="log_record.php" class="btn btn-sm btn-outline-success">Back to search</a>
                    </div>
                <?php else: ?>
                    <p class="text-muted">Create a new chart when no record already exists. A linked patient account will be created automatically if one does not exist yet.</p>
                <?php endif; ?>
                <form method="POST" action="log_record.php?mode=new">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="selected_user_id" value="<?= (int)$selectedUserId ?>">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="full_name">Patient Full Name *</label>
                            <input id="full_name" type="text" name="full_name" class="form-control"
                                   value="<?= htmlspecialchars($form['full_name']) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold" for="date_of_birth">Date of Birth *</label>
                            <input id="date_of_birth" type="date" name="date_of_birth" class="form-control"
                                   max="<?= htmlspecialchars($systemDate) ?>"
                                   value="<?= htmlspecialchars($form['date_of_birth']) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold" for="admission_date">Visit / Admission Date *</label>
                            <input id="admission_date" type="date" name="admission_date" class="form-control"
                                   value="<?= htmlspecialchars($form['admission_date']) ?>" required>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label fw-semibold" for="gender">Gender *</label>
                            <select id="gender" name="gender" class="form-select" required>
                                <option value="">Select...</option>
                                <option value="Female" <?= $form['gender'] === 'Female' ? 'selected' : '' ?>>Female</option>
                                <option value="Male" <?= $form['gender'] === 'Male' ? 'selected' : '' ?>>Male</option>
                                <option value="Other" <?= $form['gender'] === 'Other' ? 'selected' : '' ?>>Other</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold" for="blood_type">Blood Type</label>
                            <input id="blood_type" type="text" name="blood_type" class="form-control"
                                   placeholder="e.g., O+, B+" value="<?= htmlspecialchars($form['blood_type']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold" for="contact_number">Contact Number</label>
                            <input id="contact_number" type="text" name="contact_number" class="form-control"
                                   value="<?= htmlspecialchars($form['contact_number']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold" for="email">Patient Email</label>
                            <input id="email" type="email" name="email" class="form-control"
                                   value="<?= htmlspecialchars($form['email']) ?>">
                        </div>

                        <div class="col-md-12">
                            <label class="form-label fw-semibold" for="address">Address</label>
                            <input id="address" type="text" name="address" class="form-control"
                                   value="<?= htmlspecialchars($form['address']) ?>">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="complaint">Chief Complaint / Symptoms *</label>
                            <input id="complaint" type="text" name="complaint" class="form-control"
                                   value="<?= htmlspecialchars($form['complaint']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="diagnosis">Diagnosis *</label>
                            <input id="diagnosis" type="text" name="diagnosis" class="form-control"
                                   value="<?= htmlspecialchars($form['diagnosis']) ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="allergies">Known Allergies</label>
                            <input id="allergies" type="text" name="allergies" class="form-control"
                                   value="<?= htmlspecialchars($form['allergies']) ?>">
                        </div>
                        <div class="col-12"><?php csRenderRxFields(is_array($_POST['rx'] ?? null) ? $_POST['rx'] : []); ?></div>

                        <div class="col-md-12">
                            <label class="form-label fw-semibold" for="notes">Clinical Notes</label>
                            <textarea id="notes" name="notes" rows="3" class="form-control"><?= htmlspecialchars($form['notes']) ?></textarea>
                        </div>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-success">Save Clinical Record</button>
                        <a href="patients.php" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php dg_render_modal(); ?>
    </div>
</main>
</body>
</html>