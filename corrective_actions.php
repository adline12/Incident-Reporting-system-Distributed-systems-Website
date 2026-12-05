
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
$currentUserID = (int)$_SESSION['UserID'];

if (empty($_SESSION['action_csrf_token'])) {
    $_SESSION['action_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['action_csrf_token'];

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function isValidActionDate($value) {
    if ($value === '') {
        return true;
    }

    $date = DateTime::createFromFormat('!Y-m-d', $value);

    return $date && $date->format('Y-m-d') === $value;
}

$actionStatuses = ['Pending', 'In Progress', 'Completed'];
$today = date('Y-m-d');

$message = '';
$messageType = 'success';

if (isset($_GET['saved'])) {
    $message = 'Corrective action saved successfully.';
}

/* CREATE OR UPDATE A CORRECTIVE ACTION */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['save_action'])
) {
    $postedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $postedToken)) {
        $message = 'Your form session has expired. Refresh the page and try again.';
        $messageType = 'error';
    } else {
        $actionID = filter_var(
            $_POST['action_id'] ?? '0',
            FILTER_VALIDATE_INT
        );

        $incidentID = filter_var(
            $_POST['incident_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $assignedTo = filter_var(
            $_POST['assigned_to'] ?? '',
            FILTER_VALIDATE_INT
        );

        $description = trim($_POST['action_description'] ?? '');
        $dueDate = trim($_POST['due_date'] ?? '');
        $completionDate = trim($_POST['completion_date'] ?? '');
        $actionStatus = $_POST['action_status'] ?? 'Pending';
        $remarks = trim($_POST['remarks'] ?? '');

        if (
            $actionID === false ||
            $actionID < 0 ||
            !$incidentID ||
            !$assignedTo ||
            $description === '' ||
            !in_array($actionStatus, $actionStatuses, true) ||
            !isValidActionDate($dueDate) ||
            !isValidActionDate($completionDate)
        ) {
            $message = 'Please complete the required fields and check the dates.';
            $messageType = 'error';
        } elseif (
            $dueDate !== '' &&
            $completionDate !== '' &&
            $completionDate < $dueDate
        ) {
            $message = 'The completion date cannot be earlier than the due date.';
            $messageType = 'error';
        } else {
            try {
                /* Verify the incident exists */
                $checkIncident = $conn->prepare(
                    "SELECT IncidentID FROM incidents WHERE IncidentID = ?"
                );

                if (!$checkIncident) {
                    throw new Exception($conn->error);
                }

                $checkIncident->bind_param("i", $incidentID);
                $checkIncident->execute();
                $checkIncident->store_result();

                $incidentExists = $checkIncident->num_rows > 0;
                $checkIncident->close();

                if (!$incidentExists) {
                    throw new Exception('The selected incident was not found.');
                }

                /* Verify that the assignee is an eligible staff member */
                $checkUser = $conn->prepare(
                    "SELECT UserID
                     FROM users
                     WHERE UserID = ?
                       AND Role IN ('Administrator', 'Instructor', 'Staff')"
                );

                if (!$checkUser) {
                    throw new Exception($conn->error);
                }

                $checkUser->bind_param("i", $assignedTo);
                $checkUser->execute();
                $checkUser->store_result();

                $validAssignee = $checkUser->num_rows > 0;
                $checkUser->close();

                if (!$validAssignee) {
                    throw new Exception(
                        'Select an administrator, instructor, or staff member.'
                    );
                }

                if ($actionStatus === 'Completed' && $completionDate === '') {
                    $completionDate = $today;
                }

                if ($actionStatus !== 'Completed') {
                    $completionDate = '';
                }

                $dueDateValue = $dueDate === '' ? null : $dueDate;
                $completionDateValue = $completionDate === ''
                    ? null
                    : $completionDate;

                if ($actionID > 0) {
                    /* Confirm the action exists before updating */
                    $checkAction = $conn->prepare(
                        "SELECT ActionID
                         FROM correctiveactions
                         WHERE ActionID = ?"
                    );

                    if (!$checkAction) {
                        throw new Exception($conn->error);
                    }

                    $checkAction->bind_param("i", $actionID);
                    $checkAction->execute();
                    $checkAction->store_result();

                    $actionExists = $checkAction->num_rows > 0;
                    $checkAction->close();

                    if (!$actionExists) {
                        throw new Exception(
                            'The corrective action no longer exists.'
                        );
                    }

                    $stmt = $conn->prepare(
                        "UPDATE correctiveactions
                         SET IncidentID = ?,
                             ActionDescription = ?,
                             AssignedTo = ?,
                             DueDate = ?,
                             CompletionDate = ?,
                             ActionStatus = ?,
                             Remarks = ?
                         WHERE ActionID = ?"
                    );

                    if (!$stmt) {
                        throw new Exception($conn->error);
                    }

                    $stmt->bind_param(
                        "isissssi",
                        $incidentID,
                        $description,
                        $assignedTo,
                        $dueDateValue,
                        $completionDateValue,
                        $actionStatus,
                        $remarks,
                        $actionID
                    );
                } else {
                    $stmt = $conn->prepare(
                        "INSERT INTO correctiveactions
                        (
                            IncidentID,
                            ActionDescription,
                            AssignedTo,
                            DueDate,
                            CompletionDate,
                            ActionStatus,
                            Remarks
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?)"
                    );

                    if (!$stmt) {
                        throw new Exception($conn->error);
                    }

                    $stmt->bind_param(
                        "isissss",
                        $incidentID,
                        $description,
                        $assignedTo,
                        $dueDateValue,
                        $completionDateValue,
                        $actionStatus,
                        $remarks
                    );
                }

                if (!$stmt->execute()) {
                    throw new Exception($stmt->error);
                }

                $stmt->close();

                header("Location: corrective_actions.php?saved=1");
                exit();

            } catch (Throwable $error) {
                $message = 'Could not save the corrective action: '
                    . $error->getMessage();
                $messageType = 'error';
            }
        }
    }
}

