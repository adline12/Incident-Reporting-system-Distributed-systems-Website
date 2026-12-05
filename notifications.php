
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

function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* Protect notification actions from forged form submissions */
if (empty($_SESSION['notification_csrf'])) {
    $_SESSION['notification_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['notification_csrf'];
$message = '';
$messageType = 'success';

if (isset($_GET['saved'])) {
    $message = 'Notification sent successfully.';
}

if (isset($_GET['updated'])) {
    $message = 'Notification status updated successfully.';
}

/* SEND A NEW NOTIFICATION */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['send_notification'])
) {
    $postedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $postedToken)) {
        $message = 'Your session has expired. Refresh the page and try again.';
        $messageType = 'error';
    } else {
        $incidentID = filter_var(
            $_POST['incident_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $userID = filter_var(
            $_POST['user_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $notificationMessage = trim(
            $_POST['notification_message'] ?? ''
        );

        if (
            !$incidentID ||
            !$userID ||
            $notificationMessage === '' ||
            mb_strlen($notificationMessage) > 5000
        ) {
            $message = 'Please select an incident and recipient and enter a message of no more than 5,000 characters.';
            $messageType = 'error';
        } else {
            $stmt = $conn->prepare(
                "INSERT INTO IncidentNotifications
                    (IncidentID, UserID, NotificationMessage, NotificationStatus)
                 VALUES (?, ?, ?, 'Unread')"
            );

            if (!$stmt) {
                $message = 'Could not prepare the notification: ' . $conn->error;
                $messageType = 'error';
            } else {
                $stmt->bind_param(
                    "iis",
                    $incidentID,
                    $userID,
                    $notificationMessage
                );

                if ($stmt->execute()) {
                    $stmt->close();
                    header("Location: notifications.php?saved=1");
                    exit();
                } else {
                    $message = 'Could not send notification: ' . $stmt->error;
                    $messageType = 'error';
                    $stmt->close();
                }
            }
        }
    }
}

/* MARK A NOTIFICATION AS READ OR UNREAD */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['change_status'])
) {
    $postedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $postedToken)) {
        $message = 'Your session has expired. Refresh the page and try again.';
        $messageType = 'error';
    } else {
        $notificationID = filter_var(
            $_POST['notification_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $newStatus = $_POST['new_status'] ?? '';

        if (
            !$notificationID ||
            !in_array($newStatus, ['Read', 'Unread'], true)
        ) {
            $message = 'Invalid notification or status.';
            $messageType = 'error';
        } else {
            $stmt = $conn->prepare(
                "UPDATE IncidentNotifications
                 SET NotificationStatus = ?
                 WHERE NotificationID = ?"
            );

            if (!$stmt) {
                $message = 'Could not prepare the status update: ' . $conn->error;
                $messageType = 'error';
            } else {
                $stmt->bind_param(
                    "si",
                    $newStatus,
                    $notificationID
                );

                if ($stmt->execute()) {
                    $stmt->close();
                    header("Location: notifications.php?updated=1");
                    exit();
                } else {
                    $message = 'Could not update notification: ' . $stmt->error;
                    $messageType = 'error';
                    $stmt->close();
                }
            }
        }
    }
}

/* LOAD USERS FOR THE RECIPIENT DROPDOWN */
$userResult = $conn->query(
    "SELECT UserID, FirstName, LastName, Username, Role
     FROM Users
     ORDER BY FirstName, LastName"
);

if (!$userResult) {
    die('Could not load users: ' . h($conn->error));
}

$users = [];

while ($row = $userResult->fetch_assoc()) {
    $users[] = $row;
}

/* LOAD INCIDENTS FOR THE NOTIFICATION FORM */
$incidentResult = $conn->query(
    "SELECT
        i.IncidentID,
        i.IncidentDescription,
        i.Status,
        l.LocationName,
        t.IncidentTypeName
     FROM Incidents i
     LEFT JOIN IncidentLocations l
        ON i.LocationID = l.LocationID
     LEFT JOIN IncidentTypes t
        ON i.IncidentTypeID = t.IncidentTypeID
     ORDER BY i.IncidentID DESC"
);

if (!$incidentResult) {
    die('Could not load incidents: ' . h($conn->error));
}

$incidents = [];

while ($row = $incidentResult->fetch_assoc()) {
    $incidents[] = $row;
}

/* LOAD ALL NOTIFICATIONS WITH THEIR RECIPIENT AND INCIDENT */
$sql = "SELECT
            n.NotificationID,
            n.IncidentID,
            n.UserID,
            n.NotificationDateTime,
            n.NotificationMessage,
            n.NotificationStatus,
            u.FirstName,
            u.LastName,
            u.Username,
            u.Role,
            i.IncidentDescription,
            l.LocationName,
            t.IncidentTypeName
        FROM IncidentNotifications n
        LEFT JOIN Users u
            ON n.UserID = u.UserID
        LEFT JOIN Incidents i
            ON n.IncidentID = i.IncidentID
        LEFT JOIN IncidentLocations l
            ON i.LocationID = l.LocationID
        LEFT JOIN IncidentTypes t
            ON i.IncidentTypeID = t.IncidentTypeID
        ORDER BY n.NotificationDateTime DESC, n.NotificationID DESC";

$result = $conn->query($sql);

if (!$result) {
    die('Could not load notifications: ' . h($conn->error));
}

$allNotifications = [];

while ($row = $result->fetch_assoc()) {
    $allNotifications[] = $row;
}

/* SUMMARY STATISTICS */
$totalNotifications = count($allNotifications);
$unreadCount = 0;
$readCount = 0;
$recipientIDs = [];

foreach ($allNotifications as $notification) {
    if ($notification['NotificationStatus'] === 'Unread') {
        $unreadCount++;
    } elseif ($notification['NotificationStatus'] === 'Read') {
        $readCount++;
    }

    $recipientIDs[(int)$notification['UserID']] = true;
}

$uniqueRecipients = count($recipientIDs);

/* SEARCH AND FILTER */
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

if (!in_array($statusFilter, ['Read', 'Unread'], true)) {
    $statusFilter = '';
}

$filteredNotifications = [];

foreach ($allNotifications as $notification) {
    if (
        $statusFilter !== '' &&
        $notification['NotificationStatus'] !== $statusFilter
    ) {
        continue;
    }

    $searchableText = implode(' ', [
        $notification['NotificationID'] ?? '',
        $notification['IncidentID'] ?? '',
        $notification['FirstName'] ?? '',
        $notification['LastName'] ?? '',
        $notification['Username'] ?? '',
        $notification['Role'] ?? '',
        $notification['NotificationMessage'] ?? '',
        $notification['IncidentTypeName'] ?? '',
        $notification['LocationName'] ?? '',
        $notification['IncidentDescription'] ?? '',
        $notification['NotificationStatus'] ?? ''
    ]);

    if (
        $search !== '' &&
        stripos($searchableText, $search) === false
    ) {
        continue;
    }

    $filteredNotifications[] = $notification;
}

/* EXPORT THE FILTERED NOTIFICATION REGISTER AS CSV */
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
        'Content-Disposition: attachment; filename="notifications_' .
        date('Y-m-d') . '.csv"'
    );

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Notification ID',
        'Date and Time',
        'Recipient',
        'Role',
        'Incident ID',
        'Location',
        'Incident Type',
        'Notification Message',
        'Status'
    ]);

    foreach ($filteredNotifications as $notification) {
        fputcsv($output, [
            safeCsv($notification['NotificationID']),
            safeCsv($notification['NotificationDateTime']),
            safeCsv(
                trim(
                    ($notification['FirstName'] ?? '') . ' ' .
                    ($notification['LastName'] ?? '')
                )
            ),
            safeCsv($notification['Role'] ?? ''),
            safeCsv($notification['IncidentID']),
            safeCsv($notification['LocationName'] ?? ''),
            safeCsv($notification['IncidentTypeName'] ?? ''),
            safeCsv($notification['NotificationMessage']),
            safeCsv($notification['NotificationStatus'])
        ]);
    }

    fclose($output);
    exit();
}

