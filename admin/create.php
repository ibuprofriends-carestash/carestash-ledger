
<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/activity_log.php';
require_once __DIR__ . '/../includes/duplicate_guard.php';

$page_title = 'Add New Record';
$errors = [];

$doctors = $pdo->query("
    SELECT id, full_name, username
    FROM users
    WHERE role = 'Doctor'
      AND status = 'Active'
    ORDER BY full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$selectedDoctorIds = [];
$doctorMap = [];

foreach ($doctors as $doctor) {
    $doctorMap[(int)$doctor['id']] =
        $doctor['full_name'] ?: $doctor['username'];
}


$form = [
    'full_name'      => '',
    'date_of_birth'  => '',
    'gender'         => '',
    'contact_number' => '',
    'address'        => '',
    'blood_type'     => '',
    'diagnosis'      => '',
    'allergies'      => '',
    'medications'    => '',
    'doctor_name'    => '',
    'admission_date' => '',
    'notes'          => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $key => $default) {
        $form[$key] = trim($_POST[$key] ?? '');
    }

    if ($form['full_name'] === '')
        $errors[] = 'Full name is required.';

    if ($form['date_of_birth'] === '')
        $errors[] = 'Date of birth is required.';

    if ($form['gender'] === '')
        $errors[] = 'Gender is required.';

    $duplicatePatients = [];
    if (empty($errors)) {
        dg_lock($pdo, 'patient:' . dg_normalize($form['full_name']) . '|' . $form['date_of_birth']);
        $duplicatePatients = dg_find_duplicate_patients($pdo, $form['full_name'], $form['date_of_birth']);

        if (!empty($duplicatePatients)) {
            dg_unlock_all($pdo);
            dg_queue_warning(
                'Duplicate patient record',
                'A patient record with the same name and date of birth already exists, so this record was not saved.',
                array_map('dg_describe_patient', $duplicatePatients)
            );
        }
    }


// Validate selected registered doctors.

$rawDoctorIds = $_POST['doctor_ids'] ?? [];

if (!is_array($rawDoctorIds)) {
    $errors[] = 'Invalid doctor selection.';
    $rawDoctorIds = [];
}

$selectedDoctorIds = [];

foreach ($rawDoctorIds as $rawId) {

    if (
        !is_string($rawId) ||
        !ctype_digit($rawId) ||
        !isset($doctorMap[(int)$rawId])
    ) {
        $errors[] = 'Please select registered active doctors.';
        continue;
    }

    $selectedDoctorIds[] = (int)$rawId;
}

$selectedDoctorIds = array_values(
    array_unique($selectedDoctorIds)
);

$doctorNames = [];

foreach ($selectedDoctorIds as $doctorId) {
    $doctorNames[] = $doctorMap[$doctorId];
}

$form['doctor_name'] = implode(', ', $doctorNames);

if (mb_strlen($form['doctor_name']) > 100) {
    $errors[] = 'The combined doctor names exceed the record limit.';
}


    if (empty($errors) && empty($duplicatePatients)) {
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare("
                INSERT INTO patients
                    (full_name, date_of_birth, gender,
                     contact_number, address, blood_type,
                     diagnosis, allergies, medications,
                     doctor_name, admission_date, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $form['full_name'],
                $form['date_of_birth'],
                $form['gender'],
                $form['contact_number'],
                $form['address'],
                $form['blood_type'],
                $form['diagnosis'],
                $form['allergies'],
                $form['medications'],
                $form['doctor_name'],
                $form['admission_date'] ?: null,
                $form['notes'],
            ]);

            // US-24: Record creation activity
            $patientId = (int) $pdo->lastInsertId();


// Save registered doctor assignments.

if (!empty($selectedDoctorIds)) {

    $assignStmt = $pdo->prepare("
        INSERT INTO patient_doctors (
            patient_id,
            doctor_user_id,
            assigned_by
        )
        VALUES (?, ?, ?)
    ");

    foreach ($selectedDoctorIds as $doctorId) {

        $assignStmt->execute([
            $patientId,
            $doctorId,
            null
        ]);

    }
}


            logActivity(
                $pdo,
                $patientId,
                'CREATE',
                'Patient record created.'
            );

            $pdo->commit();
            dg_unlock_all($pdo);

            $_SESSION['flash'] = [
                'type' => 'success',
                'message' => 'Patient record created successfully.'
            ];

            header('Location: dashboard.php');
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            dg_unlock_all($pdo);
            error_log($e->getMessage());
            $errors[] = 'Unable to create patient record.';
        }
    }
}

