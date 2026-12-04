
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

<style>

    /* =====================================
       CARESTASH ADMIN DASHBOARD
       FRONTEND REDESIGN
    ===================================== */

    :root {
        --dash-background: #f0f4f8;
        --dash-card: #ffffff;
        --dash-text: #203b47;
        --dash-muted: #718096;
        --dash-border: #e2e9ef;
        --dash-green: #24765f;
        --dash-blue: #4279d6;
        --dash-red: #d44353;
        --dash-input: #f8fafc;
        --dash-table-head: #f0f5f8;
        --dash-hover: #f3f8fa;
    }

    * {
        box-sizing: border-box;
    }

    body {
        background: var(--dash-background);
        color: var(--dash-text);
        font-family: "Segoe UI", Arial, sans-serif;
    }

    /* =====================================
       MAIN WORKSPACE
    ===================================== */

    body > .container {
        width: 100%;
        max-width: 1600px;
        padding-left: 35px;
        padding-right: 35px;
    }

    .dashboard-workspace {
        width: 100%;
        padding: 10px 0 45px;
    }

    /* =====================================
       NAVIGATION BAR
    ===================================== */

    .navbar.medical-navbar {
        background: var(--dash-card) !important;

        border-bottom: 1px solid var(--dash-border);

        box-shadow:
            0 4px 20px rgba(30, 60, 90, .04);

        padding: 16px 20px;
    }

    .navbar.medical-navbar .navbar-brand {
        color: var(--dash-green) !important;

        font-size: 21px;
        font-weight: 750;

        letter-spacing: -.7px;
    }

    .admin-navbar-actions .btn-outline-light {
        color: var(--dash-muted);

        border: none;
        border-radius: 9px;

        padding: 10px 15px;

        font-size: 13px;
        font-weight: 600;

        transition: .2s ease;
    }

    .admin-navbar-actions .btn-outline-light:hover {
        background: #e5f2ed;
        color: #24765f;
    }

    .admin-navbar-actions a[href="dashboard.php"] {
        background: #e5f2ed;
        color: #24765f;
    }

    .admin-navbar-actions .text-white {
        color: var(--dash-muted) !important;
    }

    .admin-navbar-actions .btn-light {
        background: #24765f;
        color: #ffffff;

        border: none;
        border-radius: 9px;

        padding: 10px 18px;

        font-size: 13px;
        font-weight: 600;
    }

    .admin-navbar-actions .btn-light:hover {
        background: #195a49;
        color: white;
    }

    /* =====================================
       PAGE HEADING
    ===================================== */

    .dashboard-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;

        gap: 20px;

        margin-bottom: 28px;
        padding: 10px 0;
    }

    .dashboard-eyebrow {
        display: flex;
        align-items: center;

        gap: 8px;

        color: var(--dash-green);

        font-size: 11px;
        font-weight: 750;

        letter-spacing: 1.8px;
        text-transform: uppercase;

        margin-bottom: 10px;
    }

    .dashboard-heading h1 {
        color: var(--dash-text);

        font-size: 34px;
        font-weight: 750;

        letter-spacing: -1.2px;

        margin: 0 0 8px;
    }

    .dashboard-heading p {
        margin: 0;

        color: var(--dash-muted);
        font-size: 14px;
    }

    .heading-actions {
        display: flex;
        align-items: center;
        flex-wrap: wrap;

        gap: 12px;
    }

    /* =====================================
       GENERAL BUTTONS
    ===================================== */

    .dashboard-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;

        gap: 8px;

        min-height: 43px;

        padding: 10px 18px;

        border: 1px solid transparent;
        border-radius: 10px;

        font-size: 13px;
        font-weight: 650;

        text-decoration: none;

        transition: .2s ease;

        cursor: pointer;
    }

    .dashboard-button.primary {
        background: #24765f;
        color: #ffffff;

        box-shadow:
            0 5px 12px rgba(36, 118, 95, .15);
    }

    .dashboard-button.primary:hover {
        background: #195a49;
        color: #ffffff;

        transform: translateY(-1px);
    }

    .dashboard-button.secondary {
        background: var(--dash-card);

        color: var(--dash-green);
        border-color: var(--dash-border);
    }

    .dashboard-button.secondary:hover {
        background: #e5f2ed;
        color: #195a49;
    }

    .dashboard-button svg {
        flex-shrink: 0;
    }

    /* =====================================
       STATISTICS GRID
    ===================================== */

    .statistics-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));

        gap: 20px;

        margin-bottom: 28px;
    }

    .stat-card {
        position: relative;
        overflow: hidden;

        min-height: 175px;

        background: var(--dash-card);

        border: 1px solid var(--dash-border);
        border-radius: 18px;

        padding: 24px;

        box-shadow:
            0 5px 20px rgba(30, 60, 90, .04);

        transition:
            transform .2s ease,
            box-shadow .2s ease;
    }

    .stat-card:hover {
        transform: translateY(-3px);

        box-shadow:
            0 10px 25px rgba(30, 60, 90, .08);
    }

    .stat-card.total {
        border-top: 4px solid #4279d6;
    }

    .stat-card.valid {
        border-top: 4px solid #24765f;
    }

    .stat-card.invalid {
        border-top: 4px solid #d44353;
    }

    .stat-card::after {
        content: "";

        position: absolute;

        width: 150px;
        height: 150px;

        bottom: -65px;
        right: -55px;

        border-radius: 50%;

        pointer-events: none;
    }

    .stat-card.total::after {
        background: rgba(66, 121, 214, .06);
    }

    .stat-card.valid::after {
        background: rgba(36, 118, 95, .06);
    }

    .stat-card.invalid::after {
        background: rgba(212, 67, 83, .06);
    }

    .stat-top {
        display: flex;
        align-items: center;
        justify-content: space-between;

        gap: 10px;

        margin-bottom: 15px;
    }

    .stat-label {
        color: var(--dash-muted);

        font-size: 13px;
        font-weight: 600;
    }

    .stat-icon {
        display: flex;
        align-items: center;
        justify-content: center;

        width: 46px;
        height: 46px;

        flex-shrink: 0;

        border-radius: 13px;
    }

    .total .stat-icon {
        background: #e8f0ff;
        color: #4279d6;
    }

    .valid .stat-icon {
        background: #e4f4eb;
        color: #24765f;
    }

    .invalid .stat-icon {
        background: #fce7ea;
        color: #d44353;
    }

    .stat-number {
        font-size: 40px;
        font-weight: 750;

        letter-spacing: -1.5px;
        line-height: 1;

        margin-bottom: 12px;
    }

    .total .stat-number {
        color: #4279d6;
    }

    .valid .stat-number {
        color: #24765f;
    }

    .invalid .stat-number {
        color: #d44353;
    }

    .stat-description {
        color: var(--dash-muted);
        font-size: 12px;

        margin: 0;
    }

    /* =====================================
       PATIENT DIRECTORY CARD
    ===================================== */

    .directory-card {
        background: var(--dash-card);

        border: 1px solid var(--dash-border);
        border-radius: 18px;

        box-shadow:
            0 5px 20px rgba(30, 60, 90, .04);

        overflow: hidden;
    }

    .directory-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;

        gap: 15px;

        padding: 25px 26px 20px;
    }

    .directory-header h2 {
        color: var(--dash-text);

        font-size: 20px;
        font-weight: 750;

        letter-spacing: -.5px;

        margin: 0 0 5px;
    }

    .directory-header p {
        color: var(--dash-muted);
        font-size: 13px;

        margin: 0;
    }

    .record-count {
        display: inline-flex;
        align-items: center;

        gap: 6px;

        background: var(--dash-input);
        color: var(--dash-muted);

        border: 1px solid var(--dash-border);
        border-radius: 30px;

        padding: 7px 13px;

        font-size: 12px;
        font-weight: 600;
    }

    /* =====================================
       SEARCH AND FILTER
    ===================================== */

    .directory-filters {
        display: flex;
        align-items: flex-end;
        flex-wrap: wrap;

        gap: 14px;

        padding: 0 26px 24px;
    }

    .search-field {
        flex: 1;
        min-width: 230px;
    }

    .status-field {
        width: 210px;
    }

    .filter-label {
        display: block;

        color: var(--dash-text);

        font-size: 12px;
        font-weight: 650;

        margin-bottom: 8px;
    }

    .search-wrapper {
        position: relative;
    }

    .search-wrapper svg {
        position: absolute;

        left: 14px;
        top: 50%;

        transform: translateY(-50%);

        color: var(--dash-muted);

        pointer-events: none;
    }

    .dashboard-input {
        width: 100%;
        min-height: 44px;

        background: var(--dash-input);
        color: var(--dash-text);

        border: 1px solid var(--dash-border);
        border-radius: 10px;

        padding: 10px 14px;

        font-size: 13px;

        outline: none;

        transition: .2s ease;
    }

    .search-wrapper .dashboard-input {
        padding-left: 43px;
    }

    .dashboard-input::placeholder {
        color: var(--dash-muted);
    }

    .dashboard-input:focus {
        border-color: #71bba5;

        box-shadow:
            0 0 0 4px rgba(36, 118, 95, .09);
    }

    .dashboard-select {
        width: 100%;
        min-height: 44px;

        padding: 10px 35px 10px 14px;

        border: 1px solid var(--dash-border);
        border-radius: 10px;

        background-color: var(--dash-input);
        color: var(--dash-text);

        font-size: 13px;

        outline: none;
        cursor: pointer;
    }

    .dashboard-select:focus {
        border-color: #71bba5;

        box-shadow:
            0 0 0 4px rgba(36, 118, 95, .09);
    }

    .filter-button {
        min-height: 44px;
        padding: 10px 22px;
    }

    .clear-button {
        min-height: 44px;

        background: var(--dash-input);
        color: var(--dash-muted);

        border-color: var(--dash-border);
    }

    .clear-button:hover {
        color: var(--dash-text);
        background: var(--dash-border);
    }

    /* =====================================
       PATIENT TABLE
    ===================================== */

    .directory-table-wrapper {
        width: 100%;
        overflow-x: auto;

        border-top: 1px solid var(--dash-border);
    }

    .directory-table {
        width: 100%;

        border-collapse: collapse;
        margin: 0;

        font-size: 13px;
    }

    .directory-table thead th {
        padding: 16px 15px;

        background: var(--dash-table-head);
        color: var(--dash-muted);

        border-bottom: 1px solid var(--dash-border);

        font-size: 11px;
        font-weight: 750;

        letter-spacing: .4px;
        text-transform: uppercase;

        text-align: left;
        white-space: nowrap;
    }

    .directory-table thead th:first-child {
        padding-left: 26px;
    }

    .directory-table thead th:last-child {
        padding-right: 26px;
    }

    .directory-table tbody td {
        padding: 18px 15px;

        vertical-align: middle;

        color: var(--dash-text);

        border-bottom: 1px solid var(--dash-border);
    }

    .directory-table tbody td:first-child {
        padding-left: 26px;
    }

    .directory-table tbody td:last-child {
        padding-right: 26px;
    }

    .directory-table tbody tr:last-child td {
        border-bottom: none;
    }

    .directory-table tbody tr:hover {
        background: var(--dash-hover);
    }

    .directory-table tbody tr.invalid-row {
        background: #fffafb;
    }

    .directory-table tbody tr.invalid-row:hover {
        background: #fff3f4;
    }

    .record-id {
        color: var(--dash-muted) !important;

        font-size: 12px;
        font-weight: 600;

        white-space: nowrap;
    }

    /* =====================================
       PATIENT AVATAR AND NAME
    ===================================== */

    .patient-cell {
        display: flex;
        align-items: center;

        gap: 11px;

        min-width: 170px;
    }

    .patient-avatar {
        width: 40px;
        height: 40px;

        flex-shrink: 0;

        display: flex;
        align-items: center;
        justify-content: center;

        border-radius: 50%;

        background: #e4f1ec;
        color: #24765f;
    }

    .invalid-row .patient-avatar {
        background: #fce7ea;
        color: #c43a4b;
    }

    .patient-name {
        color: var(--dash-text);

        font-weight: 650;
        font-size: 13px;

        overflow-wrap: anywhere;

        margin-bottom: 3px;
    }

    .patient-reference {
        font-size: 11px;
        color: var(--dash-muted);
    }

    .date-cell,
    .contact-cell {
        white-space: nowrap;
    }

    .doctor-cell {
        min-width: 100px;
        overflow-wrap: anywhere;
    }

    .blood-label {
        display: inline-block;

        background: var(--dash-input);
        color: var(--dash-text);

        border: 1px solid var(--dash-border);
        border-radius: 7px;

        padding: 4px 8px;

        font-size: 12px;
        font-weight: 600;
    }

    /* =====================================
       RECORD STATUS BADGES
    ===================================== */

    .record-status {
        display: inline-flex;
        align-items: center;
        justify-content: center;

        gap: 6px;

        border-radius: 30px;

        padding: 6px 12px;

        font-size: 11px;
        font-weight: 650;

        white-space: nowrap;
    }

    .record-status.valid {
        background: #e4f4eb;
        color: #24765f;
    }

    .record-status.invalid {
        background: #fce7ea;
        color: #c43a4b;
    }

    .status-dot {
        width: 6px;
        height: 6px;

        border-radius: 50%;

        background: currentColor;
    }

    /* =====================================
       PATIENT ACTIONS
    ===================================== */

    .patient-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        flex-wrap: wrap;

        gap: 6px;

        min-width: 180px;
    }

    .action-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;

        gap: 5px;

        min-height: 32px;

        padding: 6px 10px;

        border: 1px solid transparent;
        border-radius: 8px;

        font-size: 11px;
        font-weight: 650;

        white-space: nowrap;
        text-decoration: none;

        transition: .2s ease;
    }

    .action-button.view {
        background: #eaf1fd;
        color: #376ac2;
        border-color: #dce8fc;
    }

    .action-button.view:hover {
        background: #4279d6;
        color: #ffffff;
    }

    .action-button.edit {
        background: #f0f4f7;
        color: #617383;
        border-color: #e2e9ef;
    }

    .action-button.edit:hover {
        background: #617383;
        color: #ffffff;
    }

    .action-button.invalidate {
        background: #fff0f1;
        color: #c43a4b;
        border-color: #f6dce0;
    }

    .action-button.invalidate:hover {
        background: #d44353;
        color: #ffffff;
    }

    /* =====================================
       EMPTY STATE
    ===================================== */

    .empty-state {
        padding: 55px 20px !important;
        text-align: center;
    }

    .empty-icon {
        width: 65px;
        height: 65px;

        display: flex;
        align-items: center;
        justify-content: center;

        margin: 0 auto 15px;

        border-radius: 18px;

        background: var(--dash-input);
        color: var(--dash-muted);
    }

    .empty-state h3 {
        font-size: 17px;
        font-weight: 700;

        color: var(--dash-text);

        margin-bottom: 8px;
    }

    .empty-state p {
        color: var(--dash-muted);
        font-size: 13px;

        margin-bottom: 18px;
    }

    /* =====================================
       DIRECTORY FOOTER
    ===================================== */

    .directory-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;

        gap: 10px;

        padding: 17px 26px;

        border-top: 1px solid var(--dash-border);

        color: var(--dash-muted);
        font-size: 12px;
    }

    .workspace-footer {
        text-align: center;

        padding: 30px 0 0;

        color: var(--dash-muted);
        font-size: 12px;
    }

    /* =====================================
       ALERTS
    ===================================== */

    .dashboard-workspace .alert {
        border-radius: 12px;

        padding: 14px 18px;

        font-size: 13px;

        margin-bottom: 22px;
    }

    /* =====================================
       SCROLLBAR
    ===================================== */

    .directory-table-wrapper::-webkit-scrollbar {
        height: 7px;
    }

    .directory-table-wrapper::-webkit-scrollbar-track {
        background: var(--dash-input);
    }

    .directory-table-wrapper::-webkit-scrollbar-thumb {
        background: #b7c7d3;
        border-radius: 10px;
    }

    /* =====================================
       KEYBOARD ACCESSIBILITY
    ===================================== */

    .dashboard-workspace a:focus-visible,
    .dashboard-workspace button:focus-visible {
        outline: 3px solid #71bba5;
        outline-offset: 3px;
    }

    /* =====================================
       DARK MODE
    ===================================== */

    [data-theme="dark"] {
        --dash-background: #101e2a;
        --dash-card: #192c38;
        --dash-text: #e2edf3;
        --dash-muted: #a0b5c2;
        --dash-border: #304653;
        --dash-green: #76d7be;
        --dash-input: #223b49;
        --dash-table-head: #223b49;
        --dash-hover: #223b49;
        color-scheme: dark;
    }

    [data-theme="dark"]
    .admin-navbar-actions a[href="dashboard.php"],

    [data-theme="dark"]
    .admin-navbar-actions .btn-outline-light:hover {
        background: #254b43;
        color: #76d7be;
    }

    [data-theme="dark"] .total .stat-icon,
    [data-theme="dark"] .action-button.view {
        background: #263d60;
        color: #a7c7ff;
        border-color: #36547c;
    }

    [data-theme="dark"] .valid .stat-icon,
    [data-theme="dark"] .record-status.valid,
    [data-theme="dark"] .patient-avatar {
        background: #24483e;
        color: #76d7be;
    }

    [data-theme="dark"] .invalid .stat-icon,
    [data-theme="dark"] .record-status.invalid,
    [data-theme="dark"] .invalid-row .patient-avatar,
    [data-theme="dark"] .action-button.invalidate {
        background: #522e38;
        color: #ffabb7;
        border-color: #70404b;
    }

    [data-theme="dark"] .total .stat-number {
        color: #8db8ff;
    }

    [data-theme="dark"] .valid .stat-number {
        color: #76d7be;
    }

    [data-theme="dark"] .invalid .stat-number {
        color: #ffabb7;
    }

    [data-theme="dark"]
    .directory-table tbody tr.invalid-row {
        background: #302831;
    }

    [data-theme="dark"]
    .directory-table tbody tr.invalid-row:hover {
        background: #3b303a;
    }

    [data-theme="dark"] .action-button.edit {
        background: #304653;
        color: #c1d2dc;
        border-color: #405968;
    }

    [data-theme="dark"]
    .dashboard-button.secondary:hover {
        background: #254b43;
        color: #76d7be;
    }

    /* =====================================
       RESPONSIVE TABLET
    ===================================== */

    @media (max-width: 1200px) {

        body > .container {
            padding-left: 22px;
            padding-right: 22px;
        }

        .directory-table {
            min-width: 1080px;
        }

        .navbar .admin-navbar-content {
            flex-wrap: wrap;
            gap: 15px;
        }

        .navbar .admin-navbar-actions {
            flex-wrap: wrap;
            justify-content: flex-start;
        }

    }

    /* =====================================
       RESPONSIVE MOBILE
    ===================================== */

    @media (max-width: 768px) {

        body > .container {
            padding-left: 14px;
            padding-right: 14px;
        }

        .navbar.medical-navbar {
            padding: 12px 8px;
        }

        .navbar.medical-navbar .navbar-brand {
            font-size: 18px;
        }

        .admin-navbar-actions .btn-outline-light {
            font-size: 12px;
            padding: 8px 10px;
        }

        .dashboard-heading h1 {
            font-size: 28px;
        }

        .statistics-grid {
            grid-template-columns: 1fr;
            gap: 12px;
        }

        .stat-card {
            min-height: 140px;
            padding: 20px;
        }

        .stat-number {
            font-size: 34px;
        }

        .directory-header {
            padding: 20px;
        }

        .directory-filters {
            padding: 0 20px 20px;
        }

        .search-field,
        .status-field {
            width: 100%;
            min-width: 0;
            flex-basis: 100%;
        }

        .filter-button {
            flex: 1;
        }

        .heading-actions {
            width: 100%;
        }

        .heading-actions .dashboard-button {
            flex: 1;
        }

        .directory-footer {
            padding: 16px 20px;
        }

    }

    @media (prefers-reduced-motion: reduce) {
        .dashboard-workspace * {
            transition: none !important;
        }
    }