$exportParams = $_GET;
unset($exportParams['export']);
$exportParams['export'] = 'csv';

$exportUrl = 'notifications.php?' . http_build_query($exportParams);

$statusLabelsJson = json_encode(
    ['Unread', 'Read'],
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);

$statusValuesJson = json_encode(
    [$unreadCount, $readCount],
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Notification Centre | Incident Reporting System</title>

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

.sidebar a:hover { background: rgba(255,255,255,.12); }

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
    gap: 12px;
    flex-wrap: wrap;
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
    width: 250px;
    height: 250px;
    right: 4%;
    top: -140px;
    border: 35px solid rgba(255,255,255,.07);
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
    max-width: 760px;
    font-size: 13px;
    line-height: 1.7;
}

.hero-actions {
    position: relative;
    z-index: 2;
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 22px;
}

.button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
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
}

.button:hover { filter: brightness(.97); }

.primary { background: var(--navy); color: white; }
.gold { background: #edc783; color: #43351d; }
.white { background: white; color: var(--navy); }
.soft { background: #edf1fb; color: var(--navy); }

.section-heading { margin: 27px 0 14px; }
.kicker {
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 1.4px;
    color: #7a88a5;
    margin-bottom: 6px;
}

.section-heading h2 {
    margin: 0;
    color: var(--navy);
    font-size: 17px;
}

.section-heading p {
    margin: 6px 0 0;
    color: var(--muted);
    font-size: 12px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
}

.card, .panel {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    box-shadow: 0 4px 14px rgba(29,48,91,.035);
}

.card {
    padding: 19px;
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
    width: 38px;
    height: 38px;
    border-radius: 11px;
    flex-shrink: 0;
    color: var(--accent, #4058a0);
    background: var(--tint, #edf1ff);
    font-size: 18px;
}

.card-value {
    font-size: 31px;
    color: var(--navy);
    font-weight: 850;
    margin: 13px 0 5px;
}

.card-note { font-size: 10px; color: var(--muted); }

.panel {
    min-width: 0;
    margin-bottom: 18px;
    overflow: hidden;
}

.panel-heading { padding: 21px 22px 12px; }

.panel-heading h3 {
    margin: 0 0 7px;
    font-size: 15px;
    color: var(--navy);
}

.panel-heading p {
    margin: 0;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.5;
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

.chart-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
    gap: 17px;
}

.chart-area {
    height: 235px;
    position: relative;
    padding: 12px 18px 20px;
}

.chart-caption {
    padding: 0 22px 19px;
    color: var(--muted);
    font-size: 11px;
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
    font-size: 11px;
    font-weight: 750;
    color: #58647c;
}

input, select, textarea {
    width: 100%;
    min-width: 0;
    padding: 11px 12px;
    border: 1px solid #dce2ee;
    border-radius: 9px;
    font: inherit;
    font-size: 12px;
    color: #263247;
    background: white;
}

textarea { resize: vertical; min-height: 90px; }

.full { grid-column: 1 / -1; }

.filters {
    display: grid;
    grid-template-columns: minmax(170px, 1fr) minmax(140px, .7fr) auto auto;
    gap: 12px;
    align-items: end;
    padding: 17px 22px 21px;
}

.table-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 15px 22px;
}

.table-toolbar p { margin: 0; font-size: 11px; color: var(--muted); }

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

.notification-id { color: var(--navy); font-weight: 850; }
.notification-message { min-width: 230px; max-width: 330px; overflow-wrap: anywhere; }

.read-status, .unread-status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
}

.read-status { background: #e0f5e9; color: #16724d; }
.unread-status { background: #fff0ce; color: #895b08; }

.inline-form { display: inline; }

.empty {
    text-align: center;
    padding: 42px 20px;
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

@media(max-width: 1100px) {
    .cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .chart-grid { grid-template-columns: 1fr; }
    .filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media(max-width: 650px) {
    .sidebar { position: static; width: 100%; }
    .main { margin-left: 0; }
    .content { padding: 14px; }
    .cards { gap: 10px; }
    .card { padding: 13px; }
    .card-value { font-size: 26px; }
    .filters, .form-grid { grid-template-columns: 1fr; }
    .full { grid-column: auto; }
    .hero { padding: 23px; }
}

@media print {
    @page { size: landscape; margin: 12mm; }

    body {
        background: white;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .sidebar, .topbar, .hero-actions, .filters,
    .toolbar-actions, .no-print, .footer {
        display: none !important;
    }

    .main { margin: 0; }
    .content { max-width: none; padding: 0; }

    .hero {
        background: white;
        color: var(--navy);
        border: 1px solid #ddd;
        box-shadow: none;
    }

    .hero p, .eyebrow { color: #333; }
    .card, .panel { box-shadow: none; break-inside: avoid; }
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
    <a href="corrective_actions.php"><span class="nav-icon">✓</span> Corrective Actions</a>
    <a href="notifications.php" class="active"><span class="nav-icon">♧</span> Notifications</a>

    <div class="nav-label">Account</div>
    <a href="logout.php"><span class="nav-icon">⇥</span> Logout</a>
</aside>

<div class="main">
<header class="topbar">
    <span>Workspace &nbsp;›&nbsp; <strong>Incident Notifications</strong></span>
    <span class="user-chip">◉ &nbsp; <?= h($fullName) ?></span>
</header>

<main class="content">
    <section class="hero">
        <div class="eyebrow">Communication &amp; follow-up · Live database records</div>
        <h1>Incident Notifications Centre</h1>
        <p>
            Keep the right people informed. Send incident-related messages,
            track unread notifications, and manage notification records in one place.
        </p>

        <div class="hero-actions">
            <button class="button gold" type="button"
                onclick="toggleForm('newNotificationForm')">
                + Create Notification
            </button>
            <a class="button white" href="<?= h($exportUrl) ?>">
                ↓ Export CSV
            </a>
            <button class="button white" type="button" onclick="window.print()">
                ⎙ Print Register
            </button>
        </div>
    </section>

    <?php if ($message !== ''): ?>
        <div class="notice <?= h($messageType) ?>">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <div class="section-heading">
        <div>
            <div class="kicker">Communication overview</div>
            <h2>Notification performance</h2>
            <p>Monitor notification volume, read status, and audience reach.</p>
        </div>
    </div>

    <section class="cards">
        <div class="card" style="--accent:#4058a0;--tint:#edf1ff;">
            <div class="card-top">
                <span class="card-title">TOTAL NOTIFICATIONS</span>
                <span class="card-icon">♧</span>
            </div>
            <div class="card-value"><?= $totalNotifications ?></div>
            <div class="card-note">All saved notification records</div>
        </div>

        <div class="card" style="--accent:#d39a29;--tint:#fff4dc;">
            <div class="card-top">
                <span class="card-title">UNREAD</span>
                <span class="card-icon">●</span>
            </div>
            <div class="card-value"><?= $unreadCount ?></div>
            <div class="card-note">Notifications awaiting attention</div>
        </div>

        <div class="card" style="--accent:#178466;--tint:#ddf7ed;">
            <div class="card-top">
                <span class="card-title">READ</span>
                <span class="card-icon">✓</span>
            </div>
            <div class="card-value"><?= $readCount ?></div>
            <div class="card-note">Notifications marked as read</div>
        </div>

        <div class="card" style="--accent:#8656bd;--tint:#f1e8ff;">
            <div class="card-top">
                <span class="card-title">UNIQUE RECIPIENTS</span>
                <span class="card-icon">♙</span>
            </div>
            <div class="card-value"><?= $uniqueRecipients ?></div>
            <div class="card-note">Users with notifications recorded</div>
        </div>
    </section>

    <div class="section-heading">
        <div>
            <div class="kicker">Delivery overview</div>
            <h2>Read and unread distribution</h2>
            <p>A live breakdown of notification status from your database.</p>
        </div>
    </div>

    <section class="chart-grid">
        <div class="panel">
            <div class="panel-heading">
                <h3>Notification Status</h3>
                <p>Compare notifications marked Read with those still Unread.</p>
            </div>

            <div class="chart-area">
                <canvas id="notificationStatusChart"></canvas>
            </div>
            <div class="chart-caption">
                These figures show saved read-status records; they do not confirm that an email or push alert was delivered.
            </div>
        </div>

        <div class="panel">
            <div class="panel-heading">
                <h3>Quick Actions</h3>
                <p>Use these shortcuts to manage notification records.</p>
            </div>

            <div style="padding:12px 22px 23px;display:grid;gap:12px;">
                <button class="button primary" type="button"
                    onclick="toggleForm('newNotificationForm')">
                    + Send a Notification
                </button>

                <a class="button soft" href="incidents.php">
                    Open Incident Management
                </a>

                <a class="button soft" href="investigations.php">
                    Open Investigations
                </a>

                <a class="button soft" href="reports.php">
                    Open Reports &amp; Analytics
                </a>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <h3>Create a New Notification</h3>
            <p>Link your message to an incident and choose the user who should receive it.</p>
        </div>

        <div style="padding:14px 22px 18px;">
            <?php if (count($incidents) === 0): ?>
                <p>No incidents are available. Report an incident before creating a linked notification.</p>
            <?php elseif (count($users) === 0): ?>
                <p>No users are available to receive notifications.</p>
            <?php else: ?>
                <button class="button gold" type="button"
                    onclick="toggleForm('newNotificationForm')">
                    + Open Notification Form
                </button>
            <?php endif; ?>
        </div>

        <form id="newNotificationForm" class="form-grid"
              method="POST" action="notifications.php" hidden>

            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">

            <div class="field">
                <label for="incident_id">Related incident *</label>
                <select id="incident_id" name="incident_id" required>
                    <option value="">Select an incident</option>
                    <?php foreach ($incidents as $incident): ?>
                        <option value="<?= (int)$incident['IncidentID'] ?>">
                            <?= h(
                                '#' . $incident['IncidentID'] . ' — ' .
                                ($incident['IncidentTypeName'] ?? 'Incident') . ' — ' .
                                ($incident['LocationName'] ?? 'Unknown location')
                            ) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="user_id">Notification recipient *</label>
                <select id="user_id" name="user_id" required>
                    <option value="">Select a user</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= (int)$user['UserID'] ?>">
                            <?= h(
                                $user['FirstName'] . ' ' .
                                $user['LastName'] . ' — ' .
                                $user['Role']
                            ) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field full">
                <label for="notification_message">Notification message *</label>
                <textarea id="notification_message"
                    name="notification_message"
                    maxlength="5000"
                    required
                    placeholder="Example: Please review incident #1 recorded at the Computer Laboratory and follow up with the relevant department."></textarea>
                <small style="color:#78839a;">
                    Maximum 5,000 characters. The notification will be saved as Unread.
                </small>
            </div>

            <div class="field full">
                <button class="button primary" type="submit"
                    name="send_notification" value="1">
                    Send &amp; Save Notification
                </button>

                <button class="button soft" type="button"
                    onclick="toggleForm('newNotificationForm')">
                    Cancel
                </button>
            </div>
        </form>
    </section>

    <div class="section-heading">
        <div>
            <div class="kicker">Notification register</div>
            <h2>All Notification Records</h2>
            <p>Search recipients, incident references, message content, and read status.</p>
        </div>
    </div>

    <section class="panel">
        <form class="filters" method="GET" action="notifications.php">
            <div class="field">
                <label for="search">Search notifications</label>
                <input type="search" id="search" name="search"
                    placeholder="Message, recipient, incident..."
                    value="<?= h($search) ?>">
            </div>

            <div class="field">
                <label for="status">Read status</label>
                <select id="status" name="status">
                    <option value="">All statuses</option>
                    <option value="Unread" <?= $statusFilter === 'Unread' ? 'selected' : '' ?>>
                        Unread
                    </option>
                    <option value="Read" <?= $statusFilter === 'Read' ? 'selected' : '' ?>>
                        Read
                    </option>
                </select>
            </div>

            <button class="button primary" type="submit">Apply Filters</button>
            <a class="button soft" href="notifications.php">Reset</a>
        </form>

        <div class="table-toolbar">
            <p>
                Showing <strong><?= count($filteredNotifications) ?></strong>
                of <strong><?= $totalNotifications ?></strong> notification records.
            </p>

            <a class="button soft" href="<?= h($exportUrl) ?>">↓ Export Filtered CSV</a>
        </div>

        <?php if (count($filteredNotifications) === 0): ?>
            <div class="empty">
                <div class="empty-icon">♧</div>
                <h3>No notification records found</h3>
                <p>Create a notification above, or try different search terms.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Notification</th>
                            <th>Date &amp; Time</th>
                            <th>Recipient</th>
                            <th>Incident</th>
                            <th>Message</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php foreach ($filteredNotifications as $notification): ?>
                        <?php
                        $isRead = $notification['NotificationStatus'] === 'Read';
                        ?>
                        <tr>
                            <td>
                                <strong class="notification-id">
                                    #<?= (int)$notification['NotificationID'] ?>
                                </strong>
                            </td>

                            <td>
                                <?= h($notification['NotificationDateTime']) ?>
                            </td>

                            <td>
                                <strong>
                                    <?= h(
                                        trim(
                                            ($notification['FirstName'] ?? '') . ' ' .
                                            ($notification['LastName'] ?? '')
                                        ) ?: 'Unknown user'
                                    ) ?>
                                </strong>
                                <br>
                                <small><?= h($notification['Role'] ?? '') ?></small>
                            </td>

                            <td>
                                <strong>#<?= (int)$notification['IncidentID'] ?></strong>
                                <br>
                                <small><?= h($notification['IncidentTypeName'] ?? 'Incident') ?></small>
                                <br>
                                <small><?= h($notification['LocationName'] ?? 'Unknown location') ?></small>
                            </td>

                            <td class="notification-message">
                                <?= nl2br(h($notification['NotificationMessage'])) ?>
                            </td>

                            <td>
                                <span class="<?= $isRead ? 'read-status' : 'unread-status' ?>">
                                    <?= $isRead ? '✓ READ' : '● UNREAD' ?>
                                </span>
                            </td>

                            <td>
                                <form method="POST" action="notifications.php" class="inline-form">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="notification_id"
                                        value="<?= (int)$notification['NotificationID'] ?>">

                                    <button class="button <?= $isRead ? 'soft' : 'primary' ?>"
                                        type="submit"
                                        name="change_status"
                                        value="1">

                                        <input type="hidden" name="new_status"
                                            value="<?= $isRead ? 'Unread' : 'Read' ?>">

                                        <?= $isRead ? 'Mark Unread' : 'Mark Read' ?>
                                    </button>
                                </form>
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
const notificationLabels = <?= $statusLabelsJson ?>;
const notificationValues = <?= $statusValuesJson ?>;

if (typeof Chart !== 'undefined') {
    new Chart(document.getElementById('notificationStatusChart'), {
        type: 'doughnut',
        data: {
            labels: notificationLabels,
            datasets: [{
                data: notificationValues,
                backgroundColor: ['#e0ae48', '#20a179'],
                borderColor: '#ffffff',
                borderWidth: 4,
                hoverOffset: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '67%',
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
} else {
    document.getElementById('notificationStatusChart').parentElement.innerHTML =
        '<p style="text-align:center;color:#78839a;padding:40px 10px;">' +
        'Chart library unavailable. Check the internet connection and refresh.' +
        '</p>';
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
</script>

</body>
</html>