include __DIR__ . '/includes/header.php';
?>



<style>

    /* ===================================
       DOCTOR MULTI-SELECT DROPDOWN
    =================================== */

    .doctor-dropdown {
        position: relative;
        width: 100%;

        --doctor-bg: #ffffff;
        --doctor-input: #f8faf9;
        --doctor-border: #dce7e2;
        --doctor-text: #263b45;
        --doctor-muted: #718096;
        --doctor-green: #24765f;
        --doctor-hover: #edf6f1;
        --doctor-selected: #e4f4eb;
    }

    /* DROPDOWN TOGGLE */

    .doctor-dropdown-toggle {
        display: flex;
        align-items: center;

        gap: 12px;

        width: 100%;
        min-height: 46px;

        padding: 12px 15px;

        border: 1px solid var(--doctor-border);
        border-radius: 10px;

        background: var(--doctor-input);
        color: var(--doctor-text);

        font-size: 14px;
        text-align: left;

        cursor: pointer;

        transition: border-color .2s ease;
    }

    .doctor-dropdown-toggle:hover,
    .doctor-dropdown-toggle[aria-expanded="true"] {
        border-color: #76bda7;
    }

    .doctor-dropdown-toggle > i:first-child {
        color: var(--doctor-green);
        font-size: 18px;
    }

    #doctorDropdownText {
        flex: 1;
    }

    .dropdown-arrow {
        color: var(--doctor-muted);
        font-size: 13px;

        transition: transform .2s ease;
    }

    .doctor-dropdown-toggle[aria-expanded="true"]
    .dropdown-arrow {
        transform: rotate(180deg);
    }

    /* DROPDOWN MENU */

    
.doctor-dropdown-menu {
    position: relative;

    width: 100%;
    margin-top: 8px;

    background: var(--doctor-bg);

    border: 1px solid var(--doctor-border);
    border-radius: 12px;

    box-shadow:
        0 8px 20px rgba(20, 45, 40, .10);

    overflow: hidden;
}


    .doctor-dropdown-menu[hidden],
    .doctor-dropdown-option[hidden],
    .doctor-no-results[hidden] {
        display: none !important;
    }

    /* SEARCH FIELD */

    .doctor-search-wrapper {
        position: relative;

        padding: 12px;

        border-bottom: 1px solid var(--doctor-border);
    }

    .doctor-search-wrapper i {
        position: absolute;

        left: 25px;
        top: 50%;

        transform: translateY(-50%);

        color: var(--doctor-muted);

        pointer-events: none;
    }

    .doctor-search-wrapper input {
        width: 100%;
        height: 40px;

        padding: 10px 12px 10px 37px;

        border: 1px solid var(--doctor-border);
        border-radius: 8px;

        background: var(--doctor-input);
        color: var(--doctor-text);

        font-size: 13px;
        outline: none;
    }

    .doctor-search-wrapper input:focus {
        border-color: #76bda7;
    }

    /* DOCTOR LIST */

    .doctor-dropdown-list {
        max-height: 240px;
        overflow-y: auto;

        padding: 8px;
    }

    .doctor-dropdown-option {
        display: flex;
        align-items: center;

        gap: 10px;

        padding: 11px 12px;

        border: 1px solid transparent;
        border-radius: 8px;

        margin-bottom: 4px;

        cursor: pointer;
    }

    .doctor-dropdown-option:hover {
        background: var(--doctor-hover);
    }

    .doctor-dropdown-option:has(input:checked) {
        background: var(--doctor-selected);
        border-color: #76bda7;
    }

    .doctor-checkbox {
        flex-shrink: 0;
        margin: 0;

        cursor: pointer;
    }

    .doctor-checkbox:checked {
        background-color: #24765f;
        border-color: #24765f;
    }


