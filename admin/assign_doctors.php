<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$patientId = isset($_GET['patient_id']) ? (int)$_GET['patient_id'] : 0;
if ($patientId <= 0) {
    header('Location: dashboard.php');
    exit();
}

$pStmt = $pdo->prepare("SELECT * FROM patients WHERE id = ?");
$pStmt->execute([$patientId]);
$patient = $pStmt->fetch(PDO::FETCH_ASSOC);

if (!$patient) {
    header('Location: dashboard.php');
    exit();
}

$page_title = 'Assign Doctors';
$errors = [];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$doctors = $pdo->query("
    SELECT id, full_name, username, email, status
    FROM users
    WHERE role = 'Doctor'
    ORDER BY full_name ASC, username ASC
")->fetchAll(PDO::FETCH_ASSOC);

$assignedStmt = $pdo->prepare("SELECT doctor_user_id FROM patient_doctors WHERE patient_id = ?");
$assignedStmt->execute([$patientId]);
$currentDoctorIds = array_map('intval', $assignedStmt->fetchAll(PDO::FETCH_COLUMN));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = 'Session expired. Reload the page and try again.';
    }

    if (($patient['record_status'] ?? 'Valid') !== 'Valid') {
        $errors[] = 'Cannot assign doctors to an Invalid patient record.';
    }

    $selectedIds = $_POST['doctor_ids'] ?? [];
    if (!is_array($selectedIds)) {
        $selectedIds = [];
    }

    $validDoctorMap = [];
    foreach ($doctors as $doc) {
        $validDoctorMap[(int)$doc['id']] = $doc['full_name'] ?: $doc['username'];
    }

    $cleanDoctorIds = [];
    foreach ($selectedIds as $rawId) {
        $did = (int)$rawId;
        if (isset($validDoctorMap[$did])) {
            $cleanDoctorIds[$did] = $did;
        }
    }
    $cleanDoctorIds = array_values($cleanDoctorIds);

    if (empty($errors)) {
        $adminId = (int)($_SESSION['USERID'] ?? 0);
        $pdo->beginTransaction();
        try {
            $del = $pdo->prepare("DELETE FROM patient_doctors WHERE patient_id = ?");
            $del->execute([$patientId]);

            $ins = $pdo->prepare("
                INSERT INTO patient_doctors (patient_id, doctor_user_id, assigned_by)
                VALUES (?, ?, ?)
            ");
            $assignedNames = [];
            foreach ($cleanDoctorIds as $did) {
                $ins->execute([$patientId, $did, $adminId ?: null]);
                $assignedNames[] = $validDoctorMap[$did];
            }

            // Keep patients.doctor_name summary synced for existing views
            $summaryName = !empty($assignedNames) ? implode(', ', $assignedNames) : null;
            $updSummary = $pdo->prepare("UPDATE patients SET doctor_name = ? WHERE id = ?");
            $updSummary->execute([$summaryName, $patientId]);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $_SESSION['flash'] = [
            'type'    => 'success',
            'message' => 'Assigned doctors updated for ' . $patient['full_name'] . '.',
        ];
        header('Location: dashboard.php');
        exit();
    }

    $currentDoctorIds = $cleanDoctorIds;
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h3 class="mb-0">Assign Doctors to Patient</h3>
        <small class="text-muted">Patient #<?= (int)$patient['id'] ?> · <?= htmlspecialchars((string)$patient['full_name']) ?></small>
    </div>
    <a href="dashboard.php" class="btn btn-sm btn-outline-secondary">&larr; Back to Patients</a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?>
                <li><?= htmlspecialchars($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card p-4">
    <form method="POST" action="assign_doctors.php?patient_id=<?= (int)$patientId ?>">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <p class="text-muted small mb-3">
            Select one or more doctors to grant them access to this patient's clinical record and prescriptions.
        </p>

        <?php if (empty($doctors)): ?>
            <div class="alert alert-warning mb-3">
                No doctor accounts exist yet. <a href="user_create.php?role=Doctor">Create a doctor account</a> first.
            </div>
        <?php else: ?>
            <div class="list-group mb-4">
                <?php foreach ($doctors as $doc): ?>
                    <?php
                    $did = (int)$doc['id'];
                    $checked = in_array($did, $currentDoctorIds, true);
                    $isInactive = (($doc['status'] ?? 'Active') !== 'Active');
                    ?>
                    <label class="list-group-item d-flex justify-content-between align-items-center">
                        <div class="form-check mb-0">
                            <input class="form-check-input me-2"
                                   type="checkbox"
                                   name="doctor_ids[]"
                                   value="<?= $did ?>"
                                   <?= $checked ? 'checked' : '' ?>>
                            <span class="fw-semibold">
                                <?= htmlspecialchars((string)($doc['full_name'] ?: $doc['username'])) ?>
                            </span>
                            <span class="text-muted small ms-2">(<?= htmlspecialchars((string)$doc['email']) ?>)</span>
                        </div>
                        <span class="badge <?= $isInactive ? 'bg-secondary' : 'bg-success-subtle text-success border border-success-subtle' ?>">
                            <?= htmlspecialchars((string)($doc['status'] ?? 'Active')) ?>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-success">Save Doctor Assignments</button>
            <a href="dashboard.php" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>