<?php
session_start();

require_once 'database.php';


/* =========================================================
   ADMINISTRATOR ACCESS
========================================================= */

if (!isset($_SESSION['UserID'])) {
    header("Location: login.php");
    exit();
}

if (!isset($_SESSION['Role']) || $_SESSION['Role'] !== 'Administrator') {
    header("Location: login.php");
    exit();
}


$message = "";
$error = "";


/* =========================================================
   UPDATE INCIDENT
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['action'])
    && $_POST['action'] === 'update_incident'
) {

    $incidentID = intval($_POST['IncidentID']);
    $status = trim($_POST['Status']);
    $resolution = trim($_POST['ResolutionDetails']);

    $allowedStatuses = [
        'Reported',
        'Under Investigation',
        'Resolved',
        'Closed'
    ];

    if (!in_array($status, $allowedStatuses, true)) {

        $error = "Invalid incident status.";

    } else {

        $stmt = $conn->prepare(
            "UPDATE Incidents
             SET Status = ?,
                 ResolutionDetails = ?
             WHERE IncidentID = ?"
        );

        $stmt->bind_param(
            "ssi",
            $status,
            $resolution,
            $incidentID
        );

        if ($stmt->execute()) {

            $message = "Incident updated successfully.";

        } else {

            $error = "Unable to update the incident.";
        }

        $stmt->close();
    }
}


/* =========================================================
   SEARCH AND FILTER
========================================================= */

$search = trim($_GET['search'] ?? "");
$statusFilter = $_GET['status'] ?? "";


$sql = "
    SELECT *
    FROM Incidents
    WHERE 1=1
";

$params = [];
$types = "";


/*
   Search by incident ID, description or location ID.
*/

if ($search !== "") {

    $sql .= "
        AND (
            CAST(IncidentID AS CHAR) LIKE ?
            OR IncidentDescription LIKE ?
            OR CAST(LocationID AS CHAR) LIKE ?
        )
    ";

    $searchValue = "%" . $search . "%";

    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;

    $types .= "sss";
}


if ($statusFilter !== "") {

    $sql .= " AND Status = ? ";

    $params[] = $statusFilter;
    $types .= "s";
}


$sql .= "
    ORDER BY DateTimeOfIncident DESC
";


$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$incidentsResult = $stmt->get_result();


/* =========================================================
   LOAD USERS
========================================================= */

$userMap = [];

$userResult = $conn->query(
    "SELECT UserID, FirstName, LastName
     FROM Users"
);

if ($userResult) {

    while ($user = $userResult->fetch_assoc()) {

        $userMap[$user['UserID']] =
            trim(
                $user['FirstName']
                . " "
                . $user['LastName']
            );
    }
}


/* =========================================================
   LOAD INCIDENT TYPES
========================================================= */

$typeMap = [];

$typeResult = $conn->query(
    "SELECT *
     FROM IncidentTypes"
);

if ($typeResult) {

    while ($type = $typeResult->fetch_assoc()) {

        $typeID = $type['IncidentTypeID'];

        /*
         * The existing project uses IncidentTypeName.
         * If the database contains another descriptive
         * field, this safely falls back to it.
         */

        if (isset($type['IncidentTypeName'])) {

            $typeName = $type['IncidentTypeName'];

        } elseif (isset($type['Name'])) {

            $typeName = $type['Name'];

        } elseif (isset($type['TypeName'])) {

            $typeName = $type['TypeName'];

        } else {

            $typeName = "Incident Type #" . $typeID;
        }

        $typeMap[$typeID] = $typeName;
    }
}


/* =========================================================
   STATISTICS
========================================================= */

$totalIncidents = 0;
$reported = 0;
$investigation = 0;
$resolved = 0;
$closed = 0;


$countResult = $conn->query(
    "SELECT Status, COUNT(*) AS total
     FROM Incidents
     GROUP BY Status"
);