/* Prevent overlap with floating theme button */

.admin-content.container {
    padding-bottom: 100px !important;
}


    /* DOCTOR AVATAR */

    .doctor-dropdown-avatar {
        display: flex;
        align-items: center;
        justify-content: center;

        width: 34px;
        height: 34px;

        flex-shrink: 0;

        border-radius: 50%;

        background: var(--doctor-selected);
        color: var(--doctor-green);

        font-size: 16px;
    }

    /* DOCTOR NAME */

    .doctor-dropdown-name {
        display: flex;
        flex-direction: column;

        flex: 1;
        min-width: 0;
    }

    .doctor-dropdown-name strong {
        color: var(--doctor-text);

        font-size: 13px;
        font-weight: 650;

        overflow-wrap: anywhere;
    }

    .doctor-dropdown-name small {
        color: var(--doctor-muted);

        font-size: 11px;
    }

    .doctor-status {
        padding: 4px 9px;

        border-radius: 20px;

        background: var(--doctor-selected);
        color: var(--doctor-green);

        font-size: 10px;
        font-weight: 600;
    }

    /* EMPTY SEARCH RESULT */

    .doctor-no-results {
        text-align: center;

        padding: 20px 12px;

        color: var(--doctor-muted);

        font-size: 13px;
    }

    /* DROPDOWN FOOTER */

    .doctor-dropdown-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;

        gap: 10px;

        padding: 12px;

        border-top: 1px solid var(--doctor-border);
    }

    .doctor-clear-button {
        border: none;
        background: transparent;

        color: var(--doctor-muted);

        font-size: 12px;
        font-weight: 600;

        cursor: pointer;
    }

    .doctor-clear-button:hover {
        color: #d44353;
    }

    .doctor-done-button {
        padding: 8px 20px;

        border: none;
        border-radius: 8px;

        background: #24765f;
        color: #ffffff;

        font-size: 12px;
        font-weight: 600;

        cursor: pointer;
    }

    .doctor-done-button:hover {
        background: #195a49;
    }

    /* SELECTED DOCTOR TAGS */

    .selected-doctors {
        display: flex;
        flex-wrap: wrap;

        gap: 7px;

        margin-top: 10px;
    }

    .selected-doctor-tag {
        display: inline-flex;
        align-items: center;

        gap: 8px;

        padding: 6px 10px;

        background: #e4f4eb;
        color: #24765f;

        border: 1px solid #cde5d9;
        border-radius: 7px;

        font-size: 12px;
        font-weight: 600;
    }

    .remove-doctor-tag {
        display: inline-flex;
        align-items: center;
        justify-content: center;

        width: 22px;
        height: 22px;

        padding: 0;

        border: none;
        border-radius: 4px;

        background: transparent;
        color: inherit;

        font-size: 17px;

        cursor: pointer;
    }

    .remove-doctor-tag:hover {
        background: rgba(100, 150, 130, .15);
    }

    /* KEYBOARD ACCESSIBILITY */

    .doctor-dropdown button:focus-visible,
    .remove-doctor-tag:focus-visible {
        outline: 2px solid #76bda7;
        outline-offset: 2px;
    }

    /* ===================================
       DARK MODE
    =================================== */

    [data-theme="dark"] .doctor-dropdown {
        --doctor-bg: #192b28;
        --doctor-input: #172420;
        --doctor-border: #41554f;
        --doctor-text: #e2edf3;
        --doctor-muted: #a0b5c2;
        --doctor-green: #76d7be;
        --doctor-hover: #203b33;
        --doctor-selected: #24483e;
    }

    [data-theme="dark"] .selected-doctor-tag {
        background: #24483e;
        color: #76d7be;
        border-color: #356456;
    }

    /* MOBILE */

    @media (max-width: 576px) {

        .doctor-dropdown-menu {
            position: static;
            margin-top: 8px;
        }

        .doctor-dropdown-list {
            max-height: 200px;
        }

    }

    @media (prefers-reduced-motion: reduce) {

        .doctor-dropdown-toggle,
        .dropdown-arrow {
            transition: none;
        }

    }

