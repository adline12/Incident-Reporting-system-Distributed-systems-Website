
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'database.php';

if (!isset($_SESSION['UserID'])) {
    header("Location: login.php");
    exit();
}

$firstName = $_SESSION['FirstName'] ?? 'Administrator';
$lastName = $_SESSION['LastName'] ?? '';
$fullName = trim($firstName . ' ' . $lastName);
$currentUserID = (int) $_SESSION['UserID'];

function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$incidentStatuses = [
    'Reported',
    'Under Investigation',
    'Resolved',
    'Closed'
];

$investigationStatuses = [
    'Ongoing',
    'Completed',
    'Suspended'
];

$message = '';
$messageType = 'success';

if (isset($_GET['saved'])) {
    $message = 'Investigation details saved successfully.';
}

/* SAVE OR UPDATE AN INVESTIGATION */
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['save_investigation'])) {

    $incidentID = filter_var(
        $_POST['incident_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $investigationID = (int) ($_POST['investigation_id'] ?? 0);

    $investigatorID = filter_var(
        $_POST['investigator_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $startDate = trim($_POST['start_date'] ?? '');
    $endDate = trim($_POST['end_date'] ?? '');
    $findings = trim($_POST['findings'] ?? '');
    $recommendations = trim($_POST['recommendations'] ?? '');
    $investigationStatus = $_POST['investigation_status'] ?? '';
    $incidentStatus = $_POST['incident_status'] ?? '';
    $resolutionDetails = trim($_POST['resolution_details'] ?? '');

    $validStartDate = DateTime::createFromFormat('!Y-m-d', $startDate);
    $validEndDate = $endDate === ''
        ? null
        : DateTime::createFromFormat('!Y-m-d', $endDate);

    if (
        !$incidentID ||
        !$investigatorID ||
        !$validStartDate ||
        $validStartDate->format('Y-m-d') !== $startDate ||
        ($endDate !== '' && (
            !$validEndDate ||
            $validEndDate->format('Y-m-d') !== $endDate
        )) ||
        !in_array($investigationStatus, $investigationStatuses, true) ||
        !in_array($incidentStatus, $incidentStatuses, true)
    ) {
        $message = 'Please check the incident, investigator, dates and status fields.';
        $messageType = 'error';
    } elseif (
        $endDate !== '' &&
        $endDate < $startDate
    ) {
        $message = 'The investigation end date cannot be before its start date.';
        $messageType = 'error';
    } else {
        try {
            /* Confirm that the incident exists and read its current status */
            $checkIncident = $conn->prepare(
                "SELECT Status FROM Incidents WHERE IncidentID = ?"
            );

            $checkIncident->bind_param("i", $incidentID);
            $checkIncident->execute();
            $checkIncident->bind_result($oldIncidentStatus);
            $incidentExists = $checkIncident->fetch();
            $checkIncident->close();

            if (!$incidentExists) {
                throw new Exception('The selected incident does not exist.');
            }

            /* Only administrators, instructors and staff may investigate */
            $checkUser = $conn->prepare(
                "SELECT UserID FROM Users
                 WHERE UserID = ?
                 AND Role IN ('Administrator', 'Instructor', 'Staff')"
            );

            $checkUser->bind_param("i", $investigatorID);
            $checkUser->execute();
            $checkUser->store_result();
            $validInvestigator = $checkUser->num_rows > 0;
            $checkUser->close();

            if (!$validInvestigator) {
                throw new Exception(
                    'Please choose a valid administrator, instructor or staff investigator.'
                );
            }

            if (
                $investigationStatus === 'Completed' &&
                $endDate === ''
            ) {
                $endDate = date('Y-m-d');
            }

            $endDateValue = $endDate === '' ? null : $endDate;

            $conn->begin_transaction();

            if ($investigationID > 0) {
                /* Update an existing investigation for this incident */
                $stmt = $conn->prepare(
                    "UPDATE Investigations
                     SET InvestigatorUserID = ?,
                         InvestigationStartDate = ?,
                         InvestigationEndDate = ?,
                         Findings = ?,
                         Recommendations = ?,
                         InvestigationStatus = ?
                     WHERE InvestigationID = ? AND IncidentID = ?"
                );

                $stmt->bind_param(
                    "isssssii",
                    $investigatorID,
                    $startDate,
                    $endDateValue,
                    $findings,
                    $recommendations,
                    $investigationStatus,
                    $investigationID,
                    $incidentID
                );
            } else {
                /* Create the first investigation record */
                $stmt = $conn->prepare(
                    "INSERT INTO Investigations
                     (
                         IncidentID,
                         InvestigatorUserID,
                         InvestigationStartDate,
                         InvestigationEndDate,
                         Findings,
                         Recommendations,
                         InvestigationStatus
                     )
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "iisssss",
                    $incidentID,
                    $investigatorID,
                    $startDate,
                    $endDateValue,
                    $findings,
                    $recommendations,
                    $investigationStatus
                );
            }

            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }

            $stmt->close();

            /* Update the overall incident status and resolution notes */
            $updateIncident = $conn->prepare(
                "UPDATE Incidents
                 SET Status = ?, ResolutionDetails = ?
                 WHERE IncidentID = ?"
            );

            $updateIncident->bind_param(
                "ssi",
                $incidentStatus,
                $resolutionDetails,
                $incidentID
            );

            if (!$updateIncident->execute()) {
                throw new Exception($updateIncident->error);
            }

            $updateIncident->close();

            /* Record changes to incident status in the history table */
            if ($oldIncidentStatus !== $incidentStatus) {
                $reason = $resolutionDetails;

                if ($reason === '') {
                    $reason = 'Incident status updated from the investigations page.';
                }

                $history = $conn->prepare(
                    "INSERT INTO IncidentStatusHistory
                     (IncidentID, OldStatus, NewStatus, ChangedBy, Reason)
                     VALUES (?, ?, ?, ?, ?)"
                );

                $history->bind_param(
                    "issis",
                    $incidentID,
                    $oldIncidentStatus,
                    $incidentStatus,
                    $currentUserID,
                    $reason
                );

                if (!$history->execute()) {
                    throw new Exception($history->error);
                }

                $history->close();
            }

            $conn->commit();

            header("Location: investigations.php?saved=1");
            exit();

        } catch (Throwable $error) {
            try {
                $conn->rollback();
            } catch (Throwable $ignored) {
                // Nothing else to roll back.
            }

            $message = 'Could not save the investigation: '
                . $error->getMessage();
            $messageType = 'error';
        }
    }
}

/* Load staff who can be assigned to investigations */
$investigatorsResult = $conn->query(
    "SELECT UserID, FirstName, LastName, Role
     FROM Users
     WHERE Role IN ('Administrator', 'Instructor', 'Staff')
     ORDER BY FirstName, LastName"
);

if (!$investigatorsResult) {
    die('Could not load investigators: ' . h($conn->error));
}

$investigators = [];

while ($user = $investigatorsResult->fetch_assoc()) {
    $investigators[] = $user;
}

/* Get every incident and its latest investigation record */
$sql = "SELECT
            i.IncidentID,
            i.DateTimeOfIncident,
            i.IncidentDescription,
            i.Status AS IncidentStatus,
            i.ResolutionDetails,
            l.LocationName,
            t.IncidentTypeName,
            reporter.FirstName AS ReporterFirstName,
            reporter.LastName AS ReporterLastName,
            inv.InvestigationID,
            inv.InvestigatorUserID,
            inv.InvestigationStartDate,
            inv.InvestigationEndDate,
            inv.Findings,
            inv.Recommendations,
            inv.InvestigationStatus,
            investigator.FirstName AS InvestigatorFirstName,
            investigator.LastName AS InvestigatorLastName
        FROM Incidents i
        LEFT JOIN IncidentLocations l
            ON i.LocationID = l.LocationID
        LEFT JOIN IncidentTypes t
            ON i.IncidentTypeID = t.IncidentTypeID
        LEFT JOIN Users reporter
            ON i.ReporterUserID = reporter.UserID
        LEFT JOIN Investigations inv
            ON inv.InvestigationID = (
                SELECT MAX(inv2.InvestigationID)
                FROM Investigations inv2
                WHERE inv2.IncidentID = i.IncidentID
            )
        LEFT JOIN Users investigator
            ON inv.InvestigatorUserID = investigator.UserID
        ORDER BY i.IncidentID DESC";

$result = $conn->query($sql);

if (!$result) {
    die('Could not load investigation records: ' . h($conn->error));
}

$allIncidents = [];

while ($row = $result->fetch_assoc()) {
    $allIncidents[] = $row;
}

/* Summary cards */
$total = count($allIncidents);
$reported = 0;
$active = 0;
$resolvedOrClosed = 0;

foreach ($allIncidents as $incident) {
    if ($incident['IncidentStatus'] === 'Reported') {
        $reported++;
    }

    if (
        ($incident['InvestigationStatus'] ?? '') === 'Ongoing' ||
        $incident['IncidentStatus'] === 'Under Investigation'
    ) {
        $active++;
    }

    if (in_array(
        $incident['IncidentStatus'],
        ['Resolved', 'Closed'],
        true
    )) {
        $resolvedOrClosed++;
    }
}

/* Search and status filter */
$search = trim($_GET['search'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');

$filtered = [];

foreach ($allIncidents as $incident) {
    if (
        $filterStatus !== '' &&
        !in_array($filterStatus, $incidentStatuses, true)
    ) {
        continue;
    }

    if (
        $filterStatus !== '' &&
        $incident['IncidentStatus'] !== $filterStatus
    ) {
        continue;
    }

    $searchableText = implode(' ', [
        $incident['IncidentID'],
        $incident['LocationName'] ?? '',
        $incident['IncidentTypeName'] ?? '',
        $incident['IncidentDescription'] ?? '',
        $incident['IncidentStatus'] ?? '',
        $incident['ReporterFirstName'] ?? '',
        $incident['ReporterLastName'] ?? '',
        $incident['InvestigatorFirstName'] ?? '',
        $incident['InvestigatorLastName'] ?? ''
    ]);

    if (
        $search !== '' &&
        stripos($searchableText, $search) === false
    ) {
        continue;
    }

    $filtered[] = $incident;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Investigations | Incident Reporting System</title>

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    font-family: "Segoe UI", Arial, sans-serif;
    background: #f2f4fa;
    color: #263247;
}

.sidebar {
    position: fixed;
    inset: 0 auto 0 0;
    width: 235px;
    padding: 25px 16px;
    overflow-y: auto;
    color: white;
    background: linear-gradient(160deg, #172554, #4058a0);
}

.brand {
    font-size: 20px;
    font-weight: bold;
    line-height: 1.5;
    margin: 0 8px 28px;
}

.brand small {
    display: block;
    font-size: 11px;
    font-weight: normal;
    color: #dbeafe;
}

.sidebar a {
    display: block;
    color: #edf2ff;
    text-decoration: none;
    padding: 13px 12px;
    margin: 5px 0;
    border-radius: 9px;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    background: rgba(255,255,255,.18);
}

.main { margin-left: 235px; }

.topbar {
    background: white;
    padding: 20px 28px;
    border-bottom: 1px solid #e5e9f2;
    font-size: 13px;
    color: #64708a;
}

.content {
    max-width: 1550px;
    margin: auto;
    padding: 27px;
}

.hero {
    padding: 27px;
    margin-bottom: 23px;
    border-radius: 16px;
    color: white;
    background: linear-gradient(120deg, #172554, #4058a0);
}

.hero h1 { margin: 0 0 9px; }
.hero p { color: #e1e8ff; margin-bottom: 0; }

.cards {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 24px;
}

.card, .panel {
    background: white;
    border: 1px solid #e7ebf3;
    border-radius: 14px;
    box-shadow: 0 4px 13px rgba(30,50,90,.04);
}

.card { padding: 19px; }
.card-title { color: #778198; font-size: 13px; }

.number {
    font-size: 30px;
    font-weight: bold;
    color: #172554;
    margin: 13px 0 5px;
}

.note { font-size: 12px; color: #778198; }

.panel {
    overflow: hidden;
    margin-bottom: 23px;
}

.panel-heading { padding: 22px 22px 10px; }
.panel-heading h2 { margin: 0 0 7px; }
.panel-heading p { color: #778198; font-size: 13px; }

.filters {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    padding: 14px 22px 22px;
}

input, select, textarea, button {
    font: inherit;
    padding: 12px;
    border-radius: 8px;
}

input, select, textarea {
    border: 1px solid #dce2ee;
    background: white;
    color: #263247;
}

.filters input { flex: 1; min-width: 190px; }

button, .button {
    display: inline-block;
    background: #172554;
    color: white;
    border: 0;
    text-decoration: none;
    cursor: pointer;
    font-size: 13px;
    font-weight: 700;
    padding: 12px 15px;
    border-radius: 8px;
}

.button-gold { background: #edc783; color: #43351d; }
.button-light { background: #edf0fa; color: #172554; }

.notice {
    padding: 14px 17px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 14px;
}

.notice.success { color: #166534; background: #dcfce7; }
.notice.error { color: #991b1b; background: #fee2e2; }

.table-wrap { overflow-x: auto; }

table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
}

th, td {
    padding: 14px 16px;
    text-align: left;
    border-top: 1px solid #edf0f5;
    vertical-align: top;
    font-size: 13px;
}

th {
    background: #f7f8fc;
    color: #68738b;
    text-transform: uppercase;
    font-size: 11px;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    white-space: nowrap;
    background: #e5e7eb;
    color: #374151;
}

.status-Reported { background: #fff0ce; color: #8b5a00; }
.status-Under-Investigation { background: #dbeafe; color: #1d4ed8; }
.status-Resolved { background: #dcfce7; color: #166534; }
.status-Closed { background: #e5e7eb; color: #374151; }

.investigation-ongoing { background: #dbeafe; color: #1d4ed8; }
.investigation-completed { background: #dcfce7; color: #166534; }
.investigation-suspended { background: #fee2e2; color: #991b1b; }

.details-row { display: none; }
.details-row.open { display: table-row; }

.details-box {
    padding: 24px;
    background: #f8faff;
}

.details-box h3 {
    margin-top: 0;
    color: #172554;
}

.details-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.field label {
    display: block;
    margin-bottom: 7px;
    font-size: 13px;
    font-weight: 700;
    color: #58647c;
}

.field input, .field select, .field textarea {
    width: 100%;
}

.field textarea {
    min-height: 90px;
    resize: vertical;
}

.field-full { grid-column: 1 / -1; }

.empty {
    padding: 40px 20px;
    text-align: center;
    color: #778198;
}

footer {
    color: #778198;
    text-align: center;
    font-size: 12px;
    padding: 20px;
}

@media(max-width: 1100px) {
    .cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media(max-width: 650px) {
    .sidebar { position: static; width: 100%; }
    .main { margin-left: 0; }
    .content { padding: 14px; }
    .cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .details-grid { grid-template-columns: 1fr; }
    .field-full { grid-column: auto; }
}
</style>
</head>

<body>
<aside class="sidebar">
    <div class="brand">
        INCIDENT REPORTING
        <small>Safety Management System</small>
    </div>

    <a href="administrator.php">▦ &nbsp; Dashboard</a>
    <a href="manage_users.php">♙ &nbsp; Manage Users</a>
    <a href="incidents.php">▤ &nbsp; Incidents</a>
    <a href="incident_types.php">◇ &nbsp; Incident Types</a>
    <a href="reports.php">▥ &nbsp; Reports</a>
    <a href="investigations.php" class="active">⌕ &nbsp; Investigations</a>
    <a href="logout.php">⇥ &nbsp; Logout</a>
</aside>

<div class="main">
    <div class="topbar">
        Incident Reporting &amp; Safety Management System
    </div>

    <main class="content">
        <section class="hero">
            <h1>Investigation Centre 🔎</h1>
            <p>
                Welcome, <?= h($fullName) ?>!
                Review incidents, assign investigators, record findings,
                and manage investigation progress.
            </p>
        </section>

        <?php if ($message !== ''): ?>
            <div class="notice <?= h($messageType) ?>">
                <?= h($message) ?>
            </div>
        <?php endif; ?>

        <section class="cards">
            <div class="card">
                <div class="card-title">Total Incidents</div>
                <div class="number"><?= $total ?></div>
                <div class="note">All saved incident reports</div>
            </div>

            <div class="card">
                <div class="card-title">Reported</div>
                <div class="number"><?= $reported ?></div>
                <div class="note">Awaiting further action</div>
            </div>

            <div class="card">
                <div class="card-title">Active Investigations</div>
                <div class="number"><?= $active ?></div>
                <div class="note">Ongoing or being investigated</div>
            </div>

            <div class="card">
                <div class="card-title">Resolved / Closed</div>
                <div class="number"><?= $resolvedOrClosed ?></div>
                <div class="note">Completed incident cases</div>
            </div>
        </section>

        <section class="panel">
            <div class="panel-heading">
                <h2>Investigation Records</h2>
                <p>
                    Choose an incident to assign an investigator,
                    record findings, and update its progress.
                </p>
            </div>

            <form class="filters" method="GET" action="investigations.php">
                <input
                    type="search"
                    name="search"
                    placeholder="Search ID, description, location, or person..."
                    value="<?= h($search) ?>"
                >

                <select name="status">
                    <option value="">All incident statuses</option>
                    <?php foreach ($incidentStatuses as $option): ?>
                        <option value="<?= h($option) ?>"
                            <?= $filterStatus === $option ? 'selected' : '' ?>>
                            <?= h($option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit">Search</button>
                <a class="button button-light" href="investigations.php">Reset</a>
                <a class="button button-light" href="incidents.php">+ Report Incident</a>
            </form>

            <?php if (count($filtered) === 0): ?>
                <div class="empty">
                    <h3>No matching incidents found</h3>
                    <p>Report an incident first, or try a different search.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Incident</th>
                                <th>Date</th>
                                <th>Location</th>
                                <th>Incident Type</th>
                                <th>Reported By</th>
                                <th>Incident Status</th>
                                <th>Investigation</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($filtered as $incident): ?>
                            <?php
                            $id = (int)$incident['IncidentID'];
                            $incidentStatus = $incident['IncidentStatus'] ?? 'Reported';
                            $incidentStatusClass = str_replace(' ', '-', $incidentStatus);
                            $investigationStatus = $incident['InvestigationStatus'] ?? '';
                            $investigationClass = strtolower($investigationStatus);
                            ?>
                            <tr>
                                <td><strong>#<?= $id ?></strong></td>
                                <td><?= h($incident['DateTimeOfIncident']) ?></td>
                                <td><?= h($incident['LocationName'] ?? 'Unknown') ?></td>
                                <td><?= h($incident['IncidentTypeName'] ?? 'Unknown') ?></td>
                                <td>
                                    <?= h(
                                        ($incident['ReporterFirstName'] ?? '') . ' ' .
                                        ($incident['ReporterLastName'] ?? '')
                                    ) ?>
                                </td>
                                <td>
                                    <span class="status status-<?= h($incidentStatusClass) ?>">
                                        <?= h($incidentStatus) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($investigationStatus !== ''): ?>
                                        <span class="status investigation-<?= h($investigationClass) ?>">
                                            <?= h($investigationStatus) ?>
                                        </span>
                                        <br>
                                        <small>
                                            <?= h(
                                                trim(
                                                    ($incident['InvestigatorFirstName'] ?? '') . ' ' .
                                                    ($incident['InvestigatorLastName'] ?? '')
                                                )
                                            ) ?>
                                        </small>
                                    <?php else: ?>
                                        <span class="status">Not started</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        onclick="toggleDetails('details-<?= $id ?>')"
                                    >
                                        View / Update
                                    </button>
                                </td>
                            </tr>

                            <tr id="details-<?= $id ?>" class="details-row">
                                <td colspan="8">
                                    <div class="details-box">
                                        <h3>Investigation for Incident #<?= $id ?></h3>

                                        <p>
                                            <strong>Description:</strong>
                                            <?= h($incident['IncidentDescription']) ?>
                                        </p>

                                        <form method="POST" action="investigations.php">
                                            <input type="hidden" name="incident_id" value="<?= $id ?>">
                                            <input
                                                type="hidden"
                                                name="investigation_id"
                                                value="<?= (int)($incident['InvestigationID'] ?? 0) ?>"
                                            >

                                            <div class="details-grid">
                                                <div class="field">
                                                    <label>Assigned investigator</label>
                                                    <select name="investigator_id" required>
                                                        <option value="">Choose investigator</option>
                                                        <?php foreach ($investigators as $person): ?>
                                                            <option
                                                                value="<?= (int)$person['UserID'] ?>"
                                                                <?= (int)($incident['InvestigatorUserID'] ?? 0) === (int)$person['UserID'] ? 'selected' : '' ?>
                                                            >
                                                                <?= h(
                                                                    $person['FirstName'] . ' ' .
                                                                    $person['LastName'] . ' (' .
                                                                    $person['Role'] . ')'
                                                                ) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>

                                                <div class="field">
                                                    <label>Investigation status</label>
                                                    <select name="investigation_status" required>
                                                        <?php foreach ($investigationStatuses as $option): ?>
                                                            <option
                                                                value="<?= h($option) ?>"
                                                                <?= ($incident['InvestigationStatus'] ?? 'Ongoing') === $option ? 'selected' : '' ?>
                                                            >
                                                                <?= h($option) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>

                                                <div class="field">
                                                    <label>Investigation start date</label>
                                                    <input
                                                        type="date"
                                                        name="start_date"
                                                        value="<?= h($incident['InvestigationStartDate'] ?? date('Y-m-d')) ?>"
                                                        required
                                                    >
                                                </div>

                                                <div class="field">
                                                    <label>Investigation end date</label>
                                                    <input
                                                        type="date"
                                                        name="end_date"
                                                        value="<?= h($incident['InvestigationEndDate'] ?? '') ?>"
                                                    >
                                                </div>

                                                <div class="field">
                                                    <label>Findings</label>
                                                    <textarea
                                                        name="findings"
                                                        placeholder="What did the investigation discover?"
                                                    ><?= h($incident['Findings'] ?? '') ?></textarea>
                                                </div>

                                                <div class="field">
                                                    <label>Recommendations</label>
                                                    <textarea
                                                        name="recommendations"
                                                        placeholder="What actions are recommended to prevent recurrence?"
                                                    ><?= h($incident['Recommendations'] ?? '') ?></textarea>
                                                </div>

                                                <div class="field">
                                                    <label>Overall incident status</label>
                                                    <select name="incident_status" required>
                                                        <?php foreach ($incidentStatuses as $option): ?>
                                                            <option
                                                                value="<?= h($option) ?>"
                                                                <?= $incidentStatus === $option ? 'selected' : '' ?>
                                                            >
                                                                <?= h($option) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>

                                                <div class="field">
                                                    <label>Resolution details</label>
                                                    <textarea
                                                        name="resolution_details"
                                                        placeholder="Record actions taken to resolve the incident..."
                                                    ><?= h($incident['ResolutionDetails'] ?? '') ?></textarea>
                                                </div>

                                                <div class="field field-full">
                                                    <button
                                                        type="submit"
                                                        class="button-gold"
                                                        name="save_investigation"
                                                        value="1"
                                                    >
                                                        Save Investigation
                                                    </button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <footer>
            Incident Reporting &amp; Safety Management System
            &copy; <?= date('Y') ?>
        </footer>
    </main>
</div>

<script>
function toggleDetails(id) {
    const row = document.getElementById(id);

    if (row) {
        row.classList.toggle('open');
    }
}
</script>
</body>
</html>