/* LOAD INCIDENT OPTIONS */
$incidentResult = $conn->query(
    "SELECT
        i.IncidentID,
        i.IncidentDescription,
        i.Status,
        l.LocationName,
        t.IncidentTypeName
     FROM incidents i
     LEFT JOIN incidentlocations l
        ON i.LocationID = l.LocationID
     LEFT JOIN incidenttypes t
        ON i.IncidentTypeID = t.IncidentTypeID
     ORDER BY i.IncidentID DESC"
);

if (!$incidentResult) {
    die('Could not load incidents: ' . e($conn->error));
}

$incidentOptions = [];

while ($row = $incidentResult->fetch_assoc()) {
    $incidentOptions[] = $row;
}

/* LOAD USERS WHO CAN BE ASSIGNED ACTIONS */
$userResult = $conn->query(
    "SELECT UserID, FirstName, LastName, Role
     FROM users
     WHERE Role IN ('Administrator', 'Instructor', 'Staff')
     ORDER BY FirstName, LastName"
);

if (!$userResult) {
    die('Could not load staff members: ' . e($conn->error));
}

$users = [];

while ($row = $userResult->fetch_assoc()) {
    $users[] = $row;
}

/* LOAD CORRECTIVE ACTIONS */
$actionResult = $conn->query(
    "SELECT
        ca.ActionID,
        ca.IncidentID,
        ca.ActionDescription,
        ca.AssignedTo,
        ca.DueDate,
        ca.CompletionDate,
        ca.ActionStatus,
        ca.Remarks,
        i.IncidentDescription,
        l.LocationName,
        t.IncidentTypeName,
        u.FirstName AS AssigneeFirstName,
        u.LastName AS AssigneeLastName
     FROM correctiveactions ca
     LEFT JOIN incidents i
        ON ca.IncidentID = i.IncidentID
     LEFT JOIN incidentlocations l
        ON i.LocationID = l.LocationID
     LEFT JOIN incidenttypes t
        ON i.IncidentTypeID = t.IncidentTypeID
     LEFT JOIN users u
        ON ca.AssignedTo = u.UserID
     ORDER BY
        CASE WHEN ca.DueDate IS NULL THEN 1 ELSE 0 END,
        ca.DueDate ASC,
        ca.ActionID DESC"
);

if (!$actionResult) {
    die('Could not load corrective actions: ' . e($conn->error));
}

$allActions = [];

while ($row = $actionResult->fetch_assoc()) {
    $allActions[] = $row;
}

/* CALCULATE DASHBOARD STATISTICS */
$totalActions = count($allActions);
$pendingCount = 0;
$inProgressCount = 0;
$completedCount = 0;
$overdueCount = 0;
$dueSoonCount = 0;
$dueSoonDate = date('Y-m-d', strtotime('+7 days'));

$statusCounts = [
    'Pending' => 0,
    'In Progress' => 0,
    'Completed' => 0
];

$staffWorkload = [];

foreach ($allActions as $action) {
    $status = $action['ActionStatus'] ?? 'Pending';

    if (isset($statusCounts[$status])) {
        $statusCounts[$status]++;
    }

    if ($status === 'Pending') {
        $pendingCount++;
    } elseif ($status === 'In Progress') {
        $inProgressCount++;
    } elseif ($status === 'Completed') {
        $completedCount++;
    }

    $dueDate = $action['DueDate'] ?? '';

    if ($dueDate !== '' && $status !== 'Completed') {
        if ($dueDate < $today) {
            $overdueCount++;
        } elseif ($dueDate <= $dueSoonDate) {
            $dueSoonCount++;
        }
    }

    $staffName = trim(
        ($action['AssigneeFirstName'] ?? '') . ' ' .
        ($action['AssigneeLastName'] ?? '')
    );

    if ($staffName === '') {
        $staffName = 'Unassigned';
    }

    $staffWorkload[$staffName] =
        ($staffWorkload[$staffName] ?? 0) + 1;
}

arsort($staffWorkload);
$topStaff = array_slice($staffWorkload, 0, 6, true);

/* SEARCH AND FILTER */
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$deadlineFilter = $_GET['deadline'] ?? '';

if (!in_array($statusFilter, $actionStatuses, true)) {
    $statusFilter = '';
}

if (!in_array(
    $deadlineFilter,
    ['', 'overdue', 'due_soon', 'no_due_date'],
    true
)) {
    $deadlineFilter = '';
}

$filteredActions = [];