</style>



<h3 class="mb-3">Add New Patient Record</h3>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $e): ?>
                <li><?= htmlspecialchars($e) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card p-4">
    <form method="POST" action="create.php">

        <h2 class="h5 section-heading">Patient details</h2>

        <div class="row g-3">

            <div class="col-md-6">
                <label class="form-label">Full Name *</label>
                <input type="text"
                       name="full_name"
                       class="form-control"
                       value="<?= htmlspecialchars($form['full_name']) ?>"
                       required>
            </div>

            <div class="col-md-3">
                <label class="form-label">Date of Birth *</label>
                <input type="date"
                       name="date_of_birth"
                       class="form-control"
                       value="<?= htmlspecialchars($form['date_of_birth']) ?>"
                       required>
            </div>

            <div class="col-md-3">
                <label class="form-label">Gender *</label>
                <select name="gender" class="form-select" required>
                    <option value="">-- Select --</option>

                    <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                        <option value="<?= $g ?>"
                            <?= $form['gender'] === $g ? 'selected' : '' ?>>
                            <?= $g ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="col-md-4">
                <label class="form-label">Contact Number</label>
                <input type="text"
                       name="contact_number"
                       class="form-control"
                       value="<?= htmlspecialchars($form['contact_number']) ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label">Blood Type</label>
                <input type="text"
                       name="blood_type"
                       class="form-control"
                       placeholder="e.g. O+"
                       value="<?= htmlspecialchars($form['blood_type']) ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label">Admission Date</label>
                <input type="date"
                       name="admission_date"
                       class="form-control"
                       value="<?= htmlspecialchars($form['admission_date']) ?>">
            </div>

            <div class="col-12">
                <label class="form-label">Address</label>
                <input type="text"
                       name="address"
                       class="form-control"
                       value="<?= htmlspecialchars($form['address']) ?>">
            </div>

            <div class="col-12 mt-4">
                <h2 class="h5 section-heading">
                    Clinical information
                </h2>

                <p class="small text-muted">
                    Add information confirmed by the patient or
                    clinician. Leave fields blank if not known.
                </p>
            </div>

            <div class="col-md-6">
                <label class="form-label">Diagnosis</label>
                <textarea name="diagnosis"
                          class="form-control"
                          rows="2"><?= htmlspecialchars($form['diagnosis']) ?></textarea>
            </div>

            <div class="col-md-6">
                <label class="form-label">Allergies</label>
                <textarea name="allergies"
                          class="form-control"
                          rows="2"><?= htmlspecialchars($form['allergies']) ?></textarea>
            </div>

            <div class="col-md-6">
                <label class="form-label">Medications</label>
                <textarea name="medications"
                          class="form-control"
                          rows="2"><?= htmlspecialchars($form['medications']) ?></textarea>
            </div>

            