if ($countResult) {

    while ($row = $countResult->fetch_assoc()) {

        $totalIncidents += $row['total'];

        switch ($row['Status']) {

            case 'Reported':
                $reported = $row['total'];
                break;

            case 'Under Investigation':
                $investigation = $row['total'];
                break;

            case 'Resolved':
                $resolved = $row['total'];
                break;

            case 'Closed':
                $closed = $row['total'];
                break;
        }
    }
}


/* =========================================================
   VIEW ONE INCIDENT
========================================================= */

$viewIncident = null;

if (isset($_GET['view'])) {

    $viewID = intval($_GET['view']);

    $stmtView = $conn->prepare(
        "SELECT *
         FROM Incidents
         WHERE IncidentID = ?
         LIMIT 1"
    );

    $stmtView->bind_param("i", $viewID);

    $stmtView->execute();

    $viewResult = $stmtView->get_result();

    if ($viewResult->num_rows === 1) {

        $viewIncident = $viewResult->fetch_assoc();
    }

    $stmtView->close();
}


/* =========================================================
   STATUS CLASS
========================================================= */

function incidentStatusClass($status)
{
    switch ($status) {

        case 'Reported':
            return 'reported';

        case 'Under Investigation':
            return 'investigation';

        case 'Resolved':
            return 'resolved';

        case 'Closed':
            return 'closed';

        default:
            return 'default-status';
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Incidents | Incident Reporting System</title>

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


/* SIDEBAR */

.sidebar {
    position: fixed;
    left: 0;
    top: 0;
    width: 250px;
    height: 100vh;
    background: linear-gradient(180deg, #092c4c, #064e5c);
    color: white;
    padding: 25px 18px;
}

.logo-area {
    text-align: center;
    padding-bottom: 25px;
    border-bottom: 1px solid rgba(255,255,255,.15);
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
    font-size: 22px;
    font-weight: bold;
}

.logo-area h2 {
    margin-top: 12px;
    font-size: 18px;
}

.logo-area p {
    font-size: 11px;
    opacity: .7;
    margin-top: 5px;
}

.menu-title {
    font-size: 10px;
    text-transform: uppercase;
    opacity: .5;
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
}

.nav-link:hover,
.nav-link.active {
    background: rgba(255,255,255,.14);
}

.nav-icon {
    width: 25px;
    text-align: center;
}

.logout {
    position: absolute;
    bottom: 25px;
    left: 18px;
    right: 18px;
}

.logout a {
    background: rgba(220,38,38,.18);
}


/* MAIN */

.main {
    margin-left: 250px;
    min-height: 100vh;
}

.topbar {
    height: 75px;
    background: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0 35px;
    border-bottom: 1px solid #e5e7eb;
}

.topbar h1 {
    color: #092c4c;
    font-size: 23px;
}

.topbar p {
    color: #718096;
    font-size: 13px;
    margin-top: 3px;
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 10px;
}

.avatar {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    background: #0f8b8d;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
}


/* CONTENT */

.content {
    padding: 30px 35px;
}


/* ALERTS */

.alert {
    padding: 13px 18px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 13px;
}

.success {
    background: #e8f7ef;
    color: #166534;
    border: 1px solid #bbf7d0;
}

.error {
    background: #fdecec;
    color: #b91c1c;
    border: 1px solid #fecaca;
}


/* STATISTICS */

.stats {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 15px;
    margin-bottom: 22px;
}

.stat {
    background: white;
    border: 1px solid #e8edf3;
    border-radius: 14px;
    padding: 18px;
}

.stat-number {
    font-size: 25px;
    font-weight: bold;
    color: #092c4c;
}

.stat-label {
    font-size: 11px;
    color: #718096;
    margin-top: 5px;
}


/* FILTER */

.toolbar {
    background: white;
    padding: 18px;
    border-radius: 15px;
    border: 1px solid #e8edf3;
    margin-bottom: 20px;
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

input,
select,
textarea {
    border: 1px solid #d7dee7;
    border-radius: 9px;
    padding: 11px 13px;
    font-family: inherit;
    outline: none;
    background: white;
}

input:focus,
select:focus,
textarea:focus {
    border-color: #0f8b8d;
}

.search {
    flex: 1;
    min-width: 250px;
}

button,
.btn {
    border: none;
    border-radius: 9px;
    padding: 11px 16px;
    cursor: pointer;
    text-decoration: none;
    font-family: inherit;
    font-size: 13px;
    display: inline-block;
}

.btn-primary {
    background: #0f8b8d;
    color: white;
}

.btn-primary:hover {
    background: #087577;
}

.btn-dark {
    background: #092c4c;
    color: white;
}

.btn-light {
    background: #edf2f7;
    color: #374151;
}

.btn-warning {
    background: #f4b942;
    color: #092c4c;
}


/* PANEL */

.panel {
    background: white;
    border-radius: 15px;
    border: 1px solid #e8edf3;
    overflow: hidden;
    box-shadow: 0 4px 15px rgba(15,23,42,.04);
}

.panel-header {
    padding: 20px 22px;
    border-bottom: 1px solid #edf0f4;
}

.panel-header h2 {
    color: #092c4c;
    font-size: 17px;
}


/* TABLE */

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th {
    background: #f8fafc;
    padding: 14px 18px;
    text-align: left;
    font-size: 11px;
    text-transform: uppercase;
    color: #718096;
}

td {
    padding: 15px 18px;
    border-top: 1px solid #edf0f4;
    font-size: 13px;
}

.description {
    max-width: 280px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}


/* STATUS */

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: bold;
    white-space: nowrap;
}

.reported {
    background: #fdecec;
    color: #c53030;
}

.investigation {
    background: #fff2df;
    color: #b45309;
}

.resolved {
    background: #e8f7ef;
    color: #16804b;
}

.closed {
    background: #edf0f3;
    color: #374151;
}

.default-status {
    background: #eef2ff;
    color: #4338ca;
}


/* DETAILS */

.details-panel {
    background: white;
    border-radius: 15px;
    padding: 25px;
    margin-bottom: 20px;
    border: 1px solid #e8edf3;
}

.details-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 22px;
}

.details-header h2 {
    color: #092c4c;
}

.details-grid {
    display: grid;
    grid-template-columns: repeat(2,1fr);
    gap: 18px;
}

.detail {
    background: #f8fafc;
    padding: 15px;
    border-radius: 10px;
}

.detail.full {
    grid-column: 1/-1;
}

.detail label {
    display: block;
    color: #718096;
    font-size: 11px;
    margin-bottom: 6px;
    text-transform: uppercase;
}

.detail strong {
    color: #092c4c;
    font-size: 14px;
}

.description-box {
    line-height: 1.6;
    color: #374151;
}


/* UPDATE FORM */

.update-form {
    margin-top: 22px;
    border-top: 1px solid #edf0f4;
    padding-top: 22px;
}

.update-form h3 {
    color: #092c4c;
    margin-bottom: 15px;
    font-size: 16px;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 2fr;
    gap: 15px;
}

textarea {
    width: 100%;
    min-height: 100px;
    resize: vertical;
}


/* FOOTER */

.footer {
    text-align: center;
    color: #9ca3af;
    font-size: 11px;
    padding: 25px;
}


/* RESPONSIVE */

@media(max-width:1100px) {

    .stats {
        grid-template-columns: repeat(2,1fr);
    }
}

@media(max-width:750px) {

    .sidebar {
        width: 70px;
        padding: 15px 8px;
    }

    .logo-area h2,
    .logo-area p,
    .menu-title,
    .nav-link span {
        display: none;
    }

    .nav-link {
        justify-content: center;
    }

    .main {
        margin-left: 70px;
    }

    .content {
        padding: 20px 15px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .details-grid,
    .form-row {
        grid-template-columns: 1fr;
    }

    .topbar {
        padding: 0 18px;
    }
}

</style>

</head>

<body>


<!-- SIDEBAR -->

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
       class="nav-link">

        <div class="nav-icon">🏠</div>

        <span>Dashboard</span>

    </a>


    <a href="manage_users.php"
       class="nav-link">

        <div class="nav-icon">👥</div>

        <span>Manage Users</span>

    </a>


    <a href="view_incidents.php"
       class="nav-link active">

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


    <a href="reports.php" class="nav-link">

        <div class="nav-icon">📊</div>

        <span>Reports</span>

    </a>


    <a href="investigations.php" class="nav-link">

        <div class="nav-icon">🔍</div>

        <span>Investigations</span>

    </a>


    <a href="notifications.php" class="nav-link">

        <div class="nav-icon">🔔</div>

        <span>Notifications</span>

    </a>


    <div class="logout">

        <a href="logout.php" class="nav-link">

            <div class="nav-icon">🚪</div>

            <span>Logout</span>

        </a>

    </div>

</div>


<!-- MAIN -->

<div class="main">


    <div class="topbar">

        <div>

            <h1>Incident Management</h1>

            <p>View, monitor and manage reported incidents</p>

        </div>


        <div class="admin-profile">

            <div class="avatar">

                <?php
                echo strtoupper(
                    substr($_SESSION['FirstName'] ?? 'A', 0, 1)
                );
                ?>

            </div>

            <div>

                <strong>
                    <?php
                    echo htmlspecialchars(
                        $_SESSION['FirstName'] ?? 'Administrator'
                    );
                    ?>
                </strong>

                <small style="display:block;color:#718096;">
                    Administrator
                </small>

            </div>

        </div>

    </div>


    <div class="content">


        <?php if ($message !== ""): ?>

            <div class="alert success">
                ✓ <?php echo htmlspecialchars($message); ?>
            </div>

        <?php endif; ?>


        <?php if ($error !== ""): ?>

            <div class="alert error">
                ⚠ <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>


        <!-- STATISTICS -->

        <div class="stats">

            <div class="stat">

                <div class="stat-number">
                    <?php echo $totalIncidents; ?>
                </div>

                <div class="stat-label">
                    Total Incidents
                </div>

            </div>


            <div class="stat">

                <div class="stat-number">
                    <?php echo $reported; ?>
                </div>

                <div class="stat-label">
                    Reported
                </div>

            </div>


            <div class="stat">

                <div class="stat-number">
                    <?php echo $investigation; ?>
                </div>

                <div class="stat-label">
                    Under Investigation
                </div>

            </div>


            <div class="stat">

                <div class="stat-number">
                    <?php echo $resolved; ?>
                </div>

                <div class="stat-label">
                    Resolved
                </div>

            </div>


            <div class="stat">

                <div class="stat-number">
                    <?php echo $closed; ?>
                </div>

                <div class="stat-label">
                    Closed
                </div>

            </div>

        </div>


        <?php if ($viewIncident): ?>


            <!-- INCIDENT DETAILS -->

            <div class="details-panel">

                <div class="details-header">

                    <div>

                        <h2>
                            Incident #<?php
                            echo $viewIncident['IncidentID'];
                            ?>
                        </h2>

                        <p style="color:#718096;font-size:13px;margin-top:5px;">
                            Complete incident information
                        </p>

                    </div>


                    <a href="view_incidents.php"
                       class="btn btn-light">

                        ← Back to Incidents

                    </a>

                </div>


                <div class="details-grid">


                    <div class="detail">

                        <label>Incident ID</label>

                        <strong>
                            #<?php
                            echo $viewIncident['IncidentID'];
                            ?>
                        </strong>

                    </div>


                    <div class="detail">

                        <label>Status</label>

                        <span class="status
                            <?php
                            echo incidentStatusClass(
                                $viewIncident['Status']
                            );
                            ?>">

                            <?php
                            echo htmlspecialchars(
                                $viewIncident['Status']
                            );
                            ?>

                        </span>

                    </div>


                    <div class="detail">

                        <label>Date & Time</label>

                        <strong>
                            <?php
                            echo htmlspecialchars(
                                $viewIncident['DateTimeOfIncident']
                            );
                            ?>
                        </strong>

                    </div>


                    <div class="detail">

                        <label>Reporter</label>

                        <strong>

                            <?php

                            $reporterID =
                                $viewIncident['ReporterUserID']
                                ?? null;

                            echo htmlspecialchars(
                                $userMap[$reporterID]
                                ?? "User #" . $reporterID
                            );

                            ?>

                        </strong>

                    </div>


                    <div class="detail">

                        <label>Incident Type</label>

                        <strong>

                            <?php

                            $typeID =
                                $viewIncident['IncidentTypeID']
                                ?? null;

                            echo htmlspecialchars(
                                $typeMap[$typeID]
                                ?? "Type #" . $typeID
                            );

                            ?>

                        </strong>

                    </div>


                    <div class="detail">

                        <label>Location</label>

                        <strong>

                            Location #

                            <?php
                            echo htmlspecialchars(
                                $viewIncident['LocationID']
                                ?? 'Not specified'
                            );
                            ?>

                        </strong>

                    </div>


                    <div class="detail full">

                        <label>Incident Description</label>

                        <div class="description-box">

                            <?php
                            echo nl2br(
                                htmlspecialchars(
                                    $viewIncident['IncidentDescription']
                                    ?? 'No description provided.'
                                )
                            );
                            ?>

                        </div>

                    </div>


                    <div class="detail full">

                        <label>Resolution Details</label>

                        <div class="description-box">

                            <?php

                            echo !empty(
                                $viewIncident['ResolutionDetails']
                            )
                                ? nl2br(
                                    htmlspecialchars(
                                        $viewIncident['ResolutionDetails']
                                    )
                                )
                                : "No resolution details have been recorded yet.";

                            ?>

                        </div>

                    </div>

                </div>


                <!-- UPDATE -->

                <div class="update-form">

                    <h3>
                        Update Incident
                    </h3>


                    <form method="POST">

                        <input type="hidden"
                               name="action"
                               value="update_incident">

                        <input type="hidden"
                               name="IncidentID"
                               value="<?php
                               echo $viewIncident['IncidentID'];
                               ?>">


                        <div class="form-row">

                            <div>

                                <label style="
                                    display:block;
                                    font-size:12px;
                                    font-weight:600;
                                    margin-bottom:7px;
                                ">

                                    Incident Status

                                </label>


                                <select name="Status"
                                        style="width:100%;">

                                    <option value="Reported"
                                        <?php
                                        echo $viewIncident['Status']
                                            === 'Reported'
                                            ? 'selected'
                                            : '';
                                        ?>>
                                        Reported
                                    </option>

                                    <option value="Under Investigation"
                                        <?php
                                        echo $viewIncident['Status']
                                            === 'Under Investigation'
                                            ? 'selected'
                                            : '';
                                        ?>>
                                        Under Investigation
                                    </option>

                                    <option value="Resolved"
                                        <?php
                                        echo $viewIncident['Status']
                                            === 'Resolved'
                                            ? 'selected'
                                            : '';
                                        ?>>
                                        Resolved
                                    </option>

                                    <option value="Closed"
                                        <?php
                                        echo $viewIncident['Status']
                                            === 'Closed'
                                            ? 'selected'
                                            : '';
                                        ?>>
                                        Closed
                                    </option>

                                </select>

                            </div>


                            <div>

                                <label style="
                                    display:block;
                                    font-size:12px;
                                    font-weight:600;
                                    margin-bottom:7px;
                                ">

                                    Resolution Details

                                </label>


                                <textarea
                                    name="ResolutionDetails"
                                    placeholder="Enter actions taken, findings or resolution details..."
                                ><?php
                                echo htmlspecialchars(
                                    $viewIncident['ResolutionDetails']
                                    ?? ''
                                );
                                ?></textarea>

                            </div>

                        </div>


                        <div style="margin-top:15px;">

                            <button type="submit"
                                    class="btn btn-primary">

                                ✓ Save Changes

                            </button>

                        </div>

                    </form>

                </div>

            </div>

        <?php endif; ?>


        <!-- SEARCH -->

        <div class="toolbar">

            <form method="GET"
                  style="
                      display:flex;
                      gap:10px;
                      width:100%;
                      flex-wrap:wrap;
                  ">


                <input type="text"
                       name="search"
                       class="search"
                       placeholder="Search by incident ID, description or location..."
                       value="<?php
                       echo htmlspecialchars($search);
                       ?>">


                <select name="status">

                    <option value="">
                        All Statuses
                    </option>

                    <option value="Reported"
                        <?php
                        echo $statusFilter === 'Reported'
                            ? 'selected'
                            : '';
                        ?>>
                        Reported
                    </option>

                    <option value="Under Investigation"
                        <?php
                        echo $statusFilter === 'Under Investigation'
                            ? 'selected'
                            : '';
                        ?>>
                        Under Investigation
                    </option>

                    <option value="Resolved"
                        <?php
                        echo $statusFilter === 'Resolved'
                            ? 'selected'
                            : '';
                        ?>>
                        Resolved
                    </option>

                    <option value="Closed"
                        <?php
                        echo $statusFilter === 'Closed'
                            ? 'selected'
                            : '';
                        ?>>
                        Closed
                    </option>

                </select>


                <button type="submit"
                        class="btn btn-dark">

                    Search

                </button>


                <a href="view_incidents.php"
                   class="btn btn-light">

                    Reset

                </a>

            </form>

        </div>


        <!-- INCIDENT TABLE -->

        <div class="panel">

            <div class="panel-header">

                <h2>
                    Recorded Incidents
                </h2>

            </div>


            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>

                            <th>ID</th>

                            <th>Date & Time</th>

                            <th>Type</th>

                            <th>Description</th>

                            <th>Reporter</th>

                            <th>Status</th>

                            <th>Action</th>

                        </tr>

                    </thead>


                    <tbody>

                    <?php if (
                        $incidentsResult->num_rows > 0
                    ): ?>


                        <?php while (
                            $incident =
                            $incidentsResult->fetch_assoc()
                        ): ?>


                            <tr>


                                <td>

                                    <strong>

                                        #<?php
                                        echo $incident['IncidentID'];
                                        ?>

                                    </strong>

                                </td>


                                <td>

                                    <?php
                                    echo htmlspecialchars(
                                        $incident['DateTimeOfIncident']
                                    );
                                    ?>

                                </td>


                                <td>

                                    <?php

                                    $typeID =
                                        $incident['IncidentTypeID']
                                        ?? null;

                                    echo htmlspecialchars(
                                        $typeMap[$typeID]
                                        ?? "Type #" . $typeID
                                    );

                                    ?>

                                </td>


                                <td>

                                    <div class="description">

                                        <?php
                                        echo htmlspecialchars(
                                            $incident['IncidentDescription']
                                        );
                                        ?>

                                    </div>

                                </td>


                                <td>

                                    <?php

                                    $reporterID =
                                        $incident['ReporterUserID']
                                        ?? null;

                                    echo htmlspecialchars(
                                        $userMap[$reporterID]
                                        ?? "User #" . $reporterID
                                    );

                                    ?>

                                </td>


                                <td>

                                    <span class="status
                                        <?php
                                        echo incidentStatusClass(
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


                                <td>

                                    <a href="view_incidents.php?view=<?php
                                        echo $incident['IncidentID'];
                                        ?>"
                                       class="btn btn-primary"
                                       style="padding:7px 11px;font-size:11px;">

                                        View

                                    </a>

                                </td>


                            </tr>


                        <?php endwhile; ?>


                    <?php else: ?>


                        <tr>

                            <td colspan="7"
                                style="
                                    text-align:center;
                                    padding:40px;
                                    color:#718096;
                                ">

                                No incidents found.

                            </td>

                        </tr>


                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>


    </div>


    <div class="footer">

        Incident Reporting & Safety Management System
        © <?php echo date('Y'); ?>

    </div>

</div>

</body>

</html>