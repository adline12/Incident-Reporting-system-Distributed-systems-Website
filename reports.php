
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
$lastName  = $_SESSION['LastName'] ?? '';
$fullName  = trim($firstName . ' ' . $lastName);

function h($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function validDate($value) {
    if ($value === '') {
        return true;
    }

    $date = DateTime::createFromFormat('!Y-m-d', $value);

    return $date && $date->format('Y-m-d') === $value;
}

/* Read and validate report filters */
$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');

$statuses = [
    'Reported',
    'Under Investigation',
    'Resolved',
    'Closed'
];

if (!in_array($statusFilter, $statuses, true)) {
    $statusFilter = '';
}

if (!validDate($dateFrom)) {
    $dateFrom = '';
}

if (!validDate($dateTo)) {
    $dateTo = '';
}

if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    $temp = $dateFrom;
    $dateFrom = $dateTo;
    $dateTo = $temp;
}

/* Retrieve actual incident data and related names */
$sql = "SELECT
            i.IncidentID,
            i.DateTimeOfIncident,
            i.IncidentDescription,
            i.Status,
            i.ResolutionDetails,
            l.LocationName,
            t.IncidentTypeName,
            reporter.FirstName AS ReporterFirstName,
            reporter.LastName AS ReporterLastName,
            assignee.FirstName AS AssigneeFirstName,
            assignee.LastName AS AssigneeLastName
        FROM Incidents i
        LEFT JOIN IncidentLocations l
            ON i.LocationID = l.LocationID
        LEFT JOIN IncidentTypes t
            ON i.IncidentTypeID = t.IncidentTypeID
        LEFT JOIN Users reporter
            ON i.ReporterUserID = reporter.UserID
        LEFT JOIN Users assignee
            ON i.AssignedTo = assignee.UserID
        ORDER BY i.DateTimeOfIncident DESC, i.IncidentID DESC";

$result = $conn->query($sql);

if (!$result) {
    die('Unable to load reports: ' . h($conn->error));
}

$allIncidents = [];

while ($row = $result->fetch_assoc()) {
    $allIncidents[] = $row;
}

/* Calculate overall statistics */
$total = count($allIncidents);
$statusCounts = array_fill_keys($statuses, 0);
$typeCounts = [];
$locationCounts = [];

foreach ($allIncidents as $incident) {
    $status = $incident['Status'] ?? 'Reported';

    if (isset($statusCounts[$status])) {
        $statusCounts[$status]++;
    }

    $type = $incident['IncidentTypeName'] ?: 'Unclassified';
    $location = $incident['LocationName'] ?: 'Unknown location';

    $typeCounts[$type] = ($typeCounts[$type] ?? 0) + 1;
    $locationCounts[$location] = ($locationCounts[$location] ?? 0) + 1;
}

$resolvedTotal = $statusCounts['Resolved'] + $statusCounts['Closed'];
$activeTotal = $statusCounts['Reported'] + $statusCounts['Under Investigation'];
$resolutionRate = $total > 0
    ? round(($resolvedTotal / $total) * 100)
    : 0;

/* Prepare the last six months for the trend chart */
$monthlyLabels = [];
$monthlyCounts = [];
$monthKeys = [];

$currentMonth = new DateTime('first day of this month');

for ($i = 5; $i >= 0; $i--) {
    $month = (clone $currentMonth)->modify("-$i months");
    $key = $month->format('Y-m');

    $monthKeys[] = $key;
    $monthlyLabels[] = $month->format('M Y');
    $monthlyCounts[$key] = 0;
}

foreach ($allIncidents as $incident) {
    $dateValue = $incident['DateTimeOfIncident'] ?? '';

    if ($dateValue !== '') {
        $key = substr($dateValue, 0, 7);

        if (array_key_exists($key, $monthlyCounts)) {
            $monthlyCounts[$key]++;
        }
    }
}

$monthlyValues = array_values($monthlyCounts);

/* Rank incident types and locations */
arsort($typeCounts);
arsort($locationCounts);

$topTypes = array_slice($typeCounts, 0, 6, true);
$topLocations = array_slice($locationCounts, 0, 5, true);

/* Filter the detailed report table */
$filteredIncidents = [];

foreach ($allIncidents as $incident) {
    $status = $incident['Status'] ?? '';
    $dateValue = substr(
        (string)($incident['DateTimeOfIncident'] ?? ''),
        0,
        10
    );

    if ($statusFilter !== '' && $status !== $statusFilter) {
        continue;
    }

    if ($dateFrom !== '' && $dateValue < $dateFrom) {
        continue;
    }

    if ($dateTo !== '' && $dateValue > $dateTo) {
        continue;
    }

    $searchText = implode(' ', [
        $incident['IncidentID'] ?? '',
        $incident['DateTimeOfIncident'] ?? '',
        $incident['LocationName'] ?? '',
        $incident['IncidentTypeName'] ?? '',
        $incident['IncidentDescription'] ?? '',
        $incident['Status'] ?? '',
        $incident['ReporterFirstName'] ?? '',
        $incident['ReporterLastName'] ?? '',
        $incident['AssigneeFirstName'] ?? '',
        $incident['AssigneeLastName'] ?? '',
        $incident['ResolutionDetails'] ?? ''
    ]);

    if ($search !== '' && stripos($searchText, $search) === false) {
        continue;
    }

    $filteredIncidents[] = $incident;
}

/* Protect CSV downloads from spreadsheet formula injection */
function safeCsvValue($value) {
    $value = (string)($value ?? '');

    if (preg_match('/^[\s]*[=+\-@\t\r]/', $value)) {
        return "'" . $value;
    }

    return $value;
}

