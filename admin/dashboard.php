<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$page_title = 'Dashboard';

$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';

if (!in_array($status, ['', 'Valid', 'Invalid'], true)) {
    $status = '';
}

$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = "(
        full_name LIKE ?
        OR contact_number LIKE ?
        OR CAST(id AS CHAR) LIKE ?
    )";

    $like = '%' . $search . '%';

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($status !== '') {
    $conditions[] = "record_status = ?";
    $params[] = $status;
}

$sql = "SELECT * FROM patients";

if (!empty($conditions)) {
    $sql .= " WHERE " . implode(" AND ", $conditions);
}

$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$patients = $stmt->fetchAll();

$patientCount = (int)$pdo->query("
    SELECT COUNT(*) FROM patients
")->fetchColumn();

$validCount = (int)$pdo->query("
    SELECT COUNT(*) FROM patients
    WHERE record_status = 'Valid'
")->fetchColumn();

$invalidCount = (int)$pdo->query("
    SELECT COUNT(*) FROM patients
    WHERE record_status = 'Invalid'
")->fetchColumn();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

include __DIR__ . '/includes/header.php';
?>

<div class="page-heading d-flex justify-content-between align-items-center flex-wrap gap-3">

    <div>
        <p class="text-success fw-semibold text-uppercase small mb-1">
            Clinic workspace
        </p>

        <h1 class="h2 mb-1">Patient records</h1>

        <p class="text-muted mb-0">
            A clear overview of your patients and their care records.
        </p>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <a href="user_create.php?role=Doctor" class="btn btn-outline-success px-3">
            + Add doctor
        </a>

        <a href="create.php" class="btn btn-success px-4">
            + Add patient
        </a>
    </div>

</div>

<?php if ($flash): ?>

    <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>">
        <?= htmlspecialchars($flash['message']) ?>
    </div>

<?php endif; ?>

<!-- Record summary -->

<div class="row g-3 mb-4">

    <div class="col-sm-6 col-lg-4">
        <div class="summary-tile">

            <span class="label">Total patient records</span>

            <strong class="fs-3">
                <?= $patientCount ?>
            </strong>

            <div class="small text-muted">
                All registered patient records.
            </div>

        </div>
    </div>

    <div class="col-sm-6 col-lg-4">
        <div class="summary-tile">

            <span class="label">Valid records</span>

            <strong class="fs-3 text-success">
                <?= $validCount ?>
            </strong>

            <div class="small text-muted">
                Records not marked invalid.
            </div>

        </div>
    </div>

    <div class="col-sm-6 col-lg-4">
        <div class="summary-tile">

            <span class="label">Invalid records</span>

            <strong class="fs-3 text-danger">
                <?= $invalidCount ?>
            </strong>

            <div class="small text-muted">
                Records flagged as invalid.
            </div>

        </div>
    </div>

</div>

<!-- Search and filter -->

<div class="card p-3 mb-3">

    <form method="GET" action="dashboard.php" class="row g-2">

        <div class="col-sm-8 col-md-5">

            <label for="patient-search"
                   class="form-label small fw-semibold mb-1">
                Find a patient
            </label>

            <input id="patient-search"
                   type="search"
                   name="search"
                   class="form-control"
                   placeholder="Name, phone number, or record number"
                   value="<?= htmlspecialchars($search) ?>">

        </div>

        <div class="col-sm-4 col-md-3">

            <label for="record-status"
                   class="form-label small fw-semibold mb-1">
                Record status
            </label>

            <select id="record-status"
                    name="status"
                    class="form-select">

                <option value=""
                    <?= $status === '' ? 'selected' : '' ?>>
                    All records
                </option>

                <option value="Valid"
                    <?= $status === 'Valid' ? 'selected' : '' ?>>
                    Valid records
                </option>

                <option value="Invalid"
                    <?= $status === 'Invalid' ? 'selected' : '' ?>>
                    Invalid records
                </option>

            </select>

        </div>

        <div class="col-auto align-self-end">

            <button type="submit"
                    class="btn btn-primary px-4">
                Search
            </button>

        </div>

        <?php if ($search !== '' || $status !== ''): ?>

            <div class="col-auto align-self-end">

                <a href="dashboard.php"
                   class="btn btn-outline-secondary">
                    Clear filters
                </a>

            </div>

        <?php endif; ?>

    </form>

</div>

<!-- Patient directory -->

<div class="card p-3">

    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">

        <h2 class="h5 mb-0">Patient directory</h2>

        <span class="small text-muted">
            <?= count($patients) ?> shown
        </span>

    </div>

    <div class="table-responsive">

        <table class="table table-hover align-middle">

            <thead>
                <tr>
                    <th>#</th>
                    <th>Full Name</th>
                    <th>DOB</th>
                    <th>Gender</th>
                    <th>Contact</th>
                    <th>Blood Type</th>
                    <th>Doctor</th>
                    <th>Admission Date</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>

            <tbody>

                <?php if (count($patients) === 0): ?>

                    <tr>
                        <td colspan="10"
                            class="text-center py-5">

                            <p class="text-muted mb-3">
                                No patient records found.
                            </p>

                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($patients as $p): ?>

                        <tr class="<?= $p['record_status'] === 'Invalid'
                            ? 'table-light' : '' ?>">

                            <td><?= (int)$p['id'] ?></td>

                            <td>
                                <?= htmlspecialchars($p['full_name']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($p['date_of_birth']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($p['gender']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($p['contact_number'] ?? '') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($p['blood_type'] ?? '') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($p['doctor_name'] ?? '') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($p['admission_date'] ?? '') ?>
                            </td>

                            <td>

                                <?php if ($p['record_status'] === 'Invalid'): ?>

                                    <span class="badge bg-danger">
                                        Invalid
                                    </span>

                                <?php else: ?>

                                    <span class="badge bg-success">
                                        Valid
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td class="text-end">

                                <a href="view.php?id=<?= (int)$p['id'] ?>"
                                   class="btn btn-sm btn-outline-primary">
                                    View record
                                </a>

                                <?php if ($p['record_status'] === 'Valid'): ?>

                                    <a href="edit.php?id=<?= (int)$p['id'] ?>"
                                       class="btn btn-sm btn-outline-secondary">
                                        Edit
                                    </a>

                                    <a href="view.php?id=<?= (int)$p['id'] ?>#validity"
                                       class="btn btn-sm btn-outline-danger">
                                        Mark Invalid
                                    </a>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>