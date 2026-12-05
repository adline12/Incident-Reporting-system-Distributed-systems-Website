<?php
session_start();

require_once 'database.php';

/*
|--------------------------------------------------------------------------
| ADMINISTRATOR ACCESS PROTECTION
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION['UserID'])) {
    header("Location: login.php");
    exit();
}

if (!isset($_SESSION['Role']) || $_SESSION['Role'] !== 'Administrator') {
    header("Location: login.php");
    exit();
}

/*
|--------------------------------------------------------------------------
| ADMINISTRATOR INFORMATION
|--------------------------------------------------------------------------
*/

$firstName = $_SESSION['FirstName'] ?? 'Administrator';
$lastName  = $_SESSION['LastName'] ?? '';
$username  = $_SESSION['Username'] ?? '';
$email     = $_SESSION['Email'] ?? '';

$fullName = trim($firstName . ' ' . $lastName);

/*
|--------------------------------------------------------------------------
| DASHBOARD STATISTICS
|--------------------------------------------------------------------------
*/

// Total incidents
$totalIncidents = 0;

$result = $conn->query("SELECT COUNT(*) AS total FROM Incidents");

if ($result) {
    $row = $result->fetch_assoc();
    $totalIncidents = $row['total'];
}


// Reported incidents
$reportedIncidents = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM Incidents
    WHERE Status = 'Reported'
");

if ($result) {
    $row = $result->fetch_assoc();
    $reportedIncidents = $row['total'];
}


// Under Investigation
$investigationIncidents = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM Incidents
    WHERE Status = 'Under Investigation'
");

if ($result) {
    $row = $result->fetch_assoc();
    $investigationIncidents = $row['total'];
}


// Resolved incidents
$resolvedIncidents = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM Incidents
    WHERE Status = 'Resolved'
");

if ($result) {
    $row = $result->fetch_assoc();
    $resolvedIncidents = $row['total'];
}


// Closed incidents
$closedIncidents = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM Incidents
    WHERE Status = 'Closed'
");

if ($result) {
    $row = $result->fetch_assoc();
    $closedIncidents = $row['total'];
}


// Total users
$totalUsers = 0;

$result = $conn->query("SELECT COUNT(*) AS total FROM Users");

if ($result) {
    $row = $result->fetch_assoc();
    $totalUsers = $row['total'];
}


// Total students
$totalStudents = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM Users
    WHERE Role = 'Student'
");

if ($result) {
    $row = $result->fetch_assoc();
    $totalStudents = $row['total'];
}


// Total instructors
$totalInstructors = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM Users
    WHERE Role = 'Instructor'
");

if ($result) {
    $row = $result->fetch_assoc();
    $totalInstructors = $row['total'];
}


// Total staff
$totalStaff = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM Users
    WHERE Role = 'Staff'
");

if ($result) {
    $row = $result->fetch_assoc();
    $totalStaff = $row['total'];
}


/*
|--------------------------------------------------------------------------
| RECENT INCIDENTS
|--------------------------------------------------------------------------
*/

$recentIncidents = [];

$sql = "
    SELECT 
        i.IncidentID,
        i.DateTimeOfIncident,
        i.IncidentDescription,
        i.Status,
        u.FirstName,
        u.LastName,
        it.IncidentTypeName
    FROM Incidents i
    LEFT JOIN Users u 
        ON i.ReporterUserID = u.UserID
    LEFT JOIN IncidentTypes it
        ON i.IncidentTypeID = it.IncidentTypeID
    ORDER BY i.DateTimeOfIncident DESC
    LIMIT 6
";

$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $recentIncidents[] = $row;
    }
}


/*
|--------------------------------------------------------------------------
| STATUS PERCENTAGE
|--------------------------------------------------------------------------
*/

$reportedPercentage = 0;
$investigationPercentage = 0;
$resolvedPercentage = 0;
$closedPercentage = 0;

if ($totalIncidents > 0) {

    $reportedPercentage =
        round(($reportedIncidents / $totalIncidents) * 100);

    $investigationPercentage =
        round(($investigationIncidents / $totalIncidents) * 100);

    $resolvedPercentage =
        round(($resolvedIncidents / $totalIncidents) * 100);

    $closedPercentage =
        round(($closedIncidents / $totalIncidents) * 100);
}


