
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

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

$message = '';
$messageType = 'success';

if (isset($_GET['created']) && $_GET['created'] === '1') {
    $message = 'Incident reported and saved successfully!';
}

$statuses = [
    'Reported',
    'Under Investigation',
    'Resolved',
    'Closed'
];

/* Save a new incident */
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['create_incident'])) {

    $dateInput = trim($_POST['DateTimeOfIncident'] ?? '');
    $locationID = filter_var(
        $_POST['LocationID'] ?? '',
        FILTER_VALIDATE_INT
    );
    $typeID = filter_var(
        $_POST['IncidentTypeID'] ?? '',
        FILTER_VALIDATE_INT
    );
    $description = trim(
        $_POST['IncidentDescription'] ?? ''
    );

    $incidentDate = DateTime::createFromFormat(
        'Y-m-d\TH:i',
        $dateInput
    );

    if (
        !$incidentDate ||
        !$locationID ||
        !$typeID ||
        $description === ''
    ) {
        $message = 'Please complete all required fields correctly.';
        $messageType = 'error';
    } else {
        $dateForDatabase = $incidentDate->format('Y-m-d H:i:s');

        $stmt = $conn->prepare(
            "INSERT INTO incidents
            (
                ReporterUserID,
                DateTimeOfIncident,
                LocationID,
                IncidentDescription,
                IncidentTypeID,
                Status
            )
            VALUES (?, ?, ?, ?, ?, 'Reported')"
        );

        if (!$stmt) {
            $message = 'Could not prepare the report: ' . $conn->error;
            $messageType = 'error';
        } else {
            $stmt->bind_param(
                "isisi",
                $currentUserID,
                $dateForDatabase,
                $locationID,
                $description,
                $typeID
            );

            if ($stmt->execute()) {
                $stmt->close();
                header("Location: incidents.php?created=1");
                exit();
            } else {
                $message = 'Could not save the incident: '
                    . $stmt->error;
                $messageType = 'error';
            }

            $stmt->close();
        }
    }
}

/* Load active locations for the report form */
$locationsResult = $conn->query(
    "SELECT LocationID, LocationName, Building, RoomNumber
     FROM incidentlocations
     WHERE LocationStatus = 'Active'
     ORDER BY LocationName"
);

if (!$locationsResult) {
    die('Could not load locations: ' . e($conn->error));
}

$locations = [];
while ($location = $locationsResult->fetch_assoc()) {
    $locations[] = $location;
}

/* Load incident types */
$typesResult = $conn->query(
    "SELECT IncidentTypeID, IncidentTypeName
     FROM incidenttypes
     ORDER BY IncidentTypeName"
);

if (!$typesResult) {
    die('Could not load incident types: ' . e($conn->error));
}

$types = [];
while ($type = $typesResult->fetch_assoc()) {
    $types[] = $type;
}

/* Load saved incidents and their related information */
$sql = "SELECT
            i.IncidentID,
            i.DateTimeOfIncident,
            i.IncidentDescription,
            i.Status,
            i.ResolutionDetails,
            l.LocationName,
            l.Building,
            l.RoomNumber,
            t.IncidentTypeName,
            u.FirstName,
            u.LastName
        FROM incidents i
        LEFT JOIN incidentlocations l
            ON i.LocationID = l.LocationID
        LEFT JOIN incidenttypes t
            ON i.IncidentTypeID = t.IncidentTypeID
        LEFT JOIN users u
            ON i.ReporterUserID = u.UserID
        ORDER BY i.IncidentID DESC";

$result = $conn->query($sql);

if (!$result) {
    die('Could not load incidents: ' . e($conn->error));
}

$allIncidents = [];
while ($row = $result->fetch_assoc()) {
    $allIncidents[] = $row;
}

/* Calculate totals from all saved incidents */
$total = count($allIncidents);
$reported = 0;
$investigating = 0;
$resolved = 0;
$closed = 0;

foreach ($allIncidents as $incident) {
    switch ($incident['Status']) {
        case 'Reported':
            $reported++;
            break;
        case 'Under Investigation':
            $investigating++;
            break;
        case 'Resolved':
            $resolved++;
            break;
        case 'Closed':
            $closed++;
            break;
    }
}