foreach ($allActions as $action) {
    $status = $action['ActionStatus'] ?? '';
    $dueDate = $action['DueDate'] ?? '';

    if ($statusFilter !== '' && $status !== $statusFilter) {
        continue;
    }

    if (
        $deadlineFilter === 'overdue' &&
        ($dueDate === '' || $dueDate >= $today || $status === 'Completed')
    ) {
        continue;
    }

    if (
        $deadlineFilter === 'due_soon' &&
        ($dueDate === '' || $dueDate < $today ||
         $dueDate > $dueSoonDate || $status === 'Completed')
    ) {
        continue;
    }

    if ($deadlineFilter === 'no_due_date' && $dueDate !== '') {
        continue;
    }

    $searchableText = implode(' ', [
        $action['ActionID'] ?? '',
        $action['IncidentID'] ?? '',
        $action['ActionDescription'] ?? '',
        $action['IncidentDescription'] ?? '',
        $action['LocationName'] ?? '',
        $action['IncidentTypeName'] ?? '',
        $action['AssigneeFirstName'] ?? '',
        $action['AssigneeLastName'] ?? '',
        $action['ActionStatus'] ?? '',
        $action['Remarks'] ?? ''
    ]);

    if (
        $search !== '' &&
        stripos($searchableText, $search) === false
    ) {
        continue;
    }

    $filteredActions[] = $action;
}

/* CSV EXPORT OF CURRENT FILTERED RESULTS */
function safeCsv($value) {
    $value = (string)($value ?? '');

    if (preg_match('/^[\s]*[=+\-@\t\r]/', $value)) {
        return "'" . $value;
    }

    return $value;
}

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header(
        'Content-Disposition: attachment; filename="corrective_actions_' .
        date('Y-m-d') . '.csv"'
    );

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Action ID',
        'Incident ID',
        'Incident Type',
        'Location',
        'Corrective Action',
        'Assigned To',
        'Due Date',
        'Completion Date',
        'Status',
        'Remarks'
    ]);

    foreach ($filteredActions as $action) {
        fputcsv($output, [
            safeCsv($action['ActionID']),
            safeCsv($action['IncidentID']),
            safeCsv($action['IncidentTypeName'] ?? ''),
            safeCsv($action['LocationName'] ?? ''),
            safeCsv($action['ActionDescription']),
            safeCsv(
                trim(
                    ($action['AssigneeFirstName'] ?? '') . ' ' .
                    ($action['AssigneeLastName'] ?? '')
                )
            ),
            safeCsv($action['DueDate'] ?? ''),
            safeCsv($action['CompletionDate'] ?? ''),
            safeCsv($action['ActionStatus']),
            safeCsv($action['Remarks'] ?? '')
        ]);
    }

    fclose($output);
    exit();
}

$exportParams = $_GET;
unset($exportParams['export']);
$exportParams['export'] = 'csv';
$exportUrl = 'corrective_actions.php?' . http_build_query($exportParams);

$statusLabelsJson = json_encode(
    array_keys($statusCounts),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);

$statusValuesJson = json_encode(
    array_values($statusCounts),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);

$staffLabelsJson = json_encode(
    array_keys($topStaff),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);