/* Export only the records matching the selected filters */
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header(
        'Content-Disposition: attachment; filename="incident_report_' .
        date('Y-m-d') . '.csv"'
    );

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Incident ID',
        'Date and Time',
        'Location',
        'Incident Type',
        'Description',
        'Reported By',
        'Assigned To',
        'Status',
        'Resolution Details'
    ]);

    foreach ($filteredIncidents as $incident) {
        fputcsv($output, [
            safeCsvValue($incident['IncidentID']),
            safeCsvValue($incident['DateTimeOfIncident']),
            safeCsvValue($incident['LocationName'] ?? 'Unknown'),
            safeCsvValue($incident['IncidentTypeName'] ?? 'Unclassified'),
            safeCsvValue($incident['IncidentDescription']),
            safeCsvValue(
                trim(
                    ($incident['ReporterFirstName'] ?? '') . ' ' .
                    ($incident['ReporterLastName'] ?? '')
                )
            ),
            safeCsvValue(
                trim(
                    ($incident['AssigneeFirstName'] ?? '') . ' ' .
                    ($incident['AssigneeLastName'] ?? '')
                )
            ),
            safeCsvValue($incident['Status']),
            safeCsvValue($incident['ResolutionDetails'] ?? '')
        ]);
    }

    fclose($output);
    exit();
}

/* Build a download link that retains all current filters */
$exportParams = $_GET;
unset($exportParams['export']);
$exportParams['export'] = 'csv';

$exportUrl = 'reports.php?' . http_build_query($exportParams);

$jsonFlags =
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_AMP |
    JSON_HEX_QUOT;

$chartStatusLabels = json_encode($statuses, $jsonFlags);
$chartStatusValues = json_encode(
    array_values($statusCounts),
    $jsonFlags
);

$chartMonthLabels = json_encode($monthlyLabels, $jsonFlags);
$chartMonthValues = json_encode($monthlyValues, $jsonFlags);

$chartTypeLabels = json_encode(
    array_keys($topTypes),
    $jsonFlags
);