/* Search and filter */
$search = trim($_GET['search'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');

if (!in_array($filterStatus, $statuses, true)) {
    $filterStatus = '';
}

$filtered = [];

foreach ($allIncidents as $incident) {
    if (
        $filterStatus !== '' &&
        $incident['Status'] !== $filterStatus
    ) {
        continue;
    }

    $searchable = implode(' ', [
        $incident['IncidentID'],
        $incident['LocationName'] ?? '',
        $incident['Building'] ?? '',
        $incident['IncidentDescription'] ?? '',
        $incident['IncidentTypeName'] ?? '',
        $incident['Status'] ?? '',
        $incident['FirstName'] ?? '',
        $incident['LastName'] ?? ''
    ]);

    if (
        $search !== '' &&
        stripos($searchable, $search) === false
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
<title>Incident Management</title>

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
    max-width: 1500px;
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

.filters, .form-body {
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
.filters select { min-width: 170px; }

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

.form-body .field {
    flex: 1 1 250px;
}

.field label {
    display: block;
    margin-bottom: 7px;
    font-weight: 600;
    font-size: 13px;
}

.field input, .field select, .field textarea {
    width: 100%;
}

.field textarea {
    min-height: 110px;
    resize: vertical;
}

.full-width { flex-basis: 100% !important; }

.table-wrap { overflow-x: auto; }

table {
    width: 100%;
    min-width: 850px;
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

.notice {
    padding: 14px 17px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 14px;
}

.notice.success { color: #166534; background: #dcfce7; }
.notice.error { color: #991b1b; background: #fee2e2; }

.empty {
    padding: 38px 20px;
    text-align: center;
    color: #778198;
}

#reportForm[hidden] { display: none; }

footer {
    color: #778198;
    text-align: center;
    font-size: 12px;
    padding: 20px;
}

@media(max-width: 1050px) {
    .cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media(max-width: 650px) {
    .sidebar { position: static; width: 100%; }
    .main { margin-left: 0; }
    .content { padding: 14px; }
    .cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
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
    <a href="incidents.php" class="active">▤ &nbsp; Incidents</a>
    <a href="incident_types.php">◇ &nbsp; Incident Types</a>
    <a href="reports.php">▥ &nbsp; Reports</a>
    <a href="investigations.php">⌕ &nbsp; Investigations</a>
    <a href="logout.php">⇥ &nbsp; Logout</a>
</aside>

<div class="main">
    <div class="topbar">
        Incident Reporting &amp; Safety Management System
    </div>

    <main class="content">
        <section class="hero">
            <h1>Incident Management 📋</h1>
            <p>
                Welcome, <?= e($fullName) ?>!
                Record, find and monitor incidents in the institution.
            </p>
        </section>

        <?php if ($message !== ''): ?>
            <div class="notice <?= e($messageType) ?>">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <section class="cards">
            <div class="card">
                <div class="card-title">Total Incidents</div>
                <div class="number"><?= $total ?></div>
                <div class="note">All recorded incidents</div>
            </div>

            <div class="card">
                <div class="card-title">Reported</div>
                <div class="number"><?= $reported ?></div>
                <div class="note">Awaiting investigation</div>
            </div>

            <div class="card">
                <div class="card-title">Under Investigation</div>
                <div class="number"><?= $investigating ?></div>
                <div class="note">Currently being investigated</div>
            </div>

            <div class="card">
                <div class="card-title">Resolved / Closed</div>
                <div class="number"><?= $resolved + $closed ?></div>
                <div class="note">Completed incident cases</div>
            </div>
        </section>

        <section class="panel">
            <div class="panel-heading">
                <h2>Report a New Incident</h2>
                <p>Enter the incident information and save it to the database.</p>
            </div>

            <div style="padding: 0 22px 20px;">
                <button type="button" class="button-gold"
                    onclick="toggleReportForm()">
                    + Report New Incident
                </button>
            </div>

            <form method="POST" action="incidents.php" id="reportForm" hidden>
                <div class="form-body">
                    <div class="field">
                        <label for="incidentDate">Date and time of incident</label>
                        <input
                            type="datetime-local"
                            id="incidentDate"
                            name="DateTimeOfIncident"
                            value="<?= date('Y-m-d\TH:i') ?>"
                            required
                        >
                    </div>

                    <div class="field">
                        <label for="locationID">Incident location</label>
                        <select id="locationID" name="LocationID" required>
                            <option value="">Select a location</option>
                            <?php foreach ($locations as $location): ?>
                                <option value="<?= (int)$location['LocationID'] ?>">
                                    <?= e($location['LocationName']) ?>
                                    <?php if (!empty($location['Building'])): ?>
                                        — <?= e($location['Building']) ?>
                                    <?php endif; ?>
                                    <?php if (!empty($location['RoomNumber'])): ?>
                                        (<?= e($location['RoomNumber']) ?>)
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label for="typeID">Incident type</label>
                        <select id="typeID" name="IncidentTypeID" required>
                            <option value="">Select an incident type</option>
                            <?php foreach ($types as $type): ?>
                                <option value="<?= (int)$type['IncidentTypeID'] ?>">
                                    <?= e($type['IncidentTypeName']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field full-width">
                        <label for="description">Incident description</label>
                        <textarea
                            id="description"
                            name="IncidentDescription"
                            placeholder="Describe what happened, who or what was affected, and any immediate safety concerns..."
                            required
                        ></textarea>
                    </div>

                    <div class="field full-width">
                        <p style="font-size:12px;color:#778198;">
                            Reporter: <?= e($fullName) ?> (your logged-in account).
                            The initial status will be Reported.
                        </p>

                        <button type="submit" name="create_incident" value="1">
                            Save Incident
                        </button>

                        <button type="button" class="button-light"
                            onclick="toggleReportForm()">
                            Cancel
                        </button>
                    </div>
                </div>
            </form>
        </section>

        <section class="panel">
            <div class="panel-heading">
                <h2>Incident Records</h2>
                <p>Search by incident ID, location, description, type or reporter.</p>
            </div>

            <form class="filters" method="GET" action="incidents.php">
                <input
                    type="search"
                    name="search"
                    placeholder="Search incident records..."
                    value="<?= e($search) ?>"
                >

                <select name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($statuses as $option): ?>
                        <option value="<?= e($option) ?>"
                            <?= $filterStatus === $option ? 'selected' : '' ?>>
                            <?= e($option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit">Search Records</button>
                <a class="button button-light" href="incidents.php">Reset</a>
            </form>

            <?php if (count($filtered) === 0): ?>
                <div class="empty">
                    <h3>No incidents found</h3>
                    <p>Report a new incident above to create the first record.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Date / Time</th>
                                <th>Location</th>
                                <th>Incident Type</th>
                                <th>Description</th>
                                <th>Reported By</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($filtered as $incident): ?>
                            <?php
                            $statusClass = str_replace(
                                ' ',
                                '-',
                                $incident['Status'] ?? ''
                            );
                            ?>
                            <tr>
                                <td><strong>#<?= e($incident['IncidentID']) ?></strong></td>
                                <td><?= e($incident['DateTimeOfIncident']) ?></td>
                                <td>
                                    <?= e($incident['LocationName'] ?? 'Unknown') ?>
                                    <?php if (!empty($incident['Building'])): ?>
                                        <br><small><?= e($incident['Building']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($incident['IncidentTypeName'] ?? 'Unknown') ?></td>
                                <td><?= e($incident['IncidentDescription']) ?></td>
                                <td>
                                    <?= e(($incident['FirstName'] ?? '') . ' ' . ($incident['LastName'] ?? '')) ?>
                                </td>
                                <td>
                                    <span class="status status-<?= e($statusClass) ?>">
                                        <?= e($incident['Status']) ?>
                                    </span>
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
function toggleReportForm() {
    const form = document.getElementById('reportForm');
    form.hidden = !form.hidden;

    if (!form.hidden) {
        form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}
</script>
</body>
</html>