</style>

<main class="dashboard-workspace">

    <!-- =====================================
         PAGE HEADING
    ====================================== -->

    <div class="dashboard-heading">

        <div>

            <div class="dashboard-eyebrow">

                <svg width="15"
                     height="15"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.8"
                     aria-hidden="true">

                    <rect x="3" y="3"
                          width="7" height="7"
                          rx="1"/>

                    <rect x="14" y="3"
                          width="7" height="7"
                          rx="1"/>

                    <rect x="3" y="14"
                          width="7" height="7"
                          rx="1"/>

                    <rect x="14" y="14"
                          width="7" height="7"
                          rx="1"/>

                </svg>

                Clinic workspace

            </div>

            <h1>Patient records</h1>

            <p>
                Manage and monitor your patients
                and their healthcare records.
            </p>

        </div>

        <div class="heading-actions">

            <!-- ADD DOCTOR -->

            <a href="user_create.php?role=Doctor"
               class="dashboard-button secondary">

                <svg width="18"
                     height="18"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.8"
                     stroke-linecap="round"
                     aria-hidden="true">

                    <circle cx="9" cy="7" r="4"/>

                    <path d="M2 21v-2a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v2"/>

                    <path d="M19 8v6M16 11h6"/>

                </svg>

                Add doctor

            </a>

            <!-- ADD PATIENT -->

            <a href="create.php"
               class="dashboard-button primary">

                <svg width="18"
                     height="18"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="2"
                     stroke-linecap="round"
                     aria-hidden="true">

                    <path d="M12 5v14M5 12h14"/>

                </svg>

                Add patient

            </a>

        </div>

    </div>

    <!-- =====================================
         FLASH MESSAGES
    ====================================== -->

    <?php if ($flash): ?>

        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>"
             role="alert">

            <?= htmlspecialchars($flash['message']) ?>

        </div>

    <?php endif; ?>

    <!-- =====================================
         STATISTICS CARDS
    ====================================== -->

    <div class="statistics-grid">

        <!-- TOTAL RECORDS -->

        <article class="stat-card total">

            <div class="stat-top">

                <span class="stat-label">
                    Total patient records
                </span>

                <div class="stat-icon">

                    <svg width="24"
                         height="24"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.7"
                         stroke-linecap="round"
                         aria-hidden="true">

                        <circle cx="9" cy="7" r="4"/>

                        <path d="M2 21v-2a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v2"/>

                        <path d="M17 3a4 4 0 0 1 0 8"/>

                        <path d="M22 21v-2a6 6 0 0 0-4-5.7"/>

                    </svg>

                </div>

            </div>

            <div class="stat-number">

                <?= $patientCount ?>

            </div>

            <p class="stat-description">

                All registered patient records.

            </p>

        </article>

        <!-- VALID RECORDS -->

        <article class="stat-card valid">

            <div class="stat-top">

                <span class="stat-label">
                    Valid records
                </span>

                <div class="stat-icon">

                    <svg width="24"
                         height="24"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.7"
                         stroke-linecap="round"
                         stroke-linejoin="round"
                         aria-hidden="true">

                        <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>

                        <path d="m9 12 2 2 4-4"/>

                    </svg>

                </div>

            </div>

            <div class="stat-number">

                <?= $validCount ?>

            </div>

            <p class="stat-description">

                Records not marked invalid.

            </p>

        </article>

        <!-- INVALID RECORDS -->

        <article class="stat-card invalid">

            <div class="stat-top">

                <span class="stat-label">
                    Invalid records
                </span>

                <div class="stat-icon">

                    <svg width="24"
                         height="24"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.8"
                         stroke-linecap="round"
                         stroke-linejoin="round"
                         aria-hidden="true">

                        <circle cx="12" cy="12" r="9"/>

                        <path d="M12 8v5"/>

                        <path d="M12 16h.01"/>

                    </svg>

                </div>

            </div>

            <div class="stat-number">

                <?= $invalidCount ?>

            </div>

            <p class="stat-description">

                Records flagged as invalid.

            </p>

        </article>

    </div>

    <!-- =====================================
         PATIENT DIRECTORY
    ====================================== -->

    <section class="directory-card">

        <div class="directory-header">

            <div>

                <h2>Patient directory</h2>

                <p>
                    View, search, and manage registered patients.
                </p>

            </div>

            <span class="record-count">

                <?= count($patients) ?>

                <?= count($patients) === 1
                    ? 'record'
                    : 'records' ?>

            </span>

        </div>

        <!-- SEARCH AND FILTER FORM -->

        <form method="GET"
              action="dashboard.php"
              class="directory-filters">

            <div class="search-field">

                <label for="patient-search"
                       class="filter-label">

                    Find a patient

                </label>

                <div class="search-wrapper">

                    <svg width="19"
                         height="19"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.8"
                         stroke-linecap="round"
                         aria-hidden="true">

                        <circle cx="10.5"
                                cy="10.5"
                                r="6.5"/>

                        <path d="m16 16 5 5"/>

                    </svg>

                    <input
                        id="patient-search"
                        type="search"
                        name="search"
                        class="dashboard-input"
                        placeholder="Search name, phone number, or record ID..."
                        value="<?= htmlspecialchars($search) ?>"
                    >

                </div>

            </div>

            <!-- STATUS FILTER -->

            <div class="status-field">

                <label for="record-status"
                       class="filter-label">

                    Record status

                </label>

                <select id="record-status"
                        name="status"
                        class="dashboard-select">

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

            <button type="submit"
                    class="dashboard-button primary filter-button">

                Search

            </button>

            <?php if ($search !== '' || $status !== ''): ?>

                <a href="dashboard.php"
                   class="dashboard-button clear-button">

                    Clear filters

                </a>

            <?php endif; ?>

        </form>

        <!-- =====================================
             PATIENT TABLE
        ====================================== -->

        <div class="directory-table-wrapper">

            <table class="directory-table">

                <thead>

                    <tr>

                        <th scope="col">ID</th>

                        <th scope="col">Patient name</th>

                        <th scope="col">Date of birth</th>

                        <th scope="col">Gender</th>

                        <th scope="col">Contact</th>

                        <th scope="col">Blood type</th>

                        <th scope="col">Doctor</th>

                        <th scope="col">Admission date</th>

                        <th scope="col">Status</th>

                        <th scope="col"
                            class="text-end">

                            Actions

                        </th>

                    </tr>

                </thead>

                <tbody>

                    <?php if (count($patients) === 0): ?>

                        <tr>

                            <td colspan="10"
                                class="empty-state">

                                <div class="empty-icon">

                                    <svg width="30"
                                         height="30"
                                         viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="1.5"
                                         stroke-linecap="round"
                                         aria-hidden="true">

                                        <circle cx="10.5"
                                                cy="10.5"
                                                r="6.5"/>

                                        <path d="m16 16 5 5"/>

                                    </svg>

                                </div>

                                <h3>No patient records found</h3>

                                <p>
                                    Try changing your search or filters.
                                </p>

                                <a href="dashboard.php"
                                   class="dashboard-button secondary">

                                    Clear filters

                                </a>

                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($patients as $p): ?>

                            <tr class="<?= $p['record_status'] === 'Invalid'
                                ? 'invalid-row'
                                : '' ?>">

                                <!-- RECORD ID -->

                                <td class="record-id">

                                    #<?= (int)$p['id'] ?>

                                </td>

                                <!-- PATIENT NAME -->

                                <td>

                                    <div class="patient-cell">

                                        <div class="patient-avatar">

                                            <svg width="20"
                                                 height="20"
                                                 viewBox="0 0 24 24"
                                                 fill="none"
                                                 stroke="currentColor"
                                                 stroke-width="1.7"
                                                 stroke-linecap="round"
                                                 aria-hidden="true">

                                                <circle cx="12"
                                                        cy="8"
                                                        r="4"/>

                                                <path d="M4 21v-2a7 7 0 0 1 7-7h2a7 7 0 0 1 7 7v2"/>

                                            </svg>

                                        </div>

                                        <div>

                                            <div class="patient-name">

                                                <?= htmlspecialchars($p['full_name']) ?>

                                            </div>

                                            <div class="patient-reference">

                                                Patient record

                                            </div>

                                        </div>

                                    </div>

                                </td>

                                <!-- DATE OF BIRTH -->

                                <td class="date-cell">

                                    <?= htmlspecialchars($p['date_of_birth']) ?>

                                </td>

                                <!-- GENDER -->

                                <td>

                                    <?= htmlspecialchars($p['gender']) ?>

                                </td>

                                <!-- CONTACT NUMBER -->

                                <td class="contact-cell">

                                    <?= htmlspecialchars($p['contact_number'] ?? '') ?>

                                </td>

                                <!-- BLOOD TYPE -->

                                <td>

                                    <?php if (!empty($p['blood_type'])): ?>

                                        <span class="blood-label">

                                            <?= htmlspecialchars($p['blood_type']) ?>

                                        </span>

                                    <?php else: ?>

                                        <span class="text-muted">
                                            —
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <!-- ATTENDING DOCTOR -->

                                <td class="doctor-cell">

                                    <?= htmlspecialchars($p['doctor_name'] ?? '') ?>

                                </td>

                                <!-- ADMISSION DATE -->

                                <td class="date-cell">

                                    <?= htmlspecialchars($p['admission_date'] ?? '') ?>

                                </td>

                                <!-- RECORD STATUS -->

                                <td>

                                    <?php if ($p['record_status'] === 'Invalid'): ?>

                                        <span class="record-status invalid">

                                            <span class="status-dot"></span>

                                            Invalid

                                        </span>

                                    <?php else: ?>

                                        <span class="record-status valid">

                                            <span class="status-dot"></span>

                                            Valid

                                        </span>

                                    <?php endif; ?>

                                </td>

                                <!-- PATIENT ACTIONS -->

                                <td>

                                    <div class="patient-actions">

                                        <!-- VIEW RECORD -->

                                        <a href="view.php?id=<?= (int)$p['id'] ?>"
                                           class="action-button view">

                                            <svg width="14"
                                                 height="14"
                                                 viewBox="0 0 24 24"
                                                 fill="none"
                                                 stroke="currentColor"
                                                 stroke-width="1.8"
                                                 aria-hidden="true">

                                                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>

                                                <circle cx="12"
                                                        cy="12"
                                                        r="3"/>

                                            </svg>

                                            View

                                        </a>

                                        <?php if ($p['record_status'] === 'Valid'): ?>

                                            <!-- EDIT PATIENT -->

                                            <a href="edit.php?id=<?= (int)$p['id'] ?>"
                                               class="action-button edit">

                                                <svg width="13"
                                                     height="13"
                                                     viewBox="0 0 24 24"
                                                     fill="none"
                                                     stroke="currentColor"
                                                     stroke-width="1.8"
                                                     stroke-linejoin="round"
                                                     aria-hidden="true">

                                                    <path d="m15 5 4 4"/>

                                                    <path d="M4 20l4-1 12-12-4-4L4 15z"/>

                                                </svg>

                                                Edit

                                            </a>

                                            <!-- MARK INVALID -->

                                            <a href="view.php?id=<?= (int)$p['id'] ?>#validity"
                                               class="action-button invalidate">

                                                <svg width="13"
                                                     height="13"
                                                     viewBox="0 0 24 24"
                                                     fill="none"
                                                     stroke="currentColor"
                                                     stroke-width="1.8"
                                                     stroke-linecap="round"
                                                     aria-hidden="true">

                                                    <circle cx="12"
                                                            cy="12"
                                                            r="9"/>

                                                    <path d="m9 9 6 6M15 9l-6 6"/>

                                                </svg>

                                                Mark Invalid

                                            </a>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- DIRECTORY FOOTER -->

        <div class="directory-footer">

            <span>

                Showing <?= count($patients) ?>
                of <?= $patientCount ?> patient records

            </span>

            <span>

                CareStash Health Records

            </span>

        </div>

    </section>

    <!-- WORKSPACE FOOTER -->

    <div class="workspace-footer">

        CareStash Health &middot; Clinic Management System

    </div>

</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