<div class="col-md-6">

    <label class="form-label fw-semibold">
        Attending Doctors
    </label>

    <p class="small text-muted mb-2">
        Select one or more registered doctors.
    </p>

    <?php if (empty($doctors)): ?>

        <div class="alert alert-warning">

            No active registered doctors available.

            <a href="user_create.php?role=Doctor">
                Add a doctor
            </a>

        </div>

    <?php else: ?>

        <div class="doctor-dropdown" id="doctorDropdown">

            <!-- DROPDOWN BUTTON -->

            <button type="button"
                    class="doctor-dropdown-toggle"
                    id="doctorDropdownToggle"
                    aria-expanded="false"
                    aria-controls="doctorDropdownMenu">

                <i class="bi bi-person-badge"></i>

                <span id="doctorDropdownText">
                    Select attending doctors
                </span>

                <i class="bi bi-chevron-down dropdown-arrow"></i>

            </button>

            <!-- DROPDOWN CONTENT -->

            <div class="doctor-dropdown-menu"
                 id="doctorDropdownMenu"
                 hidden>

                <!-- SEARCH DOCTORS -->

                <div class="doctor-search-wrapper">

                    <i class="bi bi-search"></i>

                    <input type="search"
                           id="doctorSearch"
                           placeholder="Search doctors..."
                           autocomplete="off"
                           aria-label="Search doctors">

                </div>

                <!-- REGISTERED DOCTORS -->

                <div class="doctor-dropdown-list">

                    <?php foreach ($doctors as $doctor): ?>

                        <?php
                        $doctorId = (int)$doctor['id'];

                        $doctorName = $doctor['full_name']
                            ?: $doctor['username'];
                        ?>

                        <label class="doctor-dropdown-option">

                            <input
                                type="checkbox"
                                name="doctor_ids[]"
                                value="<?= $doctorId ?>"
                                class="form-check-input doctor-checkbox"
                                data-name="<?= htmlspecialchars($doctorName) ?>"
                                <?= in_array(
                                    $doctorId,
                                    $selectedDoctorIds,
                                    true
                                ) ? 'checked' : '' ?>
                            >

                            <span class="doctor-dropdown-avatar">

                                <i class="bi bi-person-badge"></i>

                            </span>

                            <span class="doctor-dropdown-name">

                                <strong>
                                    <?= htmlspecialchars($doctorName) ?>
                                </strong>

                                <small>Registered doctor</small>

                            </span>

                            <span class="doctor-status">
                                Active
                            </span>

                        </label>

                    <?php endforeach; ?>

                    <div id="noDoctorsFound"
                         class="doctor-no-results"
                         hidden>

                        No matching doctors found.

                    </div>

                </div>

                <!-- DROPDOWN FOOTER -->

                <div class="doctor-dropdown-footer">

                    <button type="button"
                            id="clearDoctors"
                            class="doctor-clear-button">

                        Clear selection

                    </button>

                    <button type="button"
                            id="doneSelectingDoctors"
                            class="doctor-done-button">

                        Done

                    </button>

                </div>

            </div>

        </div>

        <!-- SELECTED DOCTOR TAGS -->

        <div class="selected-doctors"
             id="selectedDoctors"></div>

    <?php endif; ?>

</div>



            <div class="col-12">
                <label class="form-label">Notes</label>
                <textarea name="notes"
                          class="form-control"
                          rows="3"><?= htmlspecialchars($form['notes']) ?></textarea>
            </div>

        </div>

        <div class="mt-4">
            <button type="submit" class="btn btn-success">
                Save Record
            </button>

            <a href="dashboard.php"
               class="btn btn-outline-secondary">
                Cancel
            </a>
        </div>

    </form>
</div>


<script>

