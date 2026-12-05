
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'database.php';

// Check whether the user is logged in
if (!isset($_SESSION['UserID'])) {
    header("Location: login.php");
    exit();
}

$userID = (int) $_SESSION['UserID'];

$firstName = $_SESSION['FirstName'] ?? 'User';
$lastName = $_SESSION['LastName'] ?? '';
$fullName = trim($firstName . ' ' . $lastName);

$message = "";
$messageType = "";

// Handle comment submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $incidentID = (int) ($_POST['IncidentID'] ?? 0);
    $commentText = trim($_POST['CommentText'] ?? '');

    if ($incidentID <= 0 || empty($commentText)) {
        $message = "Please select an incident and enter your comment.";
        $messageType = "error";

    } else {

        // Confirm that the incident exists
        $check = $conn->prepare(
            "SELECT IncidentID FROM Incidents WHERE IncidentID = ?"
        );

        $check->bind_param("i", $incidentID);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows === 0) {
            $message = "The selected incident does not exist.";
            $messageType = "error";

        } else {

            // Save comment
            $stmt = $conn->prepare(
                "INSERT INTO incidentcomments
                (IncidentID, UserID, CommentText)
                VALUES (?, ?, ?)"
            );

            $stmt->bind_param(
                "iis",
                $incidentID,
                $userID,
                $commentText
            );

            if ($stmt->execute()) {
                header("Location: comments.php?incident_id=" . $incidentID . "&success=1");
                exit();
            } else {
                $message = "Failed to submit comment: " . $stmt->error;
                $messageType = "error";
            }

            $stmt->close();
        }

        $check->close();
    }
}

// Display success message
if (isset($_GET['success'])) {
    $message = "Your comment has been submitted successfully!";
    $messageType = "success";
}

// Get all incidents
$incidents = $conn->query(
    "SELECT IncidentID, Description, Location
     FROM Incidents
     ORDER BY IncidentID DESC"
);

$selectedIncident = isset($_GET['incident_id'])
    ? (int) $_GET['incident_id']
    : 0;

// Function to safely display text
function clean($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Incident Comments | Incident Reporting System</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f1f4f9;
    color: #263445;
}

