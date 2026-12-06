<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';

require_once __DIR__ . '/../includes/document_access.php';
$page_title = 'View Record';

date_default_timezone_set('Asia/Manila');

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM patients WHERE id = ?");
$stmt->execute([$id]);
$p = $stmt->fetch();

if (!$p) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'message' => 'Record not found.'
    ];

    header('Location: dashboard.php');
    exit;
}

// US-11: Check record validity.
$isInvalid = $p['record_status'] === 'Invalid';

// Previous record versions.
$historyStmt = $pdo->prepare("
    SELECT * FROM patient_history
    WHERE patient_id = ?
    ORDER BY changed_at DESC, id DESC
");
$historyStmt->execute([$id]);
$historyRows = $historyStmt->fetchAll();

// US-24: Activity history.
$activities = [];
$hasActivityLogs = (bool)$pdo->query("SHOW TABLES LIKE 'activity_logs'")->fetch();
if ($hasActivityLogs) {
    $activityStmt = $pdo->prepare("
        SELECT * FROM activity_logs
        WHERE patient_id = ?
        ORDER BY created_at DESC, id DESC
    ");
    $activityStmt->execute([$id]);
    $activities = $activityStmt->fetchAll();
}

$accountId = (int)$_SESSION['admin_id'];
$documentDoctors = assignedDocumentDoctors($pdo, $id);

// Fallback list of doctors for consultation selection if none are assigned in patient_doctors
$consultationDoctors = $documentDoctors;
if (empty($consultationDoctors)) {
    $hasUsersTable = (bool)$pdo->query("SHOW TABLES LIKE 'users'")->fetch();
    if ($hasUsersTable) {
        $hasFullNameCol = (bool)$pdo->query("SHOW COLUMNS FROM users LIKE 'full_name'")->fetch();
        $nameExpr = $hasFullNameCol
            ? "COALESCE(NULLIF(TRIM(full_name), ''), username)"
            : "username";
        $docListStmt = $pdo->query("
            SELECT id AS doctor_id, {$nameExpr} AS doctor_name
            FROM users
            WHERE LOWER(TRIM(role)) = 'doctor'
            ORDER BY doctor_name ASC, id ASC
        ");
        $consultationDoctors = $docListStmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Fetch leave ranges from doctor_availability per doctor so calendar popup disables leave dates
$doctorLeavesById = [];
$hasDocAvailTable = (bool)$pdo->query("SHOW TABLES LIKE 'doctor_availability'")->fetch();
if ($hasDocAvailTable && !empty($consultationDoctors)) {
    $doctorIds = array_values(array_unique(array_filter(array_map(
        static fn($d) => (int)($d['doctor_id'] ?? 0),
        $consultationDoctors
    ))));
    if (!empty($doctorIds)) {
        $placeholders = implode(', ', array_fill(0, count($doctorIds), '?'));
        $avStmt = $pdo->prepare("
            SELECT doctor_id, unavailable_from, unavailable_to, unavailable_note, status
            FROM doctor_availability
            WHERE doctor_id IN ({$placeholders})
              AND unavailable_from IS NOT NULL
        ");
        $avStmt->execute($doctorIds);
        foreach ($avStmt->fetchAll(PDO::FETCH_ASSOC) as $av) {
            $dId = (int)$av['doctor_id'];
            $from = (string)$av['unavailable_from'];
            $to = (string)($av['unavailable_to'] ?: $av['unavailable_from']);
            $note = trim((string)($av['unavailable_note'] ?? ''));
            if ($note === '') {
                $note = ($av['status'] ?? '') === 'Unavailable' ? 'Unavailable' : 'On Leave';
            }
            $doctorLeavesById[$dId][] = [
                'from' => $from,
                'to'   => $to,
                'note' => $note,
            ];
        }
    }
}

// Appointments for this patient.
$appointmentStmt = $pdo->prepare("
    SELECT * FROM appointments
    WHERE patient_id = ?
    ORDER BY starts_at DESC
");
$appointmentStmt->execute([$id]);
$appointments = $appointmentStmt->fetchAll();

// CSRF protection.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$consultation = trim(implode("\n", array_filter([
    $p['diagnosis'], $p['notes']
])));

$appointmentReason = trim(implode(' - ', array_filter([
    $p['diagnosis'], $p['notes']
])));

$requestedBy = trim(
    $p['doctor_name'] ?: ($_SESSION['admin_username'] ?? '')
);

$minimumAppointmentDate = (new DateTime('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d\TH:i');

$nameParts = preg_split('/\s+/', trim($p['full_name']));

$initials = strtoupper(
    substr($nameParts[0] ?? '', 0, 1) .
    substr($nameParts[count($nameParts) - 1] ?? '', 0, 1)
);

$age = (new DateTimeImmutable($p['date_of_birth'], new DateTimeZone('Asia/Manila')))
    ->diff(new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->y;

function row($label, $value) {
    echo '<div class="col-md-6"><div class="record-field">';
    echo '<span class="label">' . htmlspecialchars($label) . '</span>';

    echo '<div>' .
        (trim((string)$value) !== ''
            ? nl2br(htmlspecialchars((string)$value))
            : '<span class="text-muted">&mdash;</span>') .
        '</div></div></div>';
}

include __DIR__ . '/includes/header.php';
?>

<?php if (!empty($_SESSION['flash'])):
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
?>
    <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>

<!-- Patient profile -->

<div class="profile-banner mb-4">

    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">

        <div class="d-flex align-items-center gap-3">

            <span class="profile-avatar" aria-hidden="true">
                <?= htmlspecialchars($initials) ?>
            </span>

            <div>

                <div class="small text-success fw-semibold text-uppercase">
                    Patient profile · Record #<?= (int)$p['id'] ?>
                </div>

                <h1 class="h3 mb-1">
                    <?= htmlspecialchars($p['full_name']) ?>
                </h1>

                <div class="text-muted">

                    <?= htmlspecialchars($p['gender']) ?>
                    · <?= $age ?> years old

                    <?= $p['blood_type']
                        ? ' · Blood type ' . htmlspecialchars($p['blood_type'])
                        : '' ?>

                </div>

                <div class="mt-2">

                    <?php if ($isInvalid): ?>

                        <span class="badge bg-danger">
                            Invalid Record
                        </span>

                    <?php else: ?>

                        <span class="badge bg-success">
                            Valid Record
                        </span>

                    <?php endif; ?>

                </div>

            </div>

        </div>

        <div class="d-flex gap-2 flex-wrap">

            <?php if (!$isInvalid): ?>

                <a href="edit.php?id=<?= (int)$p['id'] ?>"
                   class="btn btn-primary">
                    Edit patient
                </a>

                <a href="#validity"
                   class="btn btn-outline-danger">
                    Mark Invalid
                </a>

                <?php if ($documentDoctors && medicalDocumentsAvailable($pdo)): ?>
                    <div class="medical-documents">
                        <a href="document_create.php?patient=<?= (int)$p['id'] ?>"
                           class="btn btn-outline-success">
                            Add Medical Document
                        </a>
                    </div>
                <?php endif; ?>

            <?php endif; ?>

            <a href="dashboard.php"
               class="btn btn-outline-secondary">
                Back to patients
            </a>

        </div>

    </div>

</div>

<!-- US-11: Record validity warning -->

<?php if ($isInvalid): ?>

    <div class="alert alert-danger mb-4">

        <h5 class="alert-heading">
            This record has been marked invalid.
        </h5>

        <p>
            This information is retained for record history.
            Do not rely on it as a current clinical record.
        </p>

        <p class="mb-1">
            <strong>Reason:</strong>
            <?= htmlspecialchars($p['invalidation_reason'] ?? '') ?>
        </p>

        <p class="mb-1">
            <strong>Invalidated by:</strong>
            <?= htmlspecialchars($p['invalidated_by'] ?? '') ?>
        </p>

        <p class="mb-0">
            <strong>Date and time:</strong>

            <?= $p['invalidated_at']
                ? htmlspecialchars(date(
                    'M j, Y g:i:s A',
                    strtotime($p['invalidated_at'])
                ))
                : 'Not recorded' ?>
        </p>

    </div>

<?php endif; ?>

<!-- Navigation -->

<nav class="d-flex gap-2 flex-wrap mb-4"
     aria-label="Patient record sections">

    <a class="btn btn-sm btn-outline-primary"
       href="#personal-info">Profile</a>

    <a class="btn btn-sm btn-outline-primary"
       href="#clinical-summary">Clinical summary</a>

    <a class="btn btn-sm btn-outline-primary"
       href="#appointments">Appointments</a>

    <a class="btn btn-sm btn-outline-primary"
       href="#lab-requests">Lab requests</a>

    <a class="btn btn-sm btn-outline-primary"
       href="#certificates">Certificates</a>

    <a class="btn btn-sm btn-outline-secondary"
       href="#versions">Record history</a>

    <a class="btn btn-sm btn-outline-secondary"
       href="#activities">Activity history</a>

    <a class="btn btn-sm btn-outline-danger"
       href="#validity">Record validity</a>

</nav>

<!-- Personal information -->

<section id="personal-info" class="mb-4">

    <h2 class="h5 section-heading">
        Personal information
    </h2>

    <div class="card p-4">

        <div class="row">

            <?php
            row('Date of Birth', $p['date_of_birth']);
            row('Gender', $p['gender']);
            row('Contact Number', $p['contact_number']);
            row('Blood Type', $p['blood_type']);
            row('Admission Date', $p['admission_date']);
            row('Address', $p['address']);
            row('Attending Doctor', $p['doctor_name']);
            row('Record Created', $p['created_at']);
            row('Last Updated', $p['updated_at']);
            row('Record Status', $p['record_status']);
            ?>

        </div>

    </div>

</section>

<!-- Clinical summary -->

<section id="clinical-summary" class="mb-4">

    <h2 class="h5 section-heading">
        Current clinical information
    </h2>

    <div class="row g-3">

        <?php foreach ([
            'Diagnosis / consultation' => $p['diagnosis'],
            'Current medications' => $p['medications'],
            'Known allergies' => $p['allergies'],
            'Clinical notes' => $p['notes'],
        ] as $label => $value): ?>

            <div class="col-md-6">

                <article class="card h-100 p-3">

                    <h3 class="h6">
                        <?= htmlspecialchars($label) ?>
                    </h3>

                    <div>
                        <?= trim((string)$value) !== ''
                            ? nl2br(htmlspecialchars((string)$value))
                            : '<span class="text-muted">Not recorded</span>' ?>
                    </div>

                </article>

            </div>

        <?php endforeach; ?>

    </div>

    <p class="small text-muted mt-2 mb-0">
        Vitals are not currently captured as structured patient records.
    </p>

</section>

<!-- Laboratory requests -->

<section id="lab-requests" class="medical-documents mt-4">

    <h2 class="h5 section-heading">
        Laboratory requests
    </h2>

    <?php if (!$isInvalid): ?>

        <div class="card p-4 mb-3">

            <h5 class="mb-3">Create Request</h5>

            <form method="POST" action="lab_request_create.php">
                <p class="small text-muted">The linked patient and responsible doctor can open the saved document in their portals.</p>
                <label class="form-label">Responsible doctor
                    <select class="form-select" name="doctor_user_id" required>
                        <?php if (count($documentDoctors) !== 1): ?><option value="">Select an assigned doctor</option><?php endif; ?>
                        <?php foreach ($documentDoctors as $doctor): ?>
                            <option value="<?= (int)$doctor['doctor_id'] ?>"><?= htmlspecialchars($doctor['doctor_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <input type="hidden"
                       name="csrf_token"
                       value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                <input type="hidden"
                       name="patient_id"
                       value="<?= (int)$p['id'] ?>">

                <div class="mb-3">

                    <label class="form-label" for="consultation">
                        Consultation / clinical indication
                    </label>

                    <textarea id="consultation"
                              name="consultation"
                              class="form-control"
                              rows="3"
                              required><?= htmlspecialchars($consultation) ?></textarea>

                </div>

                <div class="row g-3">

                    <div class="col-md-8">

                        <label class="form-label" for="tests">
                            Requested laboratory tests
                        </label>

                        <textarea id="tests"
                                  name="tests"
                                  class="form-control"
                                  rows="3"
                                  placeholder="Enter one test per line"
                                  required></textarea>

                    </div>

                    <div class="col-md-4">

                        <label class="form-label" for="requested_by">
                            Requesting clinician
                        </label>

                        <input id="requested_by"
                               name="requested_by"
                               class="form-control"
                               maxlength="100"
                               value="<?= htmlspecialchars($requestedBy) ?>"
                               required>

                    </div>

                </div>

                <button type="submit" class="btn btn-primary mt-3">
                    Save and Prepare Printable Request
                </button>

            </form>

        </div>

    <?php endif; ?>


</section>

<!-- Appointments -->

<section id="appointments" class="mt-4">

    <div class="d-flex justify-content-between align-items-center mb-2">

        <h2 class="h5 section-heading mb-0">Appointments</h2>

        <a class="btn btn-sm btn-outline-primary"
           href="calendar.php">
            Open My Calendar
        </a>

    </div>

    <?php if (!$isInvalid): ?>

        <div class="card p-4 mb-3">

            <h5 class="mb-3">Schedule consultation</h5>

            <form method="POST" action="appointment_create.php" id="scheduleConsultationForm">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                <input type="hidden"
                       name="patient_id"
                       value="<?= (int)$p['id'] ?>">

                <input type="hidden"
                       id="starts_at"
                       name="starts_at"
                       value="">

                <div class="row g-3">

                    <div class="col-md-3">

                        <label class="form-label" for="appt_doctor_user_id">
                            Doctor for consultation *
                        </label>

                        <select id="appt_doctor_user_id"
                                name="doctor_user_id"
                                class="form-select"
                                required>

                            <?php if (count($consultationDoctors) !== 1): ?>
                                <option value="">Select a doctor</option>
                            <?php endif; ?>

                            <?php foreach ($consultationDoctors as $doctor): ?>
                                <option value="<?= (int)$doctor['doctor_id'] ?>">
                                    <?= htmlspecialchars($doctor['doctor_name']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-3">

                        <label class="form-label" for="appt_date_picker">
                            Date *
                        </label>

                        <input id="appt_date_picker"
                               type="date"
                               class="form-control"
                               min="<?= htmlspecialchars(substr($minimumAppointmentDate, 0, 10)) ?>"
                               required>

                    </div>

                    <div class="col-md-2">

                        <label class="form-label" for="appt_time_picker">
                            Time *
                        </label>

                        <input id="appt_time_picker"
                               type="time"
                               class="form-control"
                               value="09:00"
                               required>

                    </div>

                    <div class="col-md-2">

                        <label class="form-label" for="appointment_type">
                            Appointment type
                        </label>

                        <select id="appointment_type"
                                name="appointment_type"
                                class="form-select"
                                required>

                            <option value="Face-to-face">
                                Face-to-face consultation
                            </option>

                            <option value="Follow-up">
                                Follow-up
                            </option>

                        </select>

                    </div>

                    <div class="col-md-2">

                        <label class="form-label" for="duration_minutes">
                            Duration
                        </label>

                        <select id="duration_minutes"
                                name="duration_minutes"
                                class="form-select">

                            <?php foreach ([15, 30, 45, 60, 90, 120] as $duration): ?>

                                <option value="<?= $duration ?>"
                                    <?= $duration === 30 ? 'selected' : '' ?>>
                                    <?= $duration ?> min
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-12">

                        <label class="form-label" for="appointment_reason">
                            Consultation context *
                        </label>

                        <input id="appointment_reason"
                               type="text"
                               name="reason"
                               class="form-control"
                               maxlength="500"
                               value="<?= htmlspecialchars($appointmentReason) ?>"
                               required>

                    </div>

                </div>

                <div id="apptValidationAlert" class="alert alert-danger py-2 px-3 small mt-3 mb-0 d-none"></div>

                <button type="submit" id="apptSubmitBtn" class="btn btn-primary mt-3">
                    Add to My Calendar
                </button>

            </form>

        </div>

    <?php endif; ?>

    <?php if ($appointments): ?>

        <div class="table-responsive">

            <table class="table table-hover align-middle">

                <thead>
                    <tr>
                        <th>Date and time</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Duration</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($appointments as $appointment): ?>

                        <tr>

                            <td>
                                <?= htmlspecialchars(date(
                                    'M j, Y g:i A',
                                    strtotime($appointment['starts_at'])
                                )) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($appointment['appointment_type']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($appointment['status']) ?>
                            </td>

                            <td>
                                <?= (int)$appointment['duration_minutes'] ?> min
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>

        <p class="text-muted">
            No appointments have been scheduled for this patient.
        </p>

    <?php endif; ?>

</section>

<!-- Medical certificates -->

<section id="certificates" class="medical-documents mt-4">

    <h2 class="h5 section-heading">
        Medical certificates
    </h2>

    <?php if (!$isInvalid): ?>

        <div class="card p-4 mb-3">

            <h5 class="mb-3">Generate certificate draft</h5>

            <form method="POST" action="medical_certificate_create.php">
                <p class="small text-muted">The linked patient and responsible doctor can open the saved document in their portals.</p>
                <label class="form-label">Responsible doctor
                    <select class="form-select" name="doctor_user_id" required>
                        <?php if (count($documentDoctors) !== 1): ?><option value="">Select an assigned doctor</option><?php endif; ?>
                        <?php foreach ($documentDoctors as $doctor): ?>
                            <option value="<?= (int)$doctor['doctor_id'] ?>"><?= htmlspecialchars($doctor['doctor_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <input type="hidden"
                       name="csrf_token"
                       value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                <input type="hidden"
                       name="patient_id"
                       value="<?= (int)$p['id'] ?>">

                <div class="row g-3">

                    <div class="col-md-4">

                        <label class="form-label" for="examination_date">
                            Examination date
                        </label>

                        <input id="examination_date"
                               type="date"
                               name="examination_date"
                               class="form-control"
                               max="<?= date('Y-m-d') ?>"
                               value="<?= date('Y-m-d') ?>"
                               required>

                    </div>

                    <div class="col-md-8">

                        <label class="form-label" for="purpose">
                            Purpose
                        </label>

                        <input id="purpose"
                               type="text"
                               name="purpose"
                               class="form-control"
                               maxlength="150"
                               placeholder="For example, school or employment"
                               required>

                    </div>

                    <div class="col-12">

                        <label class="form-label" for="findings">
                            Clinical findings
                        </label>

                        <textarea id="findings"
                                  name="findings"
                                  class="form-control"
                                  rows="2"
                                  required><?= htmlspecialchars($p['diagnosis'] ?? '') ?></textarea>

                    </div>

                    <div class="col-12">

                        <label class="form-label" for="recommendation">
                            Clinician recommendation
                        </label>

                        <textarea id="recommendation"
                                  name="recommendation"
                                  class="form-control"
                                  rows="2"
                                  required></textarea>

                    </div>

                    <div class="col-md-3">

                        <label class="form-label" for="leave_from">
                            Leave from (optional)
                        </label>

                        <input id="leave_from"
                               type="date"
                               name="leave_from"
                               class="form-control">

                    </div>

                    <div class="col-md-3">

                        <label class="form-label" for="leave_to">
                            Leave through (optional)
                        </label>

                        <input id="leave_to"
                               type="date"
                               name="leave_to"
                               class="form-control">

                    </div>

                    <div class="col-md-3">

                        <label class="form-label" for="clinician_name">
                            Issuing clinician
                        </label>

                        <input id="clinician_name"
                               type="text"
                               name="clinician_name"
                               class="form-control"
                               maxlength="100"
                               value="<?= htmlspecialchars($requestedBy) ?>"
                               required>

                    </div>

                    <div class="col-md-3">

                        <label class="form-label" for="license_number">
                            License number
                        </label>

                        <input id="license_number"
                               type="text"
                               name="license_number"
                               class="form-control"
                               maxlength="50">

                    </div>

                </div>

                <p class="small text-muted mt-3 mb-2">
                    The generated document is a draft.
                    The clinician must verify the content and sign it before use.
                </p>

                <button type="submit" class="btn btn-primary">
                    Generate Draft
                </button>

            </form>

        </div>

    <?php endif; ?>


</section>

<!-- Previous record versions -->

<section id="versions" class="mt-4">

    <h2 class="h5 section-heading">
        Previous record versions
    </h2>

    <?php if ($historyRows): ?>

        <div class="record-timeline">

            <?php foreach ($historyRows as $version):
                $snapshot = json_decode($version['snapshot'], true) ?: [];
            ?>

                <details class="record-timeline-item card p-3 mb-3">

                    <summary class="fw-semibold">

                        Saved
                        <?= htmlspecialchars(date(
                            'M j, Y g:i A',
                            strtotime($version['changed_at'])
                        )) ?>

                        by <?= htmlspecialchars($version['changed_by']) ?>

                    </summary>

                    <div class="row pt-2">

                        <?php
                        foreach ([
                            'full_name' => 'Full Name',
                            'date_of_birth' => 'Date of Birth',
                            'gender' => 'Gender',
                            'contact_number' => 'Contact Number',
                            'blood_type' => 'Blood Type',
                            'admission_date' => 'Admission Date',
                            'address' => 'Address',
                            'doctor_name' => 'Attending Doctor',
                            'diagnosis' => 'Diagnosis',
                            'allergies' => 'Allergies',
                            'medications' => 'Medications',
                            'notes' => 'Notes',
                            'created_at' => 'Record Created',
                            'updated_at' => 'Last Updated',
                        ] as $key => $label) {
                            row($label, $snapshot[$key] ?? '');
                        }
                        ?>

                    </div>

                </details>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <p class="text-muted">
            No previous versions yet. Each saved edit
            will preserve the version it replaces.
        </p>

    <?php endif; ?>

</section>

<!-- US-24: Activity History -->

<section id="activities" class="mt-4 mb-4">

    <div class="d-flex justify-content-between align-items-center mb-3">

        <h2 class="h5 section-heading mb-0">
            Activity History
        </h2>

        <span class="badge bg-secondary">
            <?= count($activities) ?>
            <?= count($activities) === 1 ? 'activity' : 'activities' ?>
        </span>

    </div>

    <div class="card p-3">

        <?php if (empty($activities)): ?>

            <p class="text-muted mb-0">
                No recorded activities yet.
                New record changes will appear here.
            </p>

        <?php else: ?>

            <div class="table-responsive">

                <table class="table table-hover align-middle mb-0">

                    <thead>
                        <tr>
                            <th>Activity</th>
                            <th>Performed By</th>
                            <th>Description</th>
                            <th>Date and Time</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($activities as $activity): ?>

                            <?php
                            $badgeClass = match ($activity['action']) {
                                'CREATE' => 'bg-success',
                                'UPDATE' => 'bg-primary',
                                'INVALIDATE' => 'bg-danger',
                                'DELETE' => 'bg-danger',
                                default => 'bg-secondary'
                            };
                            ?>

                            <tr>

                                <td>

                                    <span class="badge <?= $badgeClass ?>">
                                        <?= htmlspecialchars($activity['action']) ?>
                                    </span>

                                </td>

                                <td>
                                    <?= htmlspecialchars($activity['performed_by']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($activity['description'] ?? '') ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars(date(
                                        'M j, Y g:i:s A',
                                        strtotime($activity['created_at'])
                                    )) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </div>

</section>

<!-- US-11: Record validity section -->

<section id="validity" class="mt-4 mb-4">

    <h2 class="h5 section-heading">
        Record validity
    </h2>

    <?php if (!$isInvalid): ?>

        <div class="card p-4 border-danger">

            <h5 class="text-danger">
                Mark patient record invalid
            </h5>

            <p class="text-muted">
                Use this option when a patient record has been
                identified as incorrect or invalid.
                The original information and history will be preserved.
            </p>

            <form method="POST"
                  action="invalidate.php"
                  onsubmit="return confirm('Are you sure you want to mark this record as invalid?');">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                <input type="hidden"
                       name="patient_id"
                       value="<?= (int)$p['id'] ?>">

                <div class="mb-3">

                    <label class="form-label"
                           for="invalidation_reason">
                        Reason for invalidation *
                    </label>

                    <textarea id="invalidation_reason"
                              name="invalidation_reason"
                              class="form-control"
                              rows="3"
                              maxlength="255"
                              placeholder="Explain why this record is invalid."
                              required></textarea>

                </div>

                <button type="submit"
                        class="btn btn-danger">
                    Mark Invalid
                </button>

            </form>

        </div>

    <?php else: ?>

        <div class="card p-4 border-danger">

            <h5 class="text-danger">
                Record Invalidated
            </h5>

            <div class="row">

                <?php
                row('Status', $p['record_status']);
                row('Reason', $p['invalidation_reason']);
                row('Invalidated By', $p['invalidated_by']);
                row('Invalidated At', $p['invalidated_at']);
                ?>

            </div>

            <p class="text-muted mb-0 mt-3">
                This record is retained for historical reference.
            </p>

        </div>

    <?php endif; ?>

</section>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('scheduleConsultationForm');
    if (!form) return;

    const doctorSelect = document.getElementById('appt_doctor_user_id');
    const dateInput = document.getElementById('appt_date_picker');
    const timeInput = document.getElementById('appt_time_picker');
    const hiddenStartsAt = document.getElementById('starts_at');
    const errorAlert = document.getElementById('apptValidationAlert');
    const submitBtn = document.getElementById('apptSubmitBtn');
    const doctorLeaves = <?= json_encode($doctorLeavesById, JSON_UNESCAPED_UNICODE) ?>;

    let fpInstance = null;

    function getLocalDateStr(d = new Date()) {
        const pad = (n) => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    }

    function getLocalNowDatetimeStr() {
        const now = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        return `${getLocalDateStr(now)}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
    }

    function getDisabledRangesForDoctor(docId) {
        const ranges = doctorLeaves[String(docId)] || [];
        return ranges.map((r) => ({ from: r.from, to: r.to }));
    }

    function isDateBlockedForDoctor(docId, dateStr) {
        if (!docId || !dateStr) return false;
        const ranges = doctorLeaves[String(docId)] || [];
        return ranges.some((r) => r.from <= dateStr && dateStr <= r.to);
    }

    function syncFlatpickrDisabledDates() {
        const docId = doctorSelect ? doctorSelect.value : '';
        const todayStr = getLocalDateStr();
        const disabledList = getDisabledRangesForDoctor(docId);

        if (dateInput && dateInput.value && isDateBlockedForDoctor(docId, dateInput.value)) {
            dateInput.value = '';
        }

        if (window.flatpickr && dateInput) {
            if (!fpInstance) {
                fpInstance = window.flatpickr(dateInput, {
                    dateFormat: 'Y-m-d',
                    minDate: todayStr,
                    disable: disabledList,
                    onChange: function () {
                        validateAndSync();
                    }
                });
            } else {
                fpInstance.set('minDate', todayStr);
                fpInstance.set('disable', disabledList);
                if (!dateInput.value) {
                    fpInstance.clear();
                }
            }
        } else if (dateInput) {
            dateInput.min = todayStr;
        }
    }

    function validateAndSync() {
        const docId = doctorSelect ? doctorSelect.value : '';
        const dateVal = dateInput ? dateInput.value.trim() : '';
        const timeVal = timeInput ? timeInput.value.trim() : '';
        const todayStr = getLocalDateStr();
        const nowDtStr = getLocalNowDatetimeStr();

        let msg = '';
        if (dateVal && dateVal < todayStr) {
            msg = 'Past dates are blocked. Please select today or a future date.';
        } else if (docId && dateVal && isDateBlockedForDoctor(docId, dateVal)) {
            msg = `The selected doctor is unavailable on ${dateVal}. Please choose another date or doctor.`;
            if (dateInput) dateInput.value = '';
            if (fpInstance) fpInstance.clear();
        } else if (dateVal && timeVal) {
            const combined = `${dateVal}T${timeVal.slice(0, 5)}`;
            if (combined <= nowDtStr) {
                msg = 'Past dates and times are blocked. Please select a future time.';
            }
            if (hiddenStartsAt) {
                hiddenStartsAt.value = combined;
            }
        } else if (hiddenStartsAt) {
            hiddenStartsAt.value = '';
        }

        if (errorAlert) {
            if (msg) {
                errorAlert.textContent = msg;
                errorAlert.classList.remove('d-none');
            } else {
                errorAlert.classList.add('d-none');
            }
        }
        if (submitBtn) {
            submitBtn.disabled = Boolean(msg);
        }
        return !msg;
    }

    if (doctorSelect) {
        doctorSelect.addEventListener('change', function () {
            syncFlatpickrDisabledDates();
            validateAndSync();
        });
    }
    if (dateInput) {
        dateInput.addEventListener('change', validateAndSync);
        dateInput.addEventListener('input', validateAndSync);
    }
    if (timeInput) {
        timeInput.addEventListener('change', validateAndSync);
        timeInput.addEventListener('input', validateAndSync);
    }

    form.addEventListener('submit', function (e) {
        if (!validateAndSync() || !hiddenStartsAt || !hiddenStartsAt.value) {
            e.preventDefault();
        }
    });

    syncFlatpickrDisabledDates();
    validateAndSync();
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>