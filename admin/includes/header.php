
<?php
$currentPage = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        <?= isset($page_title)
            ? htmlspecialchars($page_title) . ' - '
            : '' ?>
        CareStash Health Records
    </title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <link href="../assets/css/medical.css"
          rel="stylesheet">

    <link href="../assets/css/admin-sidebar.css"
          rel="stylesheet">

    <link href="../assets/css/portal-unified.css"
          rel="stylesheet">

    <script src="../assets/js/medical-theme.js"
            defer></script>

</head>

<body class="admin-layout">

    <!-- MOBILE SIDEBAR TOGGLE -->

    <button type="button"
            class="sidebar-toggle"
            id="sidebarToggle"
            aria-label="Open navigation"
            aria-expanded="false"
            aria-controls="adminSidebar">

        <i class="bi bi-list"></i>

    </button>

    <div class="sidebar-overlay"
         id="sidebarOverlay"></div>

    <!-- LEFT SIDEBAR -->

    <aside class="admin-sidebar"
           id="adminSidebar">

        <!-- BRAND -->

        <a href="dashboard.php"
           class="sidebar-brand">

            <strong>CareStash</strong>

            <span>Health Records</span>

        </a>

        <!-- NAVIGATION -->

        <?php if (isset($_SESSION['admin_id'])): ?>

            <div class="sidebar-section-label">
                Workspace
            </div>

            <nav class="sidebar-navigation"
                 aria-label="Admin navigation">

                
<!-- DASHBOARD -->

<a href="dashboard.php"
   class="sidebar-link <?= in_array($currentPage, [
       'dashboard.php',
       'create.php',
       'edit.php',
       'view.php'
   ], true) ? 'active' : '' ?>">

    <i class="bi bi-grid"></i>

    <span>Dashboard</span>

</a>


                <!-- CALENDAR -->

                <a href="calendar.php"
                   class="sidebar-link <?= $currentPage === 'calendar.php' ? 'active' : '' ?>">

                    <i class="bi bi-calendar3"></i>

                    <span>Calendar</span>

                </a>

                <!-- DOCUMENT STATUS -->

                <a href="document_verification.php"
                   class="sidebar-link <?= in_array($currentPage, ['document_verification.php', 'document_create.php'], true) ? 'active' : '' ?>">

                    <i class="bi bi-files"></i>

                    <span>Document status</span>

                </a>

                <!-- USERS -->

                <a href="users.php"
                   class="sidebar-link <?= in_array($currentPage, [
                       'users.php',
                       'user_create.php',
                       'user_edit.php'
                   ], true) ? 'active' : '' ?>">

                    <i class="bi bi-person-gear"></i>

                    <span>Users</span>

                </a>

            </nav>

            <!-- ACCOUNT SECTION -->

            <div class="sidebar-account">

                <div class="sidebar-user">

                    <div class="sidebar-avatar">

                        <?= htmlspecialchars(strtoupper(
                            substr(
                                $_SESSION['admin_username'] ?? 'A',
                                0,
                                1
                            )
                        )) ?>

                    </div>

                    <div class="sidebar-user-info">

                        <strong>

                            <?= htmlspecialchars(
                                $_SESSION['admin_username'] ?? 'Admin'
                            ) ?>

                        </strong>

                        <span>Administrator</span>

                    </div>

                </div>

                <!-- LOGOUT -->

                <a href="logout.php"
                   class="sidebar-link logout-link">

                    <i class="bi bi-box-arrow-right"></i>

                    <span>Sign out</span>

                </a>

            </div>

        <?php endif; ?>

    </aside>

    <!-- MAIN WORKSPACE -->

    <div class="admin-main">

        <div class="admin-topbar">

            <div class="workspace-breadcrumb">

                <span>Workspace</span>

                <i class="bi bi-chevron-right"></i>

                <strong>
                    <?= htmlspecialchars($page_title ?? 'Dashboard') ?>
                </strong>

            </div>

            <div class="topbar-account">

                <span class="online-dot"></span>

                <span>Administrator</span>

            </div>

        </div>

        <div class="container admin-content pb-5">