document.addEventListener('DOMContentLoaded', function () {

    const dropdown = document.getElementById(
        'doctorDropdown'
    );

    if (!dropdown) {
        return;
    }

    const toggle = document.getElementById(
        'doctorDropdownToggle'
    );

    const menu = document.getElementById(
        'doctorDropdownMenu'
    );

    const dropdownText = document.getElementById(
        'doctorDropdownText'
    );

    const searchInput = document.getElementById(
        'doctorSearch'
    );

    const selectedContainer = document.getElementById(
        'selectedDoctors'
    );

    const doneButton = document.getElementById(
        'doneSelectingDoctors'
    );

    const clearButton = document.getElementById(
        'clearDoctors'
    );

    const noResults = document.getElementById(
        'noDoctorsFound'
    );

    const checkboxes = dropdown.querySelectorAll(
        '.doctor-checkbox'
    );

    const options = dropdown.querySelectorAll(
        '.doctor-dropdown-option'
    );

    // OPEN OR CLOSE DROPDOWN

    function setDropdown(open) {

        menu.hidden = !open;

        toggle.setAttribute(
            'aria-expanded',
            String(open)
        );

        if (open) {
            searchInput.focus();
        }

    }

    toggle.addEventListener('click', function () {

        setDropdown(menu.hidden);

    });

    // UPDATE SELECTED DOCTORS

    function updateSelectedDoctors() {

        const selected = Array.from(checkboxes)
            .filter(function (checkbox) {

                return checkbox.checked;

            });

        selectedContainer.replaceChildren();

        if (selected.length === 0) {

            dropdownText.textContent =
                'Select attending doctors';

        } else if (selected.length === 1) {

            dropdownText.textContent =
                selected[0].dataset.name;

        } else {

            dropdownText.textContent =
                selected.length + ' doctors selected';

        }

        // CREATE SELECTED DOCTOR TAGS

        selected.forEach(function (checkbox) {

            const tag = document.createElement('span');

            tag.className = 'selected-doctor-tag';

            const name = document.createElement('span');

            name.textContent = checkbox.dataset.name;

            const removeButton =
                document.createElement('button');

            removeButton.type = 'button';

            removeButton.className =
                'remove-doctor-tag';

            removeButton.textContent = '×';

            removeButton.setAttribute(
                'aria-label',
                'Remove ' + checkbox.dataset.name
            );

            removeButton.addEventListener(
                'click',
                function () {

                    checkbox.checked = false;

                    updateSelectedDoctors();

                }
            );

            tag.appendChild(name);

            tag.appendChild(removeButton);

            selectedContainer.appendChild(tag);

        });

    }

    // CHECKBOX SELECTION

    checkboxes.forEach(function (checkbox) {

        checkbox.addEventListener(
            'change',
            updateSelectedDoctors
        );

    });

    // SEARCH REGISTERED DOCTORS

    searchInput.addEventListener('input', function () {

        const query = searchInput.value
            .trim()
            .toLowerCase();

        let visibleCount = 0;

        options.forEach(function (option) {

            const checkbox = option.querySelector(
                '.doctor-checkbox'
            );

            const doctorName = checkbox.dataset.name
                .toLowerCase();

            const matches = doctorName.includes(query);

            option.hidden = !matches;

            if (matches) {
                visibleCount++;
            }

        });

        noResults.hidden = visibleCount !== 0;

    });

    // CLEAR SELECTION

    clearButton.addEventListener('click', function () {

        checkboxes.forEach(function (checkbox) {

            checkbox.checked = false;

        });

        updateSelectedDoctors();

    });

    // DONE BUTTON

    doneButton.addEventListener('click', function () {

        setDropdown(false);

        toggle.focus();

    });

    // CLOSE WHEN CLICKING OUTSIDE

    document.addEventListener('click', function (event) {

        if (!dropdown.contains(event.target)) {

            setDropdown(false);

        }

    });

    // CLOSE USING ESCAPE KEY

    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape' && !menu.hidden) {

            setDropdown(false);

            toggle.focus();

        }

    });

    // PREVENT SEARCH FIELD FROM SUBMITTING THE FORM

    searchInput.addEventListener(
        'keydown',
        function (event) {

            if (event.key === 'Enter') {

                event.preventDefault();

            }

        }
    );

    // RESTORE PREVIOUS SELECTIONS

    updateSelectedDoctors();

});

</script>


<?php include __DIR__ . '/includes/footer.php'; ?>