/*
|--------------------------------------------------------------------------
| HELPER FOR STATUS BADGES
|--------------------------------------------------------------------------
*/

function statusClass($status)
{
    switch ($status) {

        case 'Reported':
            return 'status-reported';

        case 'Under Investigation':
            return 'status-investigation';

        case 'Resolved':
            return 'status-resolved';

        case 'Closed':
            return 'status-closed';

        default:
            return 'status-default';
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Administrator Dashboard | Incident Reporting System</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: "Segoe UI", Arial, sans-serif;
            background: #f4f7fb;
            color: #1f2937;
        }

        /* =========================
           SIDEBAR
        ========================= */

        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 250px;
            height: 100vh;
            background: linear-gradient(180deg, #092c4c, #064e5c);
            color: white;
            padding: 25px 18px;
            z-index: 1000;
        }

        .logo-area {
            text-align: center;
            padding-bottom: 25px;
            border-bottom: 1px solid rgba(255,255,255,0.15);
            margin-bottom: 25px;
        }

        .logo-icon {
            width: 55px;
            height: 55px;
            margin: auto;
            border-radius: 15px;
            background: #f4b942;
            color: #092c4c;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 25px;
            font-weight: bold;
        }

        .logo-area h2 {
            margin-top: 12px;
            font-size: 19px;
        }

        .logo-area p {
            font-size: 12px;
            opacity: 0.7;
            margin-top: 5px;
        }

        .menu-title {
            font-size: 11px;
            text-transform: uppercase;
            opacity: 0.5;
            margin: 20px 12px 10px;
            letter-spacing: 1px;
        }

        .nav-link {
            display: flex;
            align-items: center;
            gap: 13px;
            color: white;
            text-decoration: none;
            padding: 13px 14px;
            border-radius: 10px;
            margin-bottom: 6px;
            font-size: 14px;
            transition: 0.3s;
        }

        .nav-link:hover,
        .nav-link.active {
            background: rgba(255,255,255,0.14);
        }

        .nav-icon {
            width: 25px;
            text-align: center;
            font-size: 17px;
        }

        .logout {
            position: absolute;
            bottom: 25px;
            left: 18px;
            right: 18px;
        }

        .logout a {
            background: rgba(220,38,38,0.18);
        }

        .logout a:hover {
            background: rgba(220,38,38,0.35);
        }


        /* =========================
           MAIN CONTENT
        ========================= */

        .main {
            margin-left: 250px;
            min-height: 100vh;
        }

        /* =========================
           TOP BAR
        ========================= */

        .topbar {
            height: 75px;
            background: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 35px;
            border-bottom: 1px solid #e5e7eb;
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
        }

        .page-title h1 {
            font-size: 23px;
            color: #092c4c;
        }

        .page-title p {
            color: #718096;
            font-size: 13px;
            margin-top: 3px;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .profile-avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #0f8b8d;
            color: white;
            display: flex;
            justify-content: center;
            align-items: center;
            font-weight: bold;
        }

        .profile-text strong {
            display: block;
            font-size: 14px;
            color: #1f2937;
        }

        .profile-text span {
            font-size: 12px;
            color: #718096;
        }


        /* =========================
           CONTENT
        ========================= */

        .content {
            padding: 30px 35px;
        }

        .welcome {
            background: linear-gradient(
                135deg,
                #092c4c,
                #0f8b8d
            );
            color: white;
            border-radius: 18px;
            padding: 28px 30px;
            margin-bottom: 25px;
            position: relative;
            overflow: hidden;
        }

        .welcome::after {
            content: "";
            position: absolute;
            width: 200px;
            height: 200px;
            right: -70px;
            top: -80px;
            border-radius: 50%;
            background: rgba(255,255,255,0.08);
        }

        .welcome h2 {
            font-size: 24px;
            margin-bottom: 8px;
        }

        .welcome p {
            opacity: 0.85;
            font-size: 14px;
        }

        .welcome-badge {
            display: inline-block;
            margin-top: 15px;
            background: #f4b942;
            color: #092c4c;
            padding: 7px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }


        /* =========================
           STATISTICS
        ========================= */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 21px;
            border: 1px solid #e8edf3;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.04);
            transition: 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.08);
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .stat-icon {
            width: 45px;
            height: 45px;
            border-radius: 12px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 20px;
        }

        .blue {
            background: #e7f1fb;
            color: #1769aa;
        }

        .red {
            background: #fdecec;
            color: #d92d20;
        }

        .orange {
            background: #fff2df;
            color: #d97706;
        }

        .green {
            background: #e8f7ef;
            color: #16804b;
        }

        .dark {
            background: #edf0f3;
            color: #374151;
        }

        .stat-card h3 {
            font-size: 29px;
            margin-top: 15px;
            color: #092c4c;
        }

        .stat-card p {
            font-size: 13px;
            color: #718096;
            margin-top: 3px;
        }


        /* =========================
           TWO COLUMN AREA
        ========================= */

        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 22px;
            margin-bottom: 25px;
        }

        .panel {
            background: white;
            border-radius: 15px;
            border: 1px solid #e8edf3;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.04);
            overflow: hidden;
        }

        .panel-header {
            padding: 20px 22px;
            border-bottom: 1px solid #edf0f4;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .panel-header h3 {
            font-size: 16px;
            color: #092c4c;
        }

        .panel-header a {
            text-decoration: none;
            color: #0f8b8d;
            font-size: 12px;
            font-weight: 600;
        }


        /* =========================
           INCIDENT TABLE
        ========================= */

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            text-align: left;
            font-size: 11px;
            text-transform: uppercase;
            color: #718096;
            padding: 14px 20px;
            background: #f8fafc;
            letter-spacing: 0.5px;
        }

        td {
            padding: 15px 20px;
            border-top: 1px solid #edf0f4;
            font-size: 13px;
        }

        .incident-description {
            max-width: 230px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .reporter {
            color: #4b5563;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-reported {
            background: #fdecec;
            color: #c53030;
        }

        .status-investigation {
            background: #fff2df;
            color: #b45309;
        }

        .status-resolved {
            background: #e8f7ef;
            color: #16804b;
        }

        .status-closed {
            background: #edf0f3;
            color: #374151;
        }

        .status-default {
            background: #eef2ff;
            color: #4338ca;
        }


        /* =========================
           QUICK ACTIONS
        ========================= */

        .quick-actions {
            padding: 20px;
        }

        .action {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 13px;
            text-decoration: none;
            color: #374151;
            border-radius: 10px;
            margin-bottom: 8px;
            transition: 0.3s;
            background: #f8fafc;
        }

        .action:hover {
            background: #eaf6f6;
            color: #0f8b8d;
            transform: translateX(3px);
        }

        .action-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            display: flex;
            justify-content: center;
            align-items: center;
            background: white;
            font-size: 17px;
        }

        .action-text strong {
            display: block;
            font-size: 13px;
        }

        .action-text span {
            display: block;
            font-size: 11px;
            color: #718096;
            margin-top: 2px;
        }


        /* =========================
           OVERVIEW
        ========================= */

        .overview {
            padding: 20px 22px;
        }

        .overview-item {
            margin-bottom: 20px;
        }

        .overview-label {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            margin-bottom: 7px;
        }

        .progress {
            width: 100%;
            height: 8px;
            background: #edf0f4;
            border-radius: 20px;
            overflow: hidden;
        }

        .progress-bar {
            height: 100%;
            border-radius: 20px;
        }

        .progress-red {
            background: #d92d20;
        }

        .progress-orange {
            background: #f59e0b;
        }

        .progress-green {
            background: #16a34a;
        }

        .progress-dark {
            background: #475569;
        }


        /* =========================
           USER SUMMARY
        ========================= */

        .user-summary {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            padding: 22px;
        }

        .user-box {
            background: #f8fafc;
            padding: 18px;
            border-radius: 12px;
            text-align: center;
        }

        .user-box strong {
            display: block;
            font-size: 23px;
            color: #092c4c;
        }

        .user-box span {
            font-size: 12px;
            color: #718096;
        }


        /* =========================
           FOOTER
        ========================= */

        .footer {
            text-align: center;
            color: #9ca3af;
            font-size: 11px;
            padding: 25px;
        }


        /* =========================
           RESPONSIVE DESIGN
        ========================= */

        @media (max-width: 1100px) {

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .dashboard-grid {
                grid-template-columns: 1fr;
            }
        }


        @media (max-width: 750px) {

            .sidebar {
                width: 70px;
                padding: 15px 8px;
            }

            .logo-area h2,
            .logo-area p,
            .menu-title,
            .nav-link span,
            .logout span {
                display: none;
            }

            .logo-icon {
                width: 45px;
                height: 45px;
            }

            .nav-link {
                justify-content: center;
            }

            .main {
                margin-left: 70px;
            }

            .topbar {
                padding: 0 18px;
            }

            .content {
                padding: 20px 15px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .user-summary {
                grid-template-columns: 1fr;
            }

            .profile-text {
                display: none;
            }
        }

    </style>

</head>


<body>


<!-- =========================================================
     SIDEBAR
========================================================= -->

<div class="sidebar">

    <div class="logo-area">

        <div class="logo-icon">
            IR
        </div>

        <h2>Incident Reporting</h2>

        <p>Safety Management System</p>

    </div>


    <div class="menu-title">
        Main Menu
    </div>


    <a href="administrator.php"
       class="nav-link active">

        <div class="nav-icon">🏠</div>

        <span>Dashboard</span>

    </a>


    <a href="manage_users.php"
       class="nav-link">

        <div class="nav-icon">👥</div>

        <span>Manage Users</span>

    </a>


    <a href="view_incidents.php"
       class="nav-link">

        <div class="nav-icon">📋</div>

        <span>Incidents</span>

    </a>


    <a href="incident_types.php"
       class="nav-link">

        <div class="nav-icon">🏷️</div>

        <span>Incident Types</span>

    </a>


    <div class="menu-title">
        Management
    </div>


    <a href="reports.php"
       class="nav-link">

        <div class="nav-icon">📊</div>

        <span>Reports</span>

    </a>


    <a href="investigations.php"
       class="nav-link">

        <div class="nav-icon">🔍</div>

        <span>Investigations</span>

    </a>


    <a href="notifications.php"
       class="nav-link">

        <div class="nav-icon">🔔</div>

        <span>Notifications</span>

    </a>


    <div class="logout">

        <a href="logout.php"
           class="nav-link">

            <div class="nav-icon">🚪</div>

            <span>Logout</span>

        </a>

    </div>

</div>



<!-- =========================================================
     MAIN CONTENT
========================================================= -->

<div class="main">


    <!-- TOP BAR -->

    <div class="topbar">

        <div class="page-title">

            <h1>Administrator Dashboard</h1>

            <p>Incident Reporting & Safety Management System</p>

        </div>


        <div class="admin-profile">

            <div class="profile-avatar">

                <?php
                echo strtoupper(substr($firstName, 0, 1));
                ?>

            </div>


            <div class="profile-text">

                <strong>
                    <?php echo htmlspecialchars($fullName); ?>
                </strong>

                <span>
                    Administrator
                </span>

            </div>

        </div>

    </div>



    <!-- CONTENT -->

    <div class="content">


        <!-- WELCOME -->

        <div class="welcome">

            <h2>
                Welcome back, <?php echo htmlspecialchars($firstName); ?>! 👋
            </h2>

            <p>
                Here is an overview of incidents and safety activities
                within the institution.
            </p>

            <div class="welcome-badge">
                Administrator Access
            </div>

        </div>



        <!-- STATISTICS -->

        <div class="stats-grid">


            <div class="stat-card">

                <div class="stat-top">

                    <div>

                        <p>Total Incidents</p>

                    </div>

                    <div class="stat-icon blue">
                        📋
                    </div>

                </div>

                <h3>
                    <?php echo $totalIncidents; ?>
                </h3>

                <p>All recorded incidents</p>

            </div>



            <div class="stat-card">

                <div class="stat-top">

                    <div>

                        <p>Reported</p>

                    </div>

                    <div class="stat-icon red">
                        ⚠️
                    </div>

                </div>

                <h3>
                    <?php echo $reportedIncidents; ?>
                </h3>

                <p>Awaiting investigation</p>

            </div>



            <div class="stat-card">

                <div class="stat-top">

                    <div>

                        <p>Under Investigation</p>

                    </div>

                    <div class="stat-icon orange">
                        🔍
                    </div>

                </div>

                <h3>
                    <?php echo $investigationIncidents; ?>
                </h3>

                <p>Currently being investigated</p>

            </div>



            <div class="stat-card">

                <div class="stat-top">

                    <div>

                        <p>Resolved</p>

                    </div>

                    <div class="stat-icon green">
                        ✓
                    </div>

                </div>

                <h3>
                    <?php echo $resolvedIncidents; ?>
                </h3>

                <p>Successfully resolved</p>

            </div>

        </div>



        <!-- SECOND STAT ROW -->

        <div class="stats-grid">


            <div class="stat-card">

                <div class="stat-top">

                    <div>
                        <p>Closed Incidents</p>
                    </div>

                    <div class="stat-icon dark">
                        ✓
                    </div>

                </div>

                <h3>
                    <?php echo $closedIncidents; ?>
                </h3>

                <p>Completed incident cases</p>

            </div>



            <div class="stat-card">

                <div class="stat-top">

                    <div>
                        <p>Total Users</p>
                    </div>

                    <div class="stat-icon blue">
                        👥
                    </div>

                </div>

                <h3>
                    <?php echo $totalUsers; ?>
                </h3>

                <p>Registered system users</p>

            </div>



            <div class="stat-card">

                <div class="stat-top">

                    <div>
                        <p>Students</p>
                    </div>

                    <div class="stat-icon green">
                        🎓
                    </div>

                </div>

                <h3>
                    <?php echo $totalStudents; ?>
                </h3>

                <p>Registered students</p>

            </div>



            <div class="stat-card">

                <div class="stat-top">

                    <div>
                        <p>Staff & Instructors</p>
                    </div>

                    <div class="stat-icon orange">
                        👨‍🏫
                    </div>

                </div>

                <h3>
                    <?php echo $totalStaff + $totalInstructors; ?>
                </h3>

                <p>Institutional personnel</p>

            </div>

        </div>



        <!-- RECENT INCIDENTS + QUICK ACTIONS -->

        <div class="dashboard-grid">


            <!-- RECENT INCIDENTS -->

            <div class="panel">

                <div class="panel-header">

                    <h3>Recent Incidents</h3>

                    <a href="view_incidents.php">
                        View All →
                    </a>

                </div>


                <div class="table-wrapper">

                    <table>

                        <thead>

                            <tr>

                                <th>ID</th>

                                <th>Type</th>

                                <th>Description</th>

                                <th>Reporter</th>

                                <th>Status</th>

                            </tr>

                        </thead>


                        <tbody>

                        <?php if (count($recentIncidents) > 0): ?>

                            <?php foreach ($recentIncidents as $incident): ?>

                                <tr>

                                    <td>
                                        #<?php
                                        echo htmlspecialchars(
                                            $incident['IncidentID']
                                        );
                                        ?>
                                    </td>


                                    <td>
                                        <?php
                                        echo htmlspecialchars(
                                            $incident['IncidentTypeName']
                                            ?? 'Not specified'
                                        );
                                        ?>
                                    </td>


                                    <td>

                                        <div class="incident-description">

                                            <?php
                                            echo htmlspecialchars(
                                                $incident['IncidentDescription']
                                            );
                                            ?>

                                        </div>

                                    </td>


                                    <td class="reporter">

                                        <?php
                                        echo htmlspecialchars(
                                            trim(
                                                ($incident['FirstName'] ?? '') .
                                                ' ' .
                                                ($incident['LastName'] ?? '')
                                            )
                                        );
                                        ?>

                                    </td>


                                    <td>

                                        <span class="status
                                            <?php
                                            echo statusClass(
                                                $incident['Status']
                                            );
                                            ?>">

                                            <?php
                                            echo htmlspecialchars(
                                                $incident['Status']
                                            );
                                            ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="5"
                                    style="text-align:center;
                                           padding:30px;
                                           color:#718096;">

                                    No incidents have been recorded yet.

                                </td>

                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>



            <!-- QUICK ACTIONS -->

            <div class="panel">

                <div class="panel-header">

                    <h3>Quick Actions</h3>

                </div>


                <div class="quick-actions">


                    <a href="manage_users.php"
                       class="action">

                        <div class="action-icon">
                            👥
                        </div>

                        <div class="action-text">

                            <strong>Manage Users</strong>

                            <span>
                                Add and manage system users
                            </span>

                        </div>

                    </a>



                    <a href="view_incidents.php"
                       class="action">

                        <div class="action-icon">
                            📋
                        </div>

                        <div class="action-text">

                            <strong>View Incidents</strong>

                            <span>
                                Review reported incidents
                            </span>

                        </div>

                    </a>



                    <a href="reports.php"
                       class="action">

                        <div class="action-icon">
                            📊
                        </div>

                        <div class="action-text">

                            <strong>Generate Reports</strong>

                            <span>
                                Analyze incident information
                            </span>

                        </div>

                    </a>



                    <a href="investigations.php"
                       class="action">

                        <div class="action-icon">
                            🔍
                        </div>

                        <div class="action-text">

                            <strong>Investigations</strong>

                            <span>
                                Manage incident investigations
                            </span>

                        </div>

                    </a>



                </div>

            </div>

        </div>



        <!-- INCIDENT OVERVIEW -->

        <div class="dashboard-grid">


            <div class="panel">

                <div class="panel-header">

                    <h3>Incident Status Overview</h3>

                </div>


                <div class="overview">


                    <div class="overview-item">

                        <div class="overview-label">

                            <span>Reported</span>

                            <strong>
                                <?php echo $reportedPercentage; ?>%
                            </strong>

                        </div>

                        <div class="progress">

                            <div class="progress-bar progress-red"
                                 style="width:<?php
                                 echo $reportedPercentage;
                                 ?>%;">

                            </div>

                        </div>

                    </div>



                    <div class="overview-item">

                        <div class="overview-label">

                            <span>Under Investigation</span>

                            <strong>
                                <?php echo $investigationPercentage; ?>%
                            </strong>

                        </div>

                        <div class="progress">

                            <div class="progress-bar progress-orange"
                                 style="width:<?php
                                 echo $investigationPercentage;
                                 ?>%;">

                            </div>

                        </div>

                    </div>



                    <div class="overview-item">

                        <div class="overview-label">

                            <span>Resolved</span>

                            <strong>
                                <?php echo $resolvedPercentage; ?>%
                            </strong>

                        </div>

                        <div class="progress">

                            <div class="progress-bar progress-green"
                                 style="width:<?php
                                 echo $resolvedPercentage;
                                 ?>%;">

                            </div>

                        </div>

                    </div>



                    <div class="overview-item">

                        <div class="overview-label">

                            <span>Closed</span>

                            <strong>
                                <?php echo $closedPercentage; ?>%
                            </strong>

                        </div>

                        <div class="progress">

                            <div class="progress-bar progress-dark"
                                 style="width:<?php
                                 echo $closedPercentage;
                                 ?>%;">

                            </div>

                        </div>

                    </div>


                </div>

            </div>



            <!-- USER SUMMARY -->

            <div class="panel">

                <div class="panel-header">

                    <h3>User Summary</h3>

                </div>


                <div class="user-summary">


                    <div class="user-box">

                        <strong>
                            <?php echo $totalStudents; ?>
                        </strong>

                        <span>Students</span>

                    </div>


                    <div class="user-box">

                        <strong>
                            <?php echo $totalInstructors; ?>
                        </strong>

                        <span>Instructors</span>

                    </div>


                    <div class="user-box">

                        <strong>
                            <?php echo $totalStaff; ?>
                        </strong>

                        <span>Staff</span>

                    </div>


                </div>

            </div>

        </div>



    </div>


    <!-- FOOTER -->

    <div class="footer">

        Incident Reporting & Safety Management System
        © <?php echo date('Y'); ?>

    </div>


</div>


</body>

</html>