$staffValuesJson = json_encode(
    array_values($topStaff),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Corrective Action Centre</title>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
* { box-sizing: border-box; }

:root {
    --navy: #172554;
    --blue: #4058a0;
    --background: #f3f5fa;
    --muted: #78839a;
    --border: #e7ebf3;
}

body {
    margin: 0;
    font-family: "Segoe UI", Arial, sans-serif;
    background: var(--background);
    color: #263247;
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
}

.brand small {
    display: block;
    font-size: 11px;
    font-weight: 400;
    color: #dbeafe;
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
}

.sidebar a:hover {
    background: rgba(255,255,255,.12);
}

.sidebar a.active {
    color: var(--navy);
    background: white;
    font-weight: 750;
}

.nav-icon {
    width: 23px;
    text-align: center;
    font-size: 17px;
}

.main { margin-left: 245px; min-width: 0; }

.topbar {
    padding: 18px 29px;
    background: white;
    border-bottom: 1px solid var(--border);
    color: #68738b;
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    font-size: 12px;
}

.user-chip {
    color: var(--navy);
    background: #f7f8fc;
    border: 1px solid var(--border);
    padding: 7px 12px;
    border-radius: 30px;
}

.content {
    max-width: 1700px;
    margin: auto;
    padding: 28px;
}

.hero {
    position: relative;
    overflow: hidden;
    padding: 31px;
    margin-bottom: 24px;
    border-radius: 20px;
    color: white;
    background: linear-gradient(115deg, #172554, #283d7c 58%, #4967b0);
    box-shadow: 0 10px 28px rgba(23,37,84,.15);
}

.hero::after {
    content: "";
    position: absolute;
    width: 245px;
    height: 245px;
    right: 4%;
    top: -140px;
    border: 34px solid rgba(255,255,255,.07);
    border-radius: 50%;
}

.eyebrow {
    color: #dbe5ff;
    text-transform: uppercase;
    letter-spacing: 1.6px;
    font-size: 10px;
    font-weight: 800;
    margin-bottom: 11px;
}

.hero h1 {
    position: relative;
    z-index: 1;
    font-size: clamp(25px, 3vw, 34px);
    letter-spacing: -.6px;
    margin: 0 0 10px;
}

.hero p {
    position: relative;
    z-index: 1;
    color: #e0e8ff;
    margin: 0;
    max-width: 780px;
    font-size: 13px;
    line-height: 1.7;
}

.hero-buttons {
    position: relative;
    z-index: 2;
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 22px;
}

.button {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 7px;
    padding: 11px 15px;
    min-height: 40px;
    border: 0;
    border-radius: 9px;
    font: inherit;
    font-size: 12px;
    font-weight: 750;
    text-decoration: none;
    cursor: pointer;
    transition: transform .15s, filter .15s;
}

.button:hover {
    transform: translateY(-1px);
    filter: brightness(.97);
}

.primary { color: white; background: var(--navy); }
.gold { color: #43351d; background: #edc783; }
.white { color: var(--navy); background: white; }
.soft { color: var(--navy); background: #edf1fb; }

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: end;
    flex-wrap: wrap;
    gap: 12px;
    margin: 28px 0 14px;
}

.section-heading h2 {
    margin: 0;
    color: var(--navy);
    font-size: 17px;
}

.section-heading p {
    color: var(--muted);
    font-size: 12px;
    margin: 6px 0 0;
}

.kicker {
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 1.4px;
    color: #7a88a5;
    margin-bottom: 6px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 14px;
}

.card, .panel {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    box-shadow: 0 4px 14px rgba(29,48,91,.035);
}

.card {
    padding: 18px;
    min-width: 0;
    border-left: 4px solid var(--accent, #4058a0);
}

.card-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
}

.card-title {
    color: var(--muted);
    font-size: 11px;
    font-weight: 700;
}

.card-icon {
    display: grid;
    place-items: center;
    width: 37px;
    height: 37px;
    border-radius: 11px;
    flex-shrink: 0;
    font-size: 18px;
    color: var(--accent, #4058a0);
    background: var(--tint, #edf1ff);
}

.card-value {
    color: var(--navy);
    font-size: 30px;
    letter-spacing: -.7px;
    font-weight: 850;
    margin: 13px 0 5px;
}

.card-note {
    color: var(--muted);
    font-size: 10px;
    line-height: 1.5;
}

.progress-track {
    height: 5px;
    margin-top: 12px;
    overflow: hidden;
    background: #edf0f7;
    border-radius: 20px;
}

.progress-fill {
    height: 100%;
    border-radius: 20px;
    background: var(--accent, #4058a0);
}

.chart-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
    gap: 17px;
}

.panel {
    min-width: 0;
    margin-bottom: 18px;
    overflow: hidden;
}

.panel-heading {
    padding: 21px 22px 12px;
}

.panel-heading h3 {
    color: var(--navy);
    font-size: 15px;
    margin: 0 0 7px;
}

.panel-heading p {
    color: var(--muted);
    font-size: 11px;
    line-height: 1.5;
    margin: 0;
}

.panel-tag {
    display: inline-block;
    background: #edf1ff;
    color: #4058a0;
    padding: 6px 9px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
}

.chart-area {
    height: 240px;
    position: relative;
    padding: 12px 18px 20px;
}

.staff-list {
    padding: 8px 22px 24px;
}

.staff-item {
    margin: 15px 0;
}

.staff-top {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    font-size: 12px;
    margin-bottom: 7px;
}

.staff-top strong {
    color: var(--navy);
}

.staff-track {
    height: 8px;
    background: #eef1f7;
    border-radius: 20px;
    overflow: hidden;
}

.staff-fill {
    height: 100%;
    border-radius: 20px;
    background: linear-gradient(90deg, #4058a0, #7b90da);
}

.panel-heading-row {
    display: flex;
    justify-content: space-between;
    align-items: start;
    gap: 12px;
}

.notice {
    padding: 14px 17px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 13px;
}

.notice.success { color: #166534; background: #dcfce7; }
.notice.error { color: #991b1b; background: #fee2e2; }

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    padding: 18px 22px 24px;
}

.form-grid[hidden] { display: none; }

.field label {
    display: block;
    margin-bottom: 7px;
    color: #58647c;
    font-size: 11px;
    font-weight: 750;
}

input, select, textarea {
    width: 100%;
    min-width: 0;
    padding: 11px 12px;
    border: 1px solid #dce2ee;
    border-radius: 9px;
    background: white;
    color: #263247;
    font: inherit;
    font-size: 12px;
    outline: none;
}

textarea {
    min-height: 88px;
    resize: vertical;
}

input:focus, select:focus, textarea:focus {
    border-color: #7187d0;
    box-shadow: 0 0 0 3px rgba(64,88,160,.09);
}

.full { grid-column: 1 / -1; }

.actions-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    padding: 0 22px 22px;
}

.filters {
    display: grid;
    grid-template-columns: minmax(170px, 1.4fr) repeat(2, minmax(130px, 1fr)) auto auto;
    gap: 12px;
    align-items: end;
    padding: 17px 22px 22px;
    border-top: 1px solid #f0f2f7;
}

.table-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 15px 22px;
}

.table-toolbar p {
    margin: 0;
    font-size: 11px;
    color: var(--muted);
}

.toolbar-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.table-wrap { overflow-x: auto; }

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
    letter-spacing: .4px;
    border-top: 1px solid var(--border);
    border-bottom: 1px solid var(--border);
    white-space: nowrap;
}

tbody td {
    padding: 15px;
    color: #4a566d;
    vertical-align: top;
    font-size: 12px;
    line-height: 1.5;
    border-bottom: 1px solid #edf0f5;
}

tbody tr:hover { background: #fbfcff; }

.action-id {
    color: var(--navy);
    font-weight: 850;
}

.description {
    min-width: 210px;
    max-width: 310px;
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

.status-Pending { background: #fff2d8; color: #895b08; }
.status-In-Progress { background: #e0eaff; color: #2446a5; }
.status-Completed { background: #dff7ea; color: #17744f; }

.overdue-label {
    display: inline-block;
    background: #fee2e2;
    color: #991b1b;
    padding: 5px 7px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
}

.due-soon-label {
    display: inline-block;
    color: #895b08;
    background: #fff2d8;
    padding: 5px 7px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
}

.edit-row[hidden] { display: none; }

.edit-row > td {
    padding: 0;
    background: #f7f9ff;
}

.edit-box {
    padding: 21px;
    border-bottom: 2px solid #dfe6fc;
}

.edit-box h3 {
    margin: 0 0 5px;
    color: var(--navy);
    font-size: 15px;
}

.edit-box p {
    font-size: 11px;
    color: var(--muted);
    margin: 0 0 17px;
}

.empty {
    padding: 42px 20px;
    text-align: center;
    color: var(--muted);
}

.empty-icon { font-size: 32px; margin-bottom: 10px; }
.empty h3 { color: var(--navy); margin: 0 0 8px; }

.footer {
    color: var(--muted);
    text-align: center;
    font-size: 11px;
    padding: 18px 0 5px;
}

@media(max-width: 1400px) {
    .cards { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}

@media(max-width: 1150px) {
    .chart-grid { grid-template-columns: 1fr; }
    .filters { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}

@media(max-width: 850px) {
    .sidebar { width: 210px; }
    .main { margin-left: 210px; }
    .content { padding: 18px; }
    .cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .hero { padding: 23px; }
}

@media(max-width: 650px) {
    .sidebar { position: static; width: 100%; height: auto; }
    .main { margin-left: 0; }
    .content { padding: 14px; }
    .cards { gap: 10px; }
    .card { padding: 13px; }
    .card-value { font-size: 26px; }
    .form-grid, .filters { grid-template-columns: 1fr; }
    .full { grid-column: auto; }
    .hero h1 { font-size: 25px; }
}

@media print {
    @page { size: landscape; margin: 12mm; }

    body {
        background: white;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .sidebar, .topbar, .hero-buttons, .filters, .actions-row,
    .toolbar-actions, .no-print, .footer, .edit-row {
        display: none !important;
    }

    .main { margin: 0; }
    .content { max-width: none; padding: 0; }

    .hero {
        background: white;
        color: var(--navy);
        box-shadow: none;
        border: 1px solid #ddd;
    }

    .hero p, .eyebrow { color: #333; }
    .card, .panel { box-shadow: none; break-inside: avoid; }
    .chart-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .chart-area { height: 200px; }
    table { min-width: 0; }
    th, td { padding: 6px; font-size: 8px; }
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
    <a href="reports.php"><span class="nav-icon">▥</span> Reports &amp; Analytics</a>
    <a href="investigations.php"><span class="nav-icon">⌕</span> Investigations</a>
    <a href="corrective_actions.php" class="active"><span class="nav-icon">✓</span> Corrective Actions</a>

    <div class="nav-label">Account</div>
    <a href="logout.php"><span class="nav-icon">⇥</span> Logout</a>
</aside>

<div class="main">

<header class="topbar">
    <span>Workspace &nbsp;›&nbsp; <strong>Corrective Action Centre</strong></span>
    <span class="user-chip">◉ &nbsp; <?= e($fullName) ?></span>
</header>

<main class="content">

    <section class="hero">
        <div class="eyebrow">Follow-up management · Live database records</div>
        <h1>Corrective Action Centre</h1>
        <p>
            Turn incident findings into practical follow-up work.
            Assign responsibility, set deadlines, monitor progress and document
            completed actions to help prevent incidents from happening again.
        </p>

        <div class="hero-buttons">
            <button class="button gold" type="button"
                onclick="toggleForm('newActionForm')">
                + Create Corrective Action
            </button>

            <a class="button white" href="<?= e($exportUrl) ?>">
                ↓ Export Action Register
            </a>

            <button class="button white" type="button" onclick="window.print()">
                ⎙ Print Register
            </button>
        </div>
    </section>

    <?php if ($message !== ''): ?>
        <div class="notice <?= e($messageType) ?>">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <div class="section-heading">
        <div>
            <div class="kicker">Management overview</div>
            <h2>Action performance</h2>
            <p>Current totals, work in progress and deadlines requiring attention.</p>
        </div>
    </div>

    <section class="cards">
        <div class="card" style="--accent:#4058a0;--tint:#edf1ff;">
            <div class="card-top">
                <span class="card-title">TOTAL ACTIONS</span>
                <span class="card-icon">▤</span>
            </div>
            <div class="card-value"><?= $totalActions ?></div>
            <div class="card-note">All recorded corrective actions</div>
            <div class="progress-track">
                <div class="progress-fill" style="width:100%"></div>
            </div>
        </div>

        <div class="card" style="--accent:#d39a29;--tint:#fff4dc;">
            <div class="card-top">
                <span class="card-title">PENDING</span>
                <span class="card-icon">◷</span>
            </div>
            <div class="card-value"><?= $pendingCount ?></div>
            <div class="card-note">Actions waiting to begin</div>
            <div class="progress-track">
                <div class="progress-fill"
                    style="width:<?= $totalActions ? $pendingCount / $totalActions * 100 : 0 ?>%"></div>
            </div>
        </div>

        <div class="card" style="--accent:#4874da;--tint:#e8efff;">
            <div class="card-top">
                <span class="card-title">IN PROGRESS</span>
                <span class="card-icon">↗</span>
            </div>
            <div class="card-value"><?= $inProgressCount ?></div>
            <div class="card-note">Actions being implemented</div>
            <div class="progress-track">
                <div class="progress-fill"
                    style="width:<?= $totalActions ? $inProgressCount / $totalActions * 100 : 0 ?>%"></div>
            </div>
        </div>

        <div class="card" style="--accent:#178466;--tint:#ddf7ed;">
            <div class="card-top">
                <span class="card-title">COMPLETED</span>
                <span class="card-icon">✓</span>
            </div>
            <div class="card-value"><?= $completedCount ?></div>
            <div class="card-note">
                <?= $totalActions ? round($completedCount / $totalActions * 100) : 0 ?>% completion rate
            </div>
            <div class="progress-track">
                <div class="progress-fill"
                    style="width:<?= $totalActions ? $completedCount / $totalActions * 100 : 0 ?>%"></div>
            </div>
        </div>

        <div class="card" style="--accent:#c33e4d;--tint:#ffeaec;">
            <div class="card-top">
                <span class="card-title">OVERDUE</span>
                <span class="card-icon">!</span>
            </div>
            <div class="card-value"><?= $overdueCount ?></div>
            <div class="card-note"><?= $dueSoonCount ?> due within the next 7 days</div>
            <div class="progress-track">
                <div class="progress-fill"
                    style="width:<?= $totalActions ? min(100, $overdueCount / $totalActions * 100) : 0 ?>%"></div>
            </div>
        </div>
    </section>

    <div class="section-heading">
        <div>
            <div class="kicker">Visual insights</div>
            <h2>Progress and staff workload</h2>
            <p>Understand the current status of follow-up work at a glance.</p>
        </div>
    </div>

    <section class="chart-grid">
        <div class="panel">
            <div class="panel-heading panel-heading-row">
                <div>
                    <h3>Corrective Action Status</h3>
                    <p>Distribution of all recorded corrective actions.</p>
                </div>
                <span class="panel-tag">ALL ACTIONS</span>
            </div>

            <div class="chart-area">
                <canvas id="actionStatusChart"></canvas>
            </div>
        </div>

        <div class="panel">
            <div class="panel-heading panel-heading-row">
                <div>
                    <h3>Assigned Workload</h3>
                    <p>Number of actions assigned to each staff member.</p>
                </div>
                <span class="panel-tag">TOP 6</span>
            </div>

            <?php if (count($topStaff) === 0): ?>
                <div class="empty">
                    <div class="empty-icon">♙</div>
                    <h3>No assigned actions yet</h3>
                    <p>Workload figures will appear after actions have been recorded.</p>
                </div>
            <?php else: ?>
                <div class="staff-list">
                    <?php
                    $maxWorkload = max($topStaff);
                    foreach ($topStaff as $staffName => $staffCount):
                        $percent = $maxWorkload > 0
                            ? $staffCount / $maxWorkload * 100
                            : 0;
                    ?>
                        <div class="staff-item">
                            <div class="staff-top">
                                <span><?= e($staffName) ?></span>
                                <strong><?= $staffCount ?></strong>
                            </div>
                            <div class="staff-track">
                                <div class="staff-fill" style="width:<?= $percent ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <h2>Build a Corrective Action</h2>
            <p>Link an action to an incident, assign a responsible staff member and set a deadline.</p>
        </div>

        <div class="actions-row">
            <?php if (count($incidentOptions) === 0): ?>
                <p>No incidents are available. Report an incident before creating a corrective action.</p>
            <?php elseif (count($users) === 0): ?>
                <p>No eligible administrators, instructors or staff are available for assignment.</p>
            <?php else: ?>
                <button class="button gold" type="button"
                    onclick="toggleForm('newActionForm')">
                    + Add New Action
                </button>
            <?php endif; ?>
        </div>

        <form id="newActionForm" class="form-grid"
              method="POST" action="corrective_actions.php" hidden>

            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="action_id" value="0">

            <div class="field">
                <label>Related incident *</label>
                <select name="incident_id" required>
                    <option value="">Select incident</option>
                    <?php foreach ($incidentOptions as $incident): ?>
                        <option value="<?= (int)$incident['IncidentID'] ?>">
                            <?= e(
                                '#' . $incident['IncidentID'] . ' — ' .
                                ($incident['IncidentTypeName'] ?? 'Incident') . ' — ' .
                                ($incident['LocationName'] ?? 'Unknown location')
                            ) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label>Responsible staff member *</label>
                <select name="assigned_to" required>
                    <option value="">Choose staff member</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= (int)$user['UserID'] ?>">
                            <?= e(
                                $user['FirstName'] . ' ' .
                                $user['LastName'] . ' (' .
                                $user['Role'] . ')'
                            ) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field full">
                <label>Corrective action description *</label>
                <textarea name="action_description"
                    placeholder="Describe the action required to address the problem and help prevent it from happening again..."
                    required></textarea>
            </div>

            <div class="field">
                <label>Due date</label>
                <input type="date" name="due_date">
            </div>

            <div class="field">
                <label>Initial status</label>
                <select name="action_status" required>
                    <option value="Pending">Pending</option>
                    <option value="In Progress">In Progress</option>
                    <option value="Completed">Completed</option>
                </select>
            </div>

            <div class="field full">
                <label>Remarks and instructions</label>
                <textarea name="remarks"
                    placeholder="Add any further instructions or supporting notes..."></textarea>
            </div>

            <div class="field full">
                <button type="submit" class="button primary"
                    name="save_action" value="1">
                    Save Corrective Action
                </button>

                <button type="button" class="button soft"
                    onclick="toggleForm('newActionForm')">
                    Cancel
                </button>
            </div>
        </form>
    </section>

    <div class="section-heading">
        <div>
            <div class="kicker">Action register</div>
            <h2>All Corrective Actions</h2>
            <p>Search assignments, monitor deadlines and update progress.</p>
        </div>
    </div>

    <section class="panel">
        <form class="filters" method="GET" action="corrective_actions.php">
            <div class="field">
                <label for="search">Search records</label>
                <input type="search" id="search" name="search"
                    placeholder="Action, incident, location, staff..."
                    value="<?= e($search) ?>">
            </div>

            <div class="field">
                <label for="status">Action status</label>
                <select id="status" name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($actionStatuses as $option): ?>
                        <option value="<?= e($option) ?>"
                            <?= $statusFilter === $option ? 'selected' : '' ?>>
                            <?= e($option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="deadline">Deadline filter</label>
                <select id="deadline" name="deadline">
                    <option value="">All deadlines</option>
                    <option value="overdue" <?= $deadlineFilter === 'overdue' ? 'selected' : '' ?>>
                        Overdue actions
                    </option>
                    <option value="due_soon" <?= $deadlineFilter === 'due_soon' ? 'selected' : '' ?>>
                        Due within 7 days
                    </option>
                    <option value="no_due_date" <?= $deadlineFilter === 'no_due_date' ? 'selected' : '' ?>>
                        No due date set
                    </option>
                </select>
            </div>

            <button class="button primary" type="submit">Apply Filters</button>
            <a class="button soft" href="corrective_actions.php">Reset</a>
        </form>

        <div class="table-toolbar">
            <p>
                Showing <strong><?= count($filteredActions) ?></strong>
                of <strong><?= $totalActions ?></strong> action records.
            </p>

            <div class="toolbar-actions">
                <a class="button soft" href="<?= e($exportUrl) ?>">↓ Export CSV</a>
                <button class="button primary" type="button" onclick="window.print()">
                    ⎙ Print Register
                </button>
            </div>
        </div>

        <?php if (count($filteredActions) === 0): ?>
            <div class="empty">
                <div class="empty-icon">✓</div>
                <h3>No matching corrective actions</h3>
                <p>Create an action above, or adjust your filters.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Action</th>
                            <th>Related Incident</th>
                            <th>Location</th>
                            <th>Action Description</th>
                            <th>Assigned To</th>
                            <th>Due Date</th>
                            <th>Status</th>
                            <th>Manage</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($filteredActions as $action): ?>
                        <?php
                        $id = (int)$action['ActionID'];
                        $actionStatus = $action['ActionStatus'] ?? 'Pending';
                        $statusClass = str_replace(' ', '-', $actionStatus);
                        $dueDate = $action['DueDate'] ?? '';

                        $isOverdue =
                            $dueDate !== '' &&
                            $dueDate < $today &&
                            $actionStatus !== 'Completed';

                        $isDueSoon =
                            $dueDate !== '' &&
                            $dueDate >= $today &&
                            $dueDate <= $dueSoonDate &&
                            $actionStatus !== 'Completed';
                        ?>

                        <tr>
                            <td><span class="action-id">#<?= $id ?></span></td>

                            <td>
                                <strong>#<?= (int)$action['IncidentID'] ?></strong>
                                <br>
                                <small><?= e($action['IncidentTypeName'] ?? 'Incident') ?></small>
                            </td>

                            <td><?= e($action['LocationName'] ?? 'Unknown') ?></td>

                            <td class="description">
                                <?= e($action['ActionDescription']) ?>
                                <?php if (!empty($action['Remarks'])): ?>
                                    <br><br>
                                    <small><strong>Remarks:</strong> <?= e($action['Remarks']) ?></small>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= e(
                                    trim(
                                        ($action['AssigneeFirstName'] ?? '') . ' ' .
                                        ($action['AssigneeLastName'] ?? '')
                                    ) ?: 'Unassigned'
                                ) ?>
                            </td>

                            <td>
                                <?= e($dueDate ?: 'Not set') ?>
                                <?php if ($isOverdue): ?>
                                    <br><span class="overdue-label">OVERDUE</span>
                                <?php elseif ($isDueSoon): ?>
                                    <br><span class="due-soon-label">DUE SOON</span>
                                <?php endif; ?>

                                <?php if (!empty($action['CompletionDate'])): ?>
                                    <br><small>Completed: <?= e($action['CompletionDate']) ?></small>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="status status-<?= e($statusClass) ?>">
                                    <?= e($actionStatus) ?>
                                </span>
                            </td>

                            <td>
                                <button class="button primary" type="button"
                                    onclick="toggleEdit('editAction<?= $id ?>')">
                                    View / Edit
                                </button>
                            </td>
                        </tr>

                        <tr id="editAction<?= $id ?>" class="edit-row" hidden>
                            <td colspan="8">
                                <div class="edit-box">
                                    <h3>Edit Corrective Action #<?= $id ?></h3>
                                    <p>
                                        Update its assignment, description, deadlines, status and remarks.
                                    </p>

                                    <form method="POST" action="corrective_actions.php"
                                          class="form-grid">

                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="action_id" value="<?= $id ?>">

                                        <div class="field">
                                            <label>Related incident *</label>
                                            <select name="incident_id" required>
                                                <?php foreach ($incidentOptions as $incident): ?>
                                                    <option
                                                        value="<?= (int)$incident['IncidentID'] ?>"
                                                        <?= (int)$action['IncidentID'] === (int)$incident['IncidentID'] ? 'selected' : '' ?>>
                                                        <?= e(
                                                            '#' . $incident['IncidentID'] . ' — ' .
                                                            ($incident['IncidentTypeName'] ?? 'Incident') . ' — ' .
                                                            ($incident['LocationName'] ?? 'Unknown')
                                                        ) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <div class="field">
                                            <label>Responsible staff member *</label>
                                            <select name="assigned_to" required>
                                                <?php foreach ($users as $user): ?>
                                                    <option
                                                        value="<?= (int)$user['UserID'] ?>"
                                                        <?= (int)$action['AssignedTo'] === (int)$user['UserID'] ? 'selected' : '' ?>>
                                                        <?= e(
                                                            $user['FirstName'] . ' ' .
                                                            $user['LastName'] . ' (' .
                                                            $user['Role'] . ')'
                                                        ) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <div class="field full">
                                            <label>Corrective action description *</label>
                                            <textarea name="action_description" required><?= e($action['ActionDescription']) ?></textarea>
                                        </div>

                                        <div class="field">
                                            <label>Due date</label>
                                            <input type="date" name="due_date"
                                                value="<?= e($action['DueDate'] ?? '') ?>">
                                        </div>

                                        <div class="field">
                                            <label>Completion date</label>
                                            <input type="date" name="completion_date"
                                                value="<?= e($action['CompletionDate'] ?? '') ?>">
                                        </div>

                                        <div class="field">
                                            <label>Action status</label>
                                            <select name="action_status" required>
                                                <?php foreach ($actionStatuses as $option): ?>
                                                    <option value="<?= e($option) ?>"
                                                        <?= $actionStatus === $option ? 'selected' : '' ?>>
                                                        <?= e($option) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <div class="field">
                                            <label>Remarks</label>
                                            <textarea name="remarks"><?= e($action['Remarks'] ?? '') ?></textarea>
                                        </div>

                                        <div class="field full">
                                            <button class="button gold" type="submit"
                                                name="save_action" value="1">
                                                Save Changes
                                            </button>

                                            <button class="button soft" type="button"
                                                onclick="toggleEdit('editAction<?= $id ?>')">
                                                Cancel
                                            </button>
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

    <footer class="footer">
        Incident Reporting &amp; Safety Management System
        &copy; <?= date('Y') ?>
    </footer>

</main>
</div>

<script>
const actionStatusLabels = <?= $statusLabelsJson ?>;
const actionStatusValues = <?= $statusValuesJson ?>;
const staffLabels = <?= $staffLabelsJson ?>;
const staffValues = <?= $staffValuesJson ?>;

if (typeof Chart !== 'undefined') {
    Chart.defaults.font.family = "'Segoe UI', Arial, sans-serif";
    Chart.defaults.color = '#78839a';

    new Chart(document.getElementById('actionStatusChart'), {
        type: 'doughnut',
        data: {
            labels: actionStatusLabels,
            datasets: [{
                data: actionStatusValues,
                backgroundColor: ['#e0ae48', '#5478d4', '#20a179'],
                borderColor: '#ffffff',
                borderWidth: 4,
                hoverOffset: 8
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
                        padding: 18,
                        boxWidth: 9,
                        font: { size: 11 }
                    }
                },
                tooltip: {
                    backgroundColor: '#172554',
                    padding: 12
                }
            }
        }
    });

    // Display assigned workloads when there are staff/action records.
    if (staffLabels.length > 0) {
        const canvas = document.createElement('canvas');
        canvas.id = 'staffChart';

        const staffContainer = document.querySelector('.staff-list');

        if (staffContainer) {
            // Keep the detailed staff workload list; the chart is available
            // as an additional compact visual above it.
            const chartHolder = document.createElement('div');
            chartHolder.className = 'chart-area';
            chartHolder.style.height = '190px';
            chartHolder.appendChild(canvas);
            staffContainer.parentNode.insertBefore(
                chartHolder,
                staffContainer
            );

            new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: staffLabels,
                    datasets: [{
                        label: 'Assigned actions',
                        data: staffValues,
                        backgroundColor: '#5478d4',
                        borderRadius: 6,
                        borderSkipped: false
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false }
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            ticks: { precision: 0 },
                            grid: { color: '#edf0f6' },
                            border: { display: false }
                        },
                        y: {
                            grid: { display: false },
                            border: { display: false }
                        }
                    }
                }
            });
        }
    }
} else {
    document.querySelectorAll('.chart-area').forEach(function (area) {
        area.innerHTML =
            '<p style="text-align:center;color:#78839a;padding:30px 10px;">' +
            'Charts could not load. Check your internet connection and refresh.' +
            '</p>';
    });
}

function toggleForm(id) {
    const form = document.getElementById(id);

    if (!form) return;

    form.hidden = !form.hidden;

    if (!form.hidden) {
        form.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });
    }
}

function toggleEdit(id) {
    const row = document.getElementById(id);

    if (!row) return;

    row.hidden = !row.hidden;

    if (!row.hidden) {
        row.scrollIntoView({
            behavior: 'smooth',
            block: 'center'
        });
    }
}
</script>

</body>
</html>