$chartTypeValues = json_encode(
    array_values($topTypes),
    $jsonFlags
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reports &amp; Analytics | Incident Reporting System</title>

<!-- Chart.js draws the interactive charts -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
* {
    box-sizing: border-box;
}

:root {
    --navy: #172554;
    --blue: #4058a0;
    --blue-light: #edf1ff;
    --gold: #edc783;
    --background: #f3f5fa;
    --white: #ffffff;
    --text: #263247;
    --muted: #78839a;
    --border: #e7ebf3;
    --green: #178466;
}

body {
    margin: 0;
    font-family: "Segoe UI", Arial, sans-serif;
    background: var(--background);
    color: var(--text);
}

.sidebar {
    position: fixed;
    inset: 0 auto 0 0;
    width: 245px;
    padding: 25px 16px;
    overflow-y: auto;
    color: white;
    background: linear-gradient(165deg, #172554, #334d91 72%, #4058a0);
}

.brand {
    font-size: 19px;
    font-weight: 800;
    line-height: 1.5;
    margin: 0 8px 8px;
    letter-spacing: .2px;
}

.brand small {
    display: block;
    color: #d6e1ff;
    font-size: 11px;
    font-weight: 400;
    letter-spacing: .3px;
}

.nav-label {
    color: #b9c9ee;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 1.5px;
    margin: 30px 10px 11px;
}

.sidebar a {
    display: flex;
    align-items: center;
    gap: 11px;
    color: #edf2ff;
    text-decoration: none;
    padding: 13px 12px;
    margin: 5px 0;
    border-radius: 10px;
    font-size: 13px;
    transition: background .2s, transform .2s;
}

.sidebar a:hover {
    background: rgba(255,255,255,.12);
    transform: translateX(2px);
}

.sidebar a.active {
    color: var(--navy);
    background: white;
    font-weight: 700;
    box-shadow: 0 5px 15px rgba(0,0,0,.1);
}

.nav-icon {
    width: 23px;
    text-align: center;
    font-size: 17px;
}

.main {
    margin-left: 245px;
    min-width: 0;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    padding: 17px 29px;
    background: white;
    border-bottom: 1px solid var(--border);
    color: #68738b;
    font-size: 12px;
}

.breadcrumb {
    color: var(--muted);
}

.breadcrumb strong {
    color: var(--navy);
}

.user-chip {
    border: 1px solid var(--border);
    background: #fafbfe;
    padding: 8px 12px;
    border-radius: 30px;
    color: var(--navy);
}

.content {
    max-width: 1700px;
    margin: auto;
    padding: 28px;
}

.hero {
    position: relative;
    overflow: hidden;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 24px;
    padding: 31px;
    margin-bottom: 23px;
    border-radius: 20px;
    color: white;
    background: linear-gradient(115deg, #172554 0%, #283d7c 54%, #4967b0 100%);
    box-shadow: 0 10px 30px rgba(23,37,84,.16);
}

.hero::after {
    content: "";
    position: absolute;
    width: 260px;
    height: 260px;
    right: 4%;
    top: -140px;
    border: 36px solid rgba(255,255,255,.07);
    border-radius: 50%;
}

.hero-copy {
    position: relative;
    z-index: 1;
}

.eyebrow {
    text-transform: uppercase;
    letter-spacing: 1.8px;
    font-size: 10px;
    font-weight: 800;
    color: #dbe5ff;
    margin-bottom: 11px;
}

.hero h1 {
    margin: 0 0 10px;
    font-size: clamp(24px, 3vw, 34px);
    letter-spacing: -.6px;
}

.hero p {
    max-width: 650px;
    margin: 0;
    color: #e0e8ff;
    line-height: 1.7;
    font-size: 13px;
}

.hero-actions {
    position: relative;
    z-index: 2;
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 40px;
    border: none;
    border-radius: 9px;
    padding: 11px 15px;
    font: inherit;
    font-size: 12px;
    font-weight: 750;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    transition: transform .15s, filter .15s;
}

.button:hover {
    transform: translateY(-1px);
    filter: brightness(.97);
}

.button-gold {
    background: var(--gold);
    color: #43351d;
}

.button-white {
    background: white;
    color: var(--navy);
}

.button-navy {
    background: var(--navy);
    color: white;
}

.button-soft {
    background: #edf1fb;
    color: var(--navy);
}

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: end;
    flex-wrap: wrap;
    gap: 10px;
    margin: 28px 0 14px;
}

.section-heading h2 {
    color: var(--navy);
    margin: 0;
    font-size: 17px;
}

.section-heading p {
    color: var(--muted);
    font-size: 12px;
    margin: 5px 0 0;
}

.section-kicker {
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.3px;
    text-transform: uppercase;
    color: #7685a5;
    margin-bottom: 6px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
}

.stat-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 19px;
    min-width: 0;
    box-shadow: 0 4px 14px rgba(29,48,91,.035);
    position: relative;
    overflow: hidden;
}

.stat-card::before {
    content: "";
    position: absolute;
    width: 4px;
    left: 0;
    top: 0;
    bottom: 0;
    background: var(--accent, #4058a0);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
}

.stat-title {
    color: var(--muted);
    font-size: 12px;
    font-weight: 650;
}

.stat-icon {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 39px;
    height: 39px;
    border-radius: 12px;
    color: var(--accent, #4058a0);
    background: var(--icon-bg, #edf1ff);
    font-size: 19px;
}

.stat-value {
    color: var(--navy);
    font-size: 32px;
    font-weight: 850;
    letter-spacing: -.8px;
    margin: 14px 0 6px;
    line-height: 1.1;
}

.stat-foot {
    color: var(--muted);
    font-size: 11px;
    margin-top: 9px;
}

.progress-track {
    width: 100%;
    height: 5px;
    background: #eef1f7;
    border-radius: 12px;
    overflow: hidden;
    margin-top: 12px;
}

.progress-fill {
    height: 100%;
    background: var(--accent, #4058a0);
    border-radius: 12px;
}

.chart-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(280px, 1fr);
    gap: 17px;
}

.chart-grid.equal {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.panel {
    min-width: 0;
    background: white;
    border: 1px solid var(--border);
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 4px 14px rgba(29,48,91,.035);
    margin-bottom: 17px;
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: start;
    gap: 12px;
    padding: 20px 22px 12px;
}

.panel-heading h3 {
    margin: 0;
    color: var(--navy);
    font-size: 15px;
}

.panel-heading p {
    margin: 6px 0 0;
    color: var(--muted);
    line-height: 1.5;
    font-size: 11px;
}

.panel-tag {
    border-radius: 30px;
    background: #edf1ff;
    color: #4058a0;
    padding: 6px 9px;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

.chart-area {
    height: 265px;
    position: relative;
    padding: 13px 19px 22px;
}

.chart-area.doughnut-area {
    height: 265px;
    max-width: 420px;
    margin: auto;
}

.chart-caption {
    padding: 0 22px 20px;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.5;
}

.location-list {
    padding: 7px 22px 22px;
}

.location-item {
    margin: 16px 0;
}

.location-top {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    font-size: 12px;
    margin-bottom: 8px;
}

.location-name {
    overflow-wrap: anywhere;
}

.location-count {
    color: var(--navy);
    font-weight: 800;
}

.location-track {
    height: 8px;
    border-radius: 30px;
    background: #edf0f7;
    overflow: hidden;
}

.location-fill {
    height: 100%;
    border-radius: 30px;
    background: linear-gradient(90deg, #4058a0, #6f8ce0);
}

.filters {
    display: grid;
    grid-template-columns: minmax(180px, 1.5fr) repeat(3, minmax(130px, 1fr)) auto auto;
    align-items: end;
    gap: 12px;
    padding: 18px 22px 21px;
    border-top: 1px solid #f0f2f7;
}

.field label {
    display: block;
    margin-bottom: 7px;
    color: #5f6c84;
    font-size: 11px;
    font-weight: 750;
}

input, select {
    width: 100%;
    min-width: 0;
    padding: 11px 12px;
    border: 1px solid #dce2ee;
    background: white;
    border-radius: 9px;
    color: var(--text);
    font: inherit;
    font-size: 12px;
    outline: none;
}

input:focus, select:focus {
    border-color: #7187d0;
    box-shadow: 0 0 0 3px rgba(64,88,160,.09);
}

.table-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 17px 22px;
}

.table-toolbar p {
    margin: 0;
    color: var(--muted);
    font-size: 12px;
}

.toolbar-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
}

thead th {
    padding: 13px 15px;
    background: #f7f8fc;
    color: #69758c;
    text-align: left;
    text-transform: uppercase;
    font-size: 10px;
    letter-spacing: .5px;
    white-space: nowrap;
    border-top: 1px solid var(--border);
    border-bottom: 1px solid var(--border);
}

tbody td {
    padding: 15px;
    text-align: left;
    vertical-align: top;
    color: #4a566d;
    font-size: 12px;
    line-height: 1.5;
    border-bottom: 1px solid #edf0f5;
}

tbody tr:hover {
    background: #fbfcff;
}

.incident-number {
    color: var(--navy);
    font-weight: 800;
}

.table-date {
    white-space: nowrap;
}

.description-cell {
    min-width: 220px;
    max-width: 320px;
    overflow-wrap: anywhere;
}

.status {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.status-Reported {
    background: #fff2d8;
    color: #895b08;
}

.status-Under-Investigation {
    background: #e0eaff;
    color: #2446a5;
}

.status-Resolved {
    background: #dff7ea;
    color: #17744f;
}

.status-Closed {
    background: #eceef3;
    color: #535d70;
}

.empty {
    text-align: center;
    padding: 50px 20px;
    color: var(--muted);
}

.empty-icon {
    font-size: 35px;
    margin-bottom: 9px;
}

.empty h3 {
    color: var(--navy);
    margin: 0 0 8px;
}

.empty p {
    font-size: 12px;
}

.footer {
    color: var(--muted);
    text-align: center;
    font-size: 11px;
    padding: 18px 0 5px;
}

/* Printer-friendly report */
@media print {
    @page {
        size: landscape;
        margin: 12mm;
    }

    body {
        background: white;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .sidebar, .topbar, .hero-actions, .filters,
    .toolbar-actions, .no-print, .footer {
        display: none !important;
    }

    .main {
        margin: 0;
    }

    .content {
        max-width: none;
        padding: 0;
    }

    .hero {
        background: white;
        color: #172554;
        box-shadow: none;
        border: 1px solid #ddd;
        padding: 15px;
    }

    .hero p, .eyebrow {
        color: #333;
    }

    .stat-card, .panel {
        break-inside: avoid;
        box-shadow: none;
    }

    .chart-grid, .chart-grid.equal {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .chart-area {
        height: 210px;
    }

    .table-wrap {
        overflow: visible;
    }

    table {
        min-width: 0;
    }

    th, td {
        padding: 6px;
        font-size: 8px;
    }
}

@media(max-width: 1250px) {
    .filters {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .chart-grid, .chart-grid.equal {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 1050px) {
    .sidebar {
        width: 215px;
    }

    .main {
        margin-left: 215px;
    }

    .cards {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .hero {
        align-items: start;
        flex-direction: column;
    }
}

@media(max-width: 650px) {
    .sidebar {
        position: static;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
    }

    .content {
        padding: 14px;
    }

    .cards {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .stat-card {
        padding: 14px;
    }

    .stat-value {
        font-size: 27px;
    }

    .filters {
        grid-template-columns: 1fr;
    }

    .hero {
        padding: 23px;
    }

    .hero-actions {
        width: 100%;
    }
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="brand">
        INCIDENT REPORTING
        <small>Safety Management System</small>
    </div>

    <div class="nav-label">Workspace</div>
    <a href="administrator.php"><span class="nav-icon">▦</span> Dashboard</a>
    <a href="manage_users.php"><span class="nav-icon">♙</span> Manage Users</a>
    <a href="incidents.php"><span class="nav-icon">▤</span> Incidents</a>
    <a href="incident_types.php"><span class="nav-icon">◇</span> Incident Types</a>
    <a href="reports.php" class="active"><span class="nav-icon">▥</span> Reports &amp; Analytics</a>
    <a href="investigations.php"><span class="nav-icon">⌕</span> Investigations</a>

    <div class="nav-label">Account</div>
    <a href="logout.php"><span class="nav-icon">⇥</span> Logout</a>
</aside>

<div class="main">
    <header class="topbar">
        <div class="breadcrumb">
            Workspace &nbsp;›&nbsp; <strong>Reports &amp; Analytics</strong>
        </div>
        <div class="user-chip">
            ◉ &nbsp; <?= h($fullName) ?>
        </div>
    </header>

    <main class="content">

        <section class="hero">
            <div class="hero-copy">
                <div class="eyebrow">Management insights · Live database data</div>
                <h1>Reports &amp; Analytics</h1>
                <p>
                    Monitor safety incidents, identify patterns, compare incident types,
                    and generate detailed reports to support better institutional decisions.
                </p>
            </div>

            <div class="hero-actions">
                <a class="button button-gold" href="<?= h($exportUrl) ?>">
                    ↓ &nbsp; Export CSV
                </a>
                <button class="button button-white" type="button" onclick="window.print()">
                    ⎙ &nbsp; Print Report
                </button>
            </div>
        </section>

        <div class="section-heading">
            <div>
                <div class="section-kicker">At a glance</div>
                <h2>Incident overview</h2>
                <p>Statistics calculated from every incident in your database.</p>
            </div>
        </div>

        <section class="cards">
            <div class="stat-card" style="--accent:#4058a0;--icon-bg:#edf1ff;">
                <div class="stat-top">
                    <span class="stat-title">Total Incidents</span>
                    <span class="stat-icon">▤</span>
                </div>
                <div class="stat-value"><?= $total ?></div>
                <div class="stat-foot">All recorded incident reports</div>
                <div class="progress-track">
                    <div class="progress-fill" style="width:100%"></div>
                </div>
            </div>

            <div class="stat-card" style="--accent:#d39a29;--icon-bg:#fff4dc;">
                <div class="stat-top">
                    <span class="stat-title">Reported</span>
                    <span class="stat-icon">⚠</span>
                </div>
                <div class="stat-value"><?= $statusCounts['Reported'] ?></div>
                <div class="stat-foot">Awaiting further action</div>
                <div class="progress-track">
                    <div class="progress-fill"
                         style="width:<?= $total ? ($statusCounts['Reported'] / $total * 100) : 0 ?>%"></div>
                </div>
            </div>

            <div class="stat-card" style="--accent:#4874da;--icon-bg:#e8efff;">
                <div class="stat-top">
                    <span class="stat-title">Under Investigation</span>
                    <span class="stat-icon">⌕</span>
                </div>
                <div class="stat-value"><?= $statusCounts['Under Investigation'] ?></div>
                <div class="stat-foot">Cases being investigated</div>
                <div class="progress-track">
                    <div class="progress-fill"
                         style="width:<?= $total ? ($statusCounts['Under Investigation'] / $total * 100) : 0 ?>%"></div>
                </div>
            </div>

            <div class="stat-card" style="--accent:#178466;--icon-bg:#ddf7ed;">
                <div class="stat-top">
                    <span class="stat-title">Resolved / Closed</span>
                    <span class="stat-icon">✓</span>
                </div>
                <div class="stat-value"><?= $resolvedTotal ?></div>
                <div class="stat-foot">
                    <?= $resolutionRate ?>% of recorded incidents
                </div>
                <div class="progress-track">
                    <div class="progress-fill"
                         style="width:<?= $resolutionRate ?>%"></div>
                </div>
            </div>
        </section>

        <div class="section-heading">
            <div>
                <div class="section-kicker">Data visualisation</div>
                <h2>Trends and distribution</h2>
                <p>Explore when incidents occur and which categories need attention.</p>
            </div>
        </div>

        <section class="chart-grid">
            <div class="panel">
                <div class="panel-heading">
                    <div>
                        <h3>Incident trend</h3>
                        <p>Number of incidents recorded in each of the last six months.</p>
                    </div>
                    <span class="panel-tag">6 MONTHS</span>
                </div>
                <div class="chart-area">
                    <canvas id="trendChart"></canvas>
                </div>
            </div>

            <div class="panel">
                <div class="panel-heading">
                    <div>
                        <h3>Status distribution</h3>
                        <p>How all recorded incidents are currently classified.</p>
                    </div>
                    <span class="panel-tag">ALL RECORDS</span>
                </div>
                <div class="chart-area doughnut-area">
                    <canvas id="statusChart"></canvas>
                </div>
                <div class="chart-caption">
                    Reported, under investigation, resolved, and closed incidents.
                </div>
            </div>
        </section>

        <section class="chart-grid equal">
            <div class="panel">
                <div class="panel-heading">
                    <div>
                        <h3>Incidents by type</h3>
                        <p>The most frequently recorded incident categories.</p>
                    </div>
                    <span class="panel-tag">TOP 6</span>
                </div>
                <div class="chart-area">
                    <canvas id="typeChart"></canvas>
                </div>
            </div>

            <div class="panel">
                <div class="panel-heading">
                    <div>
                        <h3>Frequently affected locations</h3>
                        <p>Locations with the highest number of reported incidents.</p>
                    </div>
                    <span class="panel-tag">TOP 5</span>
                </div>

                <div class="location-list">
                    <?php if (count($topLocations) === 0): ?>
                        <div class="empty">
                            <div class="empty-icon">⌖</div>
                            <h3>No location data yet</h3>
                            <p>Location rankings will appear when incidents are recorded.</p>
                        </div>
                    <?php else: ?>
                        <?php
                        $maxLocationCount = max($topLocations);
                        foreach ($topLocations as $locationName => $locationCount):
                            $percentage = $maxLocationCount > 0
                                ? ($locationCount / $maxLocationCount * 100)
                                : 0;
                        ?>
                            <div class="location-item">
                                <div class="location-top">
                                    <span class="location-name"><?= h($locationName) ?></span>
                                    <span class="location-count"><?= $locationCount ?></span>
                                </div>
                                <div class="location-track">
                                    <div class="location-fill"
                                         style="width:<?= $percentage ?>%"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <div class="section-heading">
            <div>
                <div class="section-kicker">Detailed records</div>
                <h2>Incident report register</h2>
                <p>Search, filter, export, or print the incident records you need.</p>
            </div>
        </div>

        <section class="panel">
            <form class="filters" method="GET" action="reports.php">
                <div class="field">
                    <label for="search">Search records</label>
                    <input
                        type="search"
                        id="search"
                        name="search"
                        placeholder="ID, description, location..."
                        value="<?= h($search) ?>"
                    >
                </div>

                <div class="field">
                    <label for="status">Incident status</label>
                    <select id="status" name="status">
                        <option value="">All statuses</option>
                        <?php foreach ($statuses as $option): ?>
                            <option value="<?= h($option) ?>"
                                <?= $statusFilter === $option ? 'selected' : '' ?>>
                                <?= h($option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="date_from">From date</label>
                    <input
                        type="date"
                        id="date_from"
                        name="date_from"
                        value="<?= h($dateFrom) ?>"
                    >
                </div>

                <div class="field">
                    <label for="date_to">To date</label>
                    <input
                        type="date"
                        id="date_to"
                        name="date_to"
                        value="<?= h($dateTo) ?>"
                    >
                </div>

                <button type="submit" class="button button-navy">
                    Apply Filters
                </button>

                <a href="reports.php" class="button button-soft">Reset</a>
            </form>

            <div class="table-toolbar">
                <p>
                    Showing <strong><?= count($filteredIncidents) ?></strong>
                    of <strong><?= $total ?></strong> total records.
                    <?php if ($statusFilter !== ''): ?>
                        Status: <strong><?= h($statusFilter) ?></strong>.
                    <?php endif; ?>
                </p>

                <div class="toolbar-actions">
                    <a class="button button-soft" href="<?= h($exportUrl) ?>">
                        ↓ Export filtered CSV
                    </a>
                    <button class="button button-navy"
                            type="button"
                            onclick="window.print()">
                        ⎙ Print / Save PDF
                    </button>
                </div>
            </div>

            <?php if (count($filteredIncidents) === 0): ?>
                <div class="empty">
                    <div class="empty-icon">▤</div>
                    <h3>No matching reports</h3>
                    <p>Try changing the search term or clearing your filters.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Incident</th>
                                <th>Date &amp; Time</th>
                                <th>Location</th>
                                <th>Type</th>
                                <th>Description</th>
                                <th>Reported By</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php foreach ($filteredIncidents as $incident): ?>
                            <?php
                            $statusClass = str_replace(
                                ' ',
                                '-',
                                $incident['Status'] ?? ''
                            );
                            ?>
                            <tr>
                                <td>
                                    <span class="incident-number">
                                        #<?= h($incident['IncidentID']) ?>
                                    </span>
                                </td>

                                <td class="table-date">
                                    <?= h($incident['DateTimeOfIncident']) ?>
                                </td>

                                <td>
                                    <?= h($incident['LocationName'] ?? 'Unknown') ?>
                                </td>

                                <td>
                                    <?= h($incident['IncidentTypeName'] ?? 'Unclassified') ?>
                                </td>

                                <td class="description-cell">
                                    <?= h($incident['IncidentDescription']) ?>
                                    <?php if (!empty($incident['ResolutionDetails'])): ?>
                                        <br><br>
                                        <strong>Resolution:</strong>
                                        <?= h($incident['ResolutionDetails']) ?>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= h(
                                        trim(
                                            ($incident['ReporterFirstName'] ?? '') . ' ' .
                                            ($incident['ReporterLastName'] ?? '')
                                        )
                                    ) ?>
                                </td>

                                <td>
                                    <span class="status status-<?= h($statusClass) ?>">
                                        <?= h($incident['Status']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <div class="footer">
            Incident Reporting &amp; Safety Management System
            &copy; <?= date('Y') ?>
        </div>
    </main>
</div>

<script>
/* Chart data comes from the PHP queries above. */
const statusLabels = <?= $chartStatusLabels ?>;
const statusValues = <?= $chartStatusValues ?>;
const monthLabels = <?= $chartMonthLabels ?>;
const monthValues = <?= $chartMonthValues ?>;
const typeLabels = <?= $chartTypeLabels ?>;
const typeValues = <?= $chartTypeValues ?>;

if (typeof Chart !== 'undefined') {
    Chart.defaults.font.family = "'Segoe UI', Arial, sans-serif";
    Chart.defaults.color = '#78839a';

    const gridColor = '#edf0f6';

    const trendElement = document.getElementById('trendChart');

    new Chart(trendElement, {
        type: 'line',
        data: {
            labels: monthLabels,
            datasets: [{
                label: 'Incidents',
                data: monthValues,
                borderColor: '#4058a0',
                backgroundColor: 'rgba(64, 88, 160, 0.12)',
                borderWidth: 3,
                fill: true,
                tension: 0.36,
                pointRadius: 4,
                pointHoverRadius: 6,
                pointBackgroundColor: '#ffffff',
                pointBorderColor: '#4058a0',
                pointBorderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#172554',
                    padding: 12,
                    displayColors: false
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    border: { display: false }
                },
                y: {
                    beginAtZero: true,
                    ticks: { precision: 0 },
                    grid: { color: gridColor },
                    border: { display: false }
                }
            }
        }
    });

    new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: {
            labels: statusLabels,
            datasets: [{
                data: statusValues,
                backgroundColor: [
                    '#d9a23c',
                    '#5478d4',
                    '#20a179',
                    '#9aa4b6'
                ],
                borderColor: '#ffffff',
                borderWidth: 4,
                hoverOffset: 7
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '66%',
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        pointStyle: 'circle',
                        padding: 15,
                        boxWidth: 8,
                        font: { size: 10 }
                    }
                },
                tooltip: {
                    backgroundColor: '#172554',
                    padding: 12
                }
            }
        }
    });

    new Chart(document.getElementById('typeChart'), {
        type: 'bar',
        data: {
            labels: typeLabels,
            datasets: [{
                label: 'Incidents',
                data: typeValues,
                backgroundColor: [
                    '#4058a0',
                    '#6e85ca',
                    '#e1b75b',
                    '#4c9f8a',
                    '#9c8bd4',
                    '#8da0b7'
                ],
                borderRadius: 7,
                borderSkipped: false,
                maxBarThickness: 42
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#172554',
                    padding: 12,
                    displayColors: false
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: { precision: 0 },
                    grid: { color: gridColor },
                    border: { display: false }
                },
                y: {
                    grid: { display: false },
                    border: { display: false }
                }
            }
        }
    });
} else {
    document.querySelectorAll('.chart-area').forEach(function (area) {
        area.innerHTML =
            '<p style="text-align:center;color:#78839a;padding:35px 10px;">' +
            'Charts could not load. Check your internet connection and refresh this page.' +
            '</p>';
    });
}
</script>

</body>
</html>

<?php
session_start();

if (!isset($_SESSION['UserID'])) {
    header("Location: login.php");
    exit();
}

require_once 'database.php';

// Get administrator's name
$firstName = $_SESSION['FirstName'] ?? 'Administrator';
$lastName = $_SESSION['LastName'] ?? '';
$fullName = trim($firstName . ' ' . $lastName);

// Safely retrieve a single number
function getCount($conn, $sql) {
    $result = $conn->query($sql);
    if ($result && $row = $result->fetch_row()) {
        return (int)$row[0];
    }
    return 0;
}

// Automatically identify the incident date column
$dateColumn = null;
$columns = $conn->query("SHOW COLUMNS FROM Incidents");

$dateCandidates = [
    'DateTime',
    'IncidentDateTime',
    'IncidentDate',
    'CreatedAt',
    'DateReported'
];

if ($columns) {
    $availableColumns = [];
    while ($column = $columns->fetch_assoc()) {
        $availableColumns[] = $column['Field'];
    }

    foreach ($dateCandidates as $candidate) {
        foreach ($availableColumns as $available) {
            if (strcasecmp($candidate, $available) === 0) {
                $dateColumn = $available;
                break 2;
            }
        }
    }
}

// Main statistics
$totalIncidents = getCount($conn, "SELECT COUNT(*) FROM Incidents");

$reported = getCount(
    $conn,
    "SELECT COUNT(*) FROM Incidents WHERE Status = 'Reported'"
);

$investigating = getCount(
    $conn,
    "SELECT COUNT(*) FROM Incidents WHERE Status = 'Under Investigation'"
);

$resolved = getCount(
    $conn,
    "SELECT COUNT(*) FROM Incidents WHERE Status IN ('Resolved', 'Closed')"
);

$unresolved = getCount(
    $conn,
    "SELECT COUNT(*) FROM Incidents WHERE Status NOT IN ('Resolved', 'Closed')"
);

// Incident status chart
$statusLabels = [];
$statusValues = [];

$statusResult = $conn->query(
    "SELECT Status, COUNT(*) AS total
     FROM Incidents
     GROUP BY Status"
);

if ($statusResult) {
    while ($row = $statusResult->fetch_assoc()) {
        $statusLabels[] = $row['Status'];
        $statusValues[] = (int)$row['total'];
    }
}

// Incident types chart
$typeLabels = [];
$typeValues = [];

$typeResult = $conn->query(
    "SELECT t.IncidentTypeName, COUNT(i.IncidentID) AS total
     FROM IncidentTypes t
     LEFT JOIN Incidents i
     ON t.IncidentTypeID = i.IncidentTypeID
     GROUP BY t.IncidentTypeID, t.IncidentTypeName
     ORDER BY total DESC"
);

if ($typeResult) {
    while ($row = $typeResult->fetch_assoc()) {
        $typeLabels[] = $row['IncidentTypeName'];
        $typeValues[] = (int)$row['total'];
    }
}

// Monthly incident trend
$monthLabels = [];
$monthValues = [];

if ($dateColumn !== null) {
    $safeDateColumn = "`" . str_replace("`", "``", $dateColumn) . "`";

    $monthlyResult = $conn->query(
        "SELECT DATE_FORMAT($safeDateColumn, '%b %Y') AS month_name,
                COUNT(*) AS total
         FROM Incidents
         WHERE $safeDateColumn >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
         GROUP BY YEAR($safeDateColumn), MONTH($safeDateColumn),
                  DATE_FORMAT($safeDateColumn, '%b %Y')
         ORDER BY YEAR($safeDateColumn), MONTH($safeDateColumn)"
    );

    if ($monthlyResult) {
        while ($row = $monthlyResult->fetch_assoc()) {
            $monthLabels[] = $row['month_name'];
            $monthValues[] = (int)$row['total'];
        }
    }
}

// Recent incidents
$dateSelect = $dateColumn !== null
    ? "i.`" . str_replace("`", "``", $dateColumn) . "` AS IncidentDate"
    : "NULL AS IncidentDate";

$recentSql = "
    SELECT
        i.IncidentID,
        i.IncidentDescription,
        i.Status,
        $dateSelect,
        t.IncidentTypeName,
        l.LocationName
    FROM Incidents i
    LEFT JOIN IncidentTypes t
        ON i.IncidentTypeID = t.IncidentTypeID
    LEFT JOIN IncidentLocations l
        ON i.LocationID = l.LocationID
    ORDER BY i.IncidentID DESC
    LIMIT 10
";

$recentResult = $conn->query($recentSql);

function clean($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reports & Analytics | Incident Reporting System</title>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Segoe UI', Arial, sans-serif;
}

body {
    background: #f3f5fa;
    color: #172554;
}

.sidebar {
    width: 245px;
    height: 100vh;
    position: fixed;
    left: 0;
    top: 0;
    background: #172554;
    padding: 28px 18px;
    color: white;
}

.brand {
    font-size: 21px;
    font-weight: 800;
    margin-bottom: 8px;
}

.brand span {
    color: #edc783;
}

.sidebar small {
    color: #b9c5df;
    font-size: 12px;
}

.menu {
    margin-top: 38px;
}

.menu a {
    display: block;
    color: #dce5fa;
    text-decoration: none;
    padding: 14px 15px;
    margin-bottom: 9px;
    border-radius: 10px;
    transition: .3s;
    font-size: 14px;
}

.menu a:hover,
.menu a.active {
    background: #4058a0;
    color: white;
}

.main {
    margin-left: 245px;
    padding: 30px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    gap: 15px;
}

.topbar h1 {
    font-size: 27px;
    margin-bottom: 6px;
}

.topbar p {
    color: #718096;
    font-size: 14px;
}

.admin {
    background: white;
    padding: 12px 18px;
    border-radius: 12px;
    box-shadow: 0 4px 15px #17255410;
    font-weight: 600;
}

.welcome {
    background: linear-gradient(120deg, #172554, #4058a0);
    color: white;
    padding: 27px;
    border-radius: 17px;
    margin-bottom: 25px;
    box-shadow: 0 8px 25px #17255420;
}

.welcome h2 {
    font-size: 23px;
    margin-bottom: 8px;
}

.welcome p {
    color: #e0e7ff;
    line-height: 1.6;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 23px;
    border-radius: 15px;
    box-shadow: 0 4px 18px #1725540c;
    border-bottom: 4px solid #4967b0;
}

.stat-card:nth-child(2) {
    border-color: #edc783;
}

.stat-card:nth-child(3) {
    border-color: #e58c55;
}

.stat-card:nth-child(4) {
    border-color: #36a58b;
}

.stat-card p {
    color: #718096;
    font-size: 13px;
    margin-bottom: 12px;
}

.stat-card h2 {
    font-size: 31px;
    color: #172554;
}

.section-title {
    font-size: 19px;
    margin: 28px 0 15px;
}

.charts {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.chart-card,
.table-card {
    background: white;
    padding: 22px;
    border-radius: 15px;
    box-shadow: 0 4px 18px #1725540c;
}

.chart-card h3,
.table-card h3 {
    margin-bottom: 20px;
    font-size: 16px;
}

.chart-container {
    height: 270px;
    position: relative;
}

.table-card {
    margin-top: 20px;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th {
    background: #f1f4fb;
    color: #4058a0;
    text-align: left;
    padding: 14px;
    font-size: 13px;
}

td {
    padding: 14px;
    border-bottom: 1px solid #edf0f6;
    font-size: 13px;
}

.status {
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    display: inline-block;
    background: #e8edf8;
    color: #4058a0;
}

.status.resolved,
.status.closed {
    background: #e2f5ed;
    color: #16845d;
}

.status.reported {
    background: #fff1d8;
    color: #a66a09;
}

.status.under-investigation {
    background: #e8e9ff;
    color: #5148a5;
}

.actions {
    display: flex;
    gap: 10px;
    margin-top: 18px;
}

.btn {
    border: none;
    border-radius: 9px;
    padding: 11px 17px;
    cursor: pointer;
    font-weight: 600;
    text-decoration: none;
    font-size: 13px;
}

.btn-primary {
    background: #4058a0;
    color: white;
}

.btn-gold {
    background: #edc783;
    color: #172554;
}

.footer {
    text-align: center;
    padding: 25px;
    color: #8792a8;
    font-size: 12px;
}

@media(max-width: 1050px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 750px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .menu {
        display: flex;
        flex-wrap: wrap;
        margin-top: 20px;
    }

    .menu a {
        margin-right: 5px;
    }

    .main {
        margin-left: 0;
        padding: 18px;
    }

    .charts {
        grid-template-columns: 1fr;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media print {
    .sidebar,
    .actions {
        display: none;
    }

    .main {
        margin: 0;
        padding: 10px;
    }

    body {
        background: white;
    }

    .chart-card,
    .table-card,
    .stat-card {
        box-shadow: none;
        border: 1px solid #ddd;
    }
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="brand">INCIDENT<span>TRACK</span></div>
    <small>Safety Management System</small>

    <nav class="menu">
        <a href="administrator.php">Dashboard</a>
        <a href="manage_users.php">Manage Users</a>
        <a href="incidents.php">Incidents</a>
        <a href="incident_types.php">Incident Types</a>
        <a href="investigations.php">Investigations</a>
        <a href="corrective_actions.php">Corrective Actions</a>
        <a href="notifications.php">Notifications</a>
        <a href="reports.php" class="active">Reports & Analytics</a>
        <a href="logout.php">Logout</a>
    </nav>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Reports & Analytics</h1>
            <p>Monitor incidents, identify trends and evaluate safety performance.</p>
        </div>

        <div class="admin">
            Administrator: <?= clean($fullName) ?>
        </div>
    </div>

    <section class="welcome">
        <h2>Safety Performance Overview</h2>
        <p>
            Welcome to the reporting centre. Use these insights to monitor
            reported incidents, track investigations and evaluate resolved cases.
        </p>
    </section>

    <section class="stats">

        <div class="stat-card">
            <p>TOTAL INCIDENTS</p>
            <h2><?= $totalIncidents ?></h2>
        </div>

        <div class="stat-card">
            <p>REPORTED INCIDENTS</p>
            <h2><?= $reported ?></h2>
        </div>

        <div class="stat-card">
            <p>UNDER INVESTIGATION</p>
            <h2><?= $investigating ?></h2>
        </div>

        <div class="stat-card">
            <p>RESOLVED / CLOSED</p>
            <h2><?= $resolved ?></h2>
        </div>

    </section>

    <h2 class="section-title">Incident Analysis</h2>

    <section class="charts">

        <div class="chart-card">
            <h3>Incidents by Status</h3>
            <div class="chart-container">
                <canvas id="statusChart"></canvas>
            </div>
        </div>

        <div class="chart-card">
            <h3>Incidents by Type</h3>
            <div class="chart-container">
                <canvas id="typeChart"></canvas>
            </div>
        </div>

        <div class="chart-card">
            <h3>Monthly Incident Trends</h3>
            <div class="chart-container">
                <canvas id="monthlyChart"></canvas>
            </div>

            <?php if ($dateColumn === null): ?>
                <p style="color:#a66a09;font-size:12px;margin-top:10px;">
                    Monthly trends are unavailable because no recognised incident date column was found.
                </p>
            <?php endif; ?>
        </div>

        <div class="chart-card">
            <h3>Resolution Overview</h3>
            <div class="chart-container">
                <canvas id="resolutionChart"></canvas>
            </div>
        </div>

    </section>

    <section class="table-card">
        <h3>Recent Incident Records</h3>

        <table>
            <thead>
                <tr>
                    <th>Incident ID</th>
                    <th>Description</th>
                    <th>Incident Type</th>
                    <th>Location</th>
                    <th>Date</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>
            <?php if ($recentResult && $recentResult->num_rows > 0): ?>

                <?php while ($incident = $recentResult->fetch_assoc()): ?>
                    <?php
                    $statusClass = strtolower(
                        str_replace(' ', '-', $incident['Status'] ?? '')
                    );
                    ?>

                    <tr>
                        <td>#<?= clean($incident['IncidentID']) ?></td>

                        <td>
                            <?= clean($incident['IncidentDescription']) ?>
                        </td>

                        <td>
                            <?= clean($incident['IncidentTypeName'] ?? 'Not specified') ?>
                        </td>

                        <td>
                            <?= clean($incident['LocationName'] ?? 'Not specified') ?>
                        </td>

                        <td>
                            <?= $incident['IncidentDate']
                                ? clean(date('d M Y', strtotime($incident['IncidentDate'])))
                                : 'Not available' ?>
                        </td>

                        <td>
                            <span class="status <?= clean($statusClass) ?>">
                                <?= clean($incident['Status']) ?>
                            </span>
                        </td>
                    </tr>

                <?php endwhile; ?>

            <?php else: ?>
                <tr>
                    <td colspan="6" style="text-align:center;">
                        No incident records available yet.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>

        <div class="actions">
            <button class="btn btn-primary" onclick="window.print()">
                Print Report
            </button>

            <a href="incidents.php" class="btn btn-gold">
                View All Incidents
            </a>
        </div>

    </section>

    <div class="footer">
        Incident Reporting System | Safety, Accountability & Prevention
    </div>

</main>

<script>
const statusLabels = <?= json_encode($statusLabels) ?>;
const statusValues = <?= json_encode($statusValues) ?>;

const typeLabels = <?= json_encode($typeLabels) ?>;
const typeValues = <?= json_encode($typeValues) ?>;

const monthLabels = <?= json_encode($monthLabels) ?>;
const monthValues = <?= json_encode($monthValues) ?>;

new Chart(document.getElementById('statusChart'), {
    type: 'doughnut',
    data: {
        labels: statusLabels,
        datasets: [{
            data: statusValues,
            backgroundColor: ['#4058a0', '#edc783', '#36a58b', '#e58c55', '#8b7acb'],
            borderWidth: 2
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'bottom' }
        }
    }
});

new Chart(document.getElementById('typeChart'), {
    type: 'bar',
    data: {
        labels: typeLabels,
        datasets: [{
            label: 'Number of incidents',
            data: typeValues,
            backgroundColor: '#4967b0',
            borderRadius: 7
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: { precision: 0 }
            }
        }
    }
});

new Chart(document.getElementById('monthlyChart'), {
    type: 'line',
    data: {
        labels: monthLabels,
        datasets: [{
            label: 'Incidents',
            data: monthValues,
            borderColor: '#4058a0',
            backgroundColor: 'rgba(64,88,160,0.15)',
            fill: true,
            tension: 0.35,
            pointRadius: 5
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'bottom' }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: { precision: 0 }
            }
        }
    }
});

new Chart(document.getElementById('resolutionChart'), {
    type: 'pie',
    data: {
        labels: ['Resolved / Closed', 'Unresolved'],
        datasets: [{
            data: [<?= $resolved ?>, <?= $unresolved ?>],
            backgroundColor: ['#36a58b', '#edc783'],
            borderWidth: 2
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'bottom' }
        }
    }
});
</script>

</body>
</html>