header {
    background: linear-gradient(120deg, #102a43, #176b87);
    color: white;
    padding: 25px 35px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

header h1 {
    font-size: 25px;
    margin-bottom: 7px;
}

header p {
    color: #d7edf5;
    font-size: 14px;
}

.header-right {
    text-align: right;
}

.header-right a {
    color: white;
    text-decoration: none;
    background: #e0a526;
    padding: 11px 17px;
    border-radius: 7px;
    display: inline-block;
    margin-top: 8px;
}

.container {
    width: 92%;
    max-width: 1150px;
    margin: 35px auto;
}

.welcome {
    margin-bottom: 25px;
}

.welcome h2 {
    color: #102a43;
    margin-bottom: 8px;
}

.welcome p {
    color: #718096;
}

.message {
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
    font-weight: bold;
}

.success {
    background: #d9f7e5;
    color: #176b3a;
}

.error {
    background: #ffe0e0;
    color: #a12626;
}

.grid {
    display: grid;
    grid-template-columns: 1fr 1.3fr;
    gap: 25px;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 13px;
    box-shadow: 0 4px 18px rgba(0,0,0,0.06);
    margin-bottom: 25px;
}

.card h3 {
    color: #176b87;
    margin-bottom: 20px;
    font-size: 19px;
}

label {
    display: block;
    font-weight: bold;
    margin-bottom: 9px;
    margin-top: 15px;
}

select, textarea {
    width: 100%;
    padding: 13px;
    border: 1px solid #ccd5df;
    border-radius: 7px;
    font-size: 14px;
    outline: none;
    font-family: Arial;
}

select:focus, textarea:focus {
    border-color: #176b87;
}

textarea {
    min-height: 145px;
    resize: vertical;
}

button {
    width: 100%;
    padding: 14px;
    margin-top: 20px;
    background: #176b87;
    color: white;
    border: none;
    border-radius: 7px;
    font-size: 15px;
    font-weight: bold;
    cursor: pointer;
}

button:hover {
    background: #102a43;
}

.comment {
    border-left: 4px solid #176b87;
    background: #f7fafc;
    padding: 17px;
    margin-bottom: 15px;
    border-radius: 6px;
}

.comment h4 {
    color: #176b87;
    margin-bottom: 8px;
}

.comment p {
    line-height: 1.6;
    margin-bottom: 9px;
    overflow-wrap: anywhere;
}

.comment small {
    color: #718096;
}

.empty {
    color: #718096;
    padding: 20px;
    text-align: center;
}

footer {
    text-align: center;
    padding: 25px;
    color: #718096;
    font-size: 13px;
}

@media(max-width: 750px) {
    .grid {
        grid-template-columns: 1fr;
    }

    header {
        padding: 20px;
    }

    .header-right {
        text-align: left;
    }
}

</style>
</head>

<body>

<header>

    <div>
        <h1>Incident Reporting System</h1>
        <p>Incident Communication and Comment Management</p>
    </div>

    <div class="header-right">
        <span>Welcome, <?php echo clean($fullName); ?></span>
        <br>
        <a href="administrator.php">Back to Dashboard</a>
    </div>

</header>

<div class="container">

    <div class="welcome">
        <h2>Incident Comments</h2>
        <p>Share information, provide updates and communicate about reported incidents.</p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo $messageType; ?>">
            <?php echo clean($message); ?>
        </div>
    <?php endif; ?>

    <div class="grid">

        <!-- ADD COMMENT SECTION -->

        <div class="card">

            <h3>Write a Comment</h3>

            <form method="POST" action="comments.php">

                <label>Select Incident</label>

                <select name="IncidentID" required>

                    <option value="">-- Choose an Incident --</option>

                    <?php if ($incidents): ?>

                        <?php while ($incident = $incidents->fetch_assoc()): ?>

                            <option
                                value="<?php echo (int)$incident['IncidentID']; ?>"
                                <?php echo ($selectedIncident === (int)$incident['IncidentID']) ? 'selected' : ''; ?>>

                                Incident #<?php echo (int)$incident['IncidentID']; ?>
                                - <?php echo clean($incident['Location']); ?>

                            </option>

                        <?php endwhile; ?>

                    <?php endif; ?>

                </select>

                <label>Your Comment</label>

                <textarea
                    name="CommentText"
                    placeholder="Write your comment or provide an update about this incident..."
                    required></textarea>

                <button type="submit">
                    Submit Comment
                </button>

            </form>

        </div>


        <!-- VIEW COMMENTS SECTION -->

        <div class="card">

            <h3>Previous Comments</h3>

            <form method="GET" action="comments.php">

                <label>Choose Incident to View Comments</label>

                <select name="incident_id" onchange="this.form.submit()">

                    <option value="">-- Select an Incident --</option>

                    <?php
                    $incidentOptions = $conn->query(
                        "SELECT IncidentID, Location
                         FROM Incidents
                         ORDER BY IncidentID DESC"
                    );

                    if ($incidentOptions):
                        while ($option = $incidentOptions->fetch_assoc()):
                    ?>

                        <option
                            value="<?php echo (int)$option['IncidentID']; ?>"
                            <?php echo ($selectedIncident === (int)$option['IncidentID']) ? 'selected' : ''; ?>>

                            Incident #<?php echo (int)$option['IncidentID']; ?>
                            - <?php echo clean($option['Location']); ?>

                        </option>

                    <?php
                        endwhile;
                    endif;
                    ?>

                </select>

            </form>

            <hr style="margin: 20px 0; border: 0; border-top: 1px solid #eee;">

            <?php

            if ($selectedIncident > 0) {

                $stmt = $conn->prepare(
                    "SELECT c.CommentText,
                            c.CommentDateTime,
                            u.FirstName,
                            u.LastName
                     FROM incidentcomments c
                     LEFT JOIN Users u ON c.UserID = u.UserID
                     WHERE c.IncidentID = ?
                     ORDER BY c.CommentDateTime DESC"
                );

                $stmt->bind_param("i", $selectedIncident);
                $stmt->execute();

                $comments = $stmt->get_result();

                if ($comments->num_rows > 0):

                    while ($comment = $comments->fetch_assoc()):

                        $commenter = trim(
                            ($comment['FirstName'] ?? '') . ' ' .
                            ($comment['LastName'] ?? '')
                        );

                        if ($commenter === '') {
                            $commenter = "Unknown User";
                        }

            ?>

                <div class="comment">

                    <h4><?php echo clean($commenter); ?></h4>

                    <p><?php echo nl2br(clean($comment['CommentText'])); ?></p>

                    <small>
                        Posted on:
                        <?php echo clean($comment['CommentDateTime']); ?>
                    </small>

                </div>

            <?php

                    endwhile;

                else:

                    echo '<div class="empty">No comments have been added to this incident yet.</div>';

                endif;

                $stmt->close();

            } else {

                echo '<div class="empty">Select an incident above to view its comments.</div>';

            }

            ?>

        </div>

    </div>

</div>

<footer>
    Incident Reporting System &copy; <?php echo date("Y"); ?>
    <br>
    Promoting Safety, Communication and Accountability
</footer>

</body>
</html>
