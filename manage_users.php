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


/* =========================================================
   VARIABLES
========================================================= */

$message = "";
$error = "";

$editUser = null;


/* =========================================================
   DELETE USER
========================================================= */

if (isset($_GET['delete'])) {

    $deleteID = intval($_GET['delete']);

    // Prevent administrator from deleting their own account
    if ($deleteID == $_SESSION['UserID']) {

        $error = "You cannot delete your own administrator account.";

    } else {

        $stmt = $conn->prepare(
            "DELETE FROM Users WHERE UserID = ?"
        );

        $stmt->bind_param("i", $deleteID);

        if ($stmt->execute()) {
            $message = "User deleted successfully.";
        } else {
            $error = "Unable to delete this user. The user may be linked to other records.";
        }

        $stmt->close();
    }
}


/* =========================================================
   ADD USER
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['action'])
    && $_POST['action'] === 'add') {

    $firstName = trim($_POST['FirstName']);
    $lastName = trim($_POST['LastName']);
    $username = trim($_POST['Username']);
    $email = trim($_POST['Email']);
    $password = $_POST['Password'];
    $role = $_POST['Role'];
    $contact = trim($_POST['ContactInformation']);

    if (
        empty($firstName) ||
        empty($lastName) ||
        empty($username) ||
        empty($email) ||
        empty($password) ||
        empty($role)
    ) {

        $error = "Please fill in all required fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } else {

        // Check username/email
        $check = $conn->prepare(
            "SELECT UserID
             FROM Users
             WHERE Username = ? OR Email = ?
             LIMIT 1"
        );

        $check->bind_param("ss", $username, $email);
        $check->execute();

        $existing = $check->get_result();

        if ($existing->num_rows > 0) {

            $error = "Username or email already exists.";

        } else {

            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt = $conn->prepare(
                "INSERT INTO Users
                (FirstName, LastName, Username, Email, Password, Role, ContactInformation)
                VALUES (?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "sssssss",
                $firstName,
                $lastName,
                $username,
                $email,
                $hashedPassword,
                $role,
                $contact
            );

            if ($stmt->execute()) {
                $message = "User added successfully.";
            } else {
                $error = "Unable to add user.";
            }

            $stmt->close();
        }

        $check->close();
    }
}


/* =========================================================
   UPDATE USER
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['action'])
    && $_POST['action'] === 'update') {

    $userID = intval($_POST['UserID']);

    $firstName = trim($_POST['FirstName']);
    $lastName = trim($_POST['LastName']);
    $username = trim($_POST['Username']);
    $email = trim($_POST['Email']);
    $role = $_POST['Role'];
    $contact = trim($_POST['ContactInformation']);
    $password = $_POST['Password'];

    if (
        empty($firstName) ||
        empty($lastName) ||
        empty($username) ||
        empty($email) ||
        empty($role)
    ) {

        $error = "Please fill in all required fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } else {

        // Check username/email belonging to another user
        $check = $conn->prepare(
            "SELECT UserID
             FROM Users
             WHERE (Username = ? OR Email = ?)
             AND UserID != ?
             LIMIT 1"
        );

        $check->bind_param(
            "ssi",
            $username,
            $email,
            $userID
        );

        $check->execute();

        $existing = $check->get_result();

        if ($existing->num_rows > 0) {

            $error = "Username or email is already being used.";

        } else {

            if (!empty($password)) {

                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $conn->prepare(
                    "UPDATE Users
                     SET FirstName = ?,
                         LastName = ?,
                         Username = ?,
                         Email = ?,
                         Password = ?,
                         Role = ?,
                         ContactInformation = ?
                     WHERE UserID = ?"
                );

                $stmt->bind_param(
                    "sssssssi",
                    $firstName,
                    $lastName,
                    $username,
                    $email,
                    $hashedPassword,
                    $role,
                    $contact,
                    $userID
                );

            } else {

                $stmt = $conn->prepare(
                    "UPDATE Users
                     SET FirstName = ?,
                         LastName = ?,
                         Username = ?,
                         Email = ?,
                         Role = ?,
                         ContactInformation = ?
                     WHERE UserID = ?"
                );

                $stmt->bind_param(
                    "ssssssi",
                    $firstName,
                    $lastName,
                    $username,
                    $email,
                    $role,
                    $contact,
                    $userID
                );
            }

            if ($stmt->execute()) {
                $message = "User updated successfully.";
            } else {
                $error = "Unable to update user.";
            }

            $stmt->close();
        }

        $check->close();
    }
}


/* =========================================================
   LOAD USER FOR EDITING
========================================================= */

if (isset($_GET['edit'])) {

    $editID = intval($_GET['edit']);

    $stmt = $conn->prepare(
        "SELECT UserID, FirstName, LastName, Username,
                Email, Role, ContactInformation
         FROM Users
         WHERE UserID = ?
         LIMIT 1"
    );

    $stmt->bind_param("i", $editID);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $editUser = $result->fetch_assoc();
    }

    $stmt->close();
}


/* =========================================================
   SEARCH AND FILTER
========================================================= */

$search = trim($_GET['search'] ?? "");
$roleFilter = $_GET['role'] ?? "";


$sql = "
    SELECT UserID, FirstName, LastName, Username,
           Email, Role, ContactInformation
    FROM Users
    WHERE 1=1
";

$params = [];
$types = "";

if ($search !== "") {

    $sql .= "
        AND (
            FirstName LIKE ?
            OR LastName LIKE ?
            OR Username LIKE ?
            OR Email LIKE ?
            OR ContactInformation LIKE ?
        )
    ";

    $searchValue = "%" . $search . "%";

    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;

    $types .= "sssss";
}

if ($roleFilter !== "") {

    $sql .= " AND Role = ? ";

    $params[] = $roleFilter;
    $types .= "s";
}

$sql .= " ORDER BY UserID DESC";


$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$users = $stmt->get_result();


/* =========================================================
   USER COUNTS
========================================================= */

$totalUsers = 0;
$totalAdmins = 0;
$totalStudents = 0;
$totalInstructors = 0;
$totalStaff = 0;

$result = $conn->query(
    "SELECT Role, COUNT(*) AS total
     FROM Users
     GROUP BY Role"
);

if ($result) {

    while ($row = $result->fetch_assoc()) {

        $totalUsers += $row['total'];

        if ($row['Role'] === 'Administrator') {
            $totalAdmins = $row['total'];
        }

        if ($row['Role'] === 'Student') {
            $totalStudents = $row['total'];
        }

        if ($row['Role'] === 'Instructor') {
            $totalInstructors = $row['total'];
        }

        if ($row['Role'] === 'Staff') {
            $totalStaff = $row['total'];
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Manage Users | Incident Reporting System</title>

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


/* MESSAGE */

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


/* STATS */

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat {
    background: white;
    border: 1px solid #e8edf3;
    border-radius: 15px;
    padding: 20px;
    box-shadow: 0 4px 15px rgba(15,23,42,.04);
}

.stat-number {
    font-size: 27px;
    font-weight: bold;
    color: #092c4c;
}

.stat-label {
    font-size: 12px;
    color: #718096;
    margin-top: 5px;
}


/* TOOLBAR */

.toolbar {
    background: white;
    padding: 20px;
    border-radius: 15px;
    border: 1px solid #e8edf3;
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
}

.search-area {
    display: flex;
    gap: 10px;
    flex: 1;
}

input,
select {
    border: 1px solid #d7dee7;
    border-radius: 9px;
    padding: 11px 13px;
    font-family: inherit;
    outline: none;
    background: white;
}

input:focus,
select:focus {
    border-color: #0f8b8d;
}

.search-input {
    min-width: 250px;
    flex: 1;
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

.btn-warning {
    background: #f4b942;
    color: #092c4c;
}

.btn-danger {
    background: #dc3545;
    color: white;
}

.btn-light {
    background: #edf2f7;
    color: #374151;
}


/* TABLE */

.table-panel {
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
    padding: 14px 18px;
    border-top: 1px solid #edf0f4;
    font-size: 13px;
}

.user-name {
    font-weight: 600;
    color: #092c4c;
}

.role {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: bold;
}

.role-admin {
    background: #e7f1fb;
    color: #1769aa;
}

.role-student {
    background: #e8f7ef;
    color: #16804b;
}

.role-instructor {
    background: #fff2df;
    color: #b45309;
}

.role-staff {
    background: #f3e8ff;
    color: #7e22ce;
}

.actions {
    display: flex;
    gap: 6px;
}

.action-btn {
    padding: 7px 10px;
    font-size: 11px;
}


/* FORM PANEL */

.form-panel {
    background: white;
    border-radius: 15px;
    padding: 25px;
    border: 1px solid #e8edf3;
    margin-bottom: 20px;
}

.form-panel h2 {
    color: #092c4c;
    margin-bottom: 20px;
    font-size: 18px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.form-group label {
    font-size: 12px;
    font-weight: 600;
    color: #374151;
}

.form-group.full {
    grid-column: 1 / -1;
}

.form-buttons {
    margin-top: 20px;
    display: flex;
    gap: 10px;
}


/* FOOTER */

.footer {
    text-align: center;
    color: #9ca3af;
    font-size: 11px;
    padding: 25px;
}


/* RESPONSIVE */

@media(max-width:1000px) {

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

    .form-grid {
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


    <a href="administrator.php" class="nav-link">

        <div class="nav-icon">🏠</div>

        <span>Dashboard</span>

    </a>


    <a href="manage_users.php"
       class="nav-link active">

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

            <h1>Manage Users</h1>

            <p>Manage registered users and system roles</p>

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
                    <?php echo $totalUsers; ?>
                </div>

                <div class="stat-label">
                    Total Users
                </div>

            </div>


            <div class="stat">

                <div class="stat-number">
                    <?php echo $totalAdmins; ?>
                </div>

                <div class="stat-label">
                    Administrators
                </div>

            </div>


            <div class="stat">

                <div class="stat-number">
                    <?php echo $totalStudents; ?>
                </div>

                <div class="stat-label">
                    Students
                </div>

            </div>


            <div class="stat">

                <div class="stat-number">
                    <?php
                    echo $totalInstructors + $totalStaff;
                    ?>
                </div>

                <div class="stat-label">
                    Instructors & Staff
                </div>

            </div>

        </div>


        <!-- ADD / EDIT USER -->

        <div class="form-panel">

            <h2>
                <?php
                echo $editUser
                    ? "Edit User"
                    : "Add New User";
                ?>
            </h2>


            <form method="POST">

                <?php if ($editUser): ?>

                    <input type="hidden"
                           name="action"
                           value="update">

                    <input type="hidden"
                           name="UserID"
                           value="<?php
                           echo $editUser['UserID'];
                           ?>">

                <?php else: ?>

                    <input type="hidden"
                           name="action"
                           value="add">

                <?php endif; ?>


                <div class="form-grid">


                    <div class="form-group">

                        <label>First Name *</label>

                        <input type="text"
                               name="FirstName"
                               required
                               value="<?php
                               echo htmlspecialchars(
                                   $editUser['FirstName'] ?? ''
                               );
                               ?>">

                    </div>


                    <div class="form-group">

                        <label>Last Name *</label>

                        <input type="text"
                               name="LastName"
                               required
                               value="<?php
                               echo htmlspecialchars(
                                   $editUser['LastName'] ?? ''
                               );
                               ?>">

                    </div>


                    <div class="form-group">

                        <label>Username *</label>

                        <input type="text"
                               name="Username"
                               required
                               value="<?php
                               echo htmlspecialchars(
                                   $editUser['Username'] ?? ''
                               );
                               ?>">

                    </div>


                    <div class="form-group">

                        <label>Email *</label>

                        <input type="email"
                               name="Email"
                               required
                               value="<?php
                               echo htmlspecialchars(
                                   $editUser['Email'] ?? ''
                               );
                               ?>">

                    </div>


                    <div class="form-group">

                        <label>
                            Password
                            <?php
                            echo $editUser
                                ? "(leave blank to keep current)"
                                : "*";
                            ?>
                        </label>

                        <input type="password"
                               name="Password"
                               <?php
                               echo !$editUser
                                   ? 'required'
                                   : '';
                               ?>>

                    </div>


                    <div class="form-group">

                        <label>Role *</label>

                        <select name="Role" required>

                            <option value="">
                                Select Role
                            </option>

                            <option value="Administrator"
                                <?php
                                echo (
                                    ($editUser['Role'] ?? '')
                                    === 'Administrator'
                                )
                                    ? 'selected'
                                    : '';
                                ?>>
                                Administrator
                            </option>

                            <option value="Instructor"
                                <?php
                                echo (
                                    ($editUser['Role'] ?? '')
                                    === 'Instructor'
                                )
                                    ? 'selected'
                                    : '';
                                ?>>
                                Instructor
                            </option>

                            <option value="Student"
                                <?php
                                echo (
                                    ($editUser['Role'] ?? '')
                                    === 'Student'
                                )
                                    ? 'selected'
                                    : '';
                                ?>>
                                Student
                            </option>

                            <option value="Staff"
                                <?php
                                echo (
                                    ($editUser['Role'] ?? '')
                                    === 'Staff'
                                )
                                    ? 'selected'
                                    : '';
                                ?>>
                                Staff
                            </option>

                        </select>

                    </div>


                    <div class="form-group full">

                        <label>
                            Contact Information
                        </label>

                        <input type="text"
                               name="ContactInformation"
                               value="<?php
                               echo htmlspecialchars(
                                   $editUser['ContactInformation'] ?? ''
                               );
                               ?>">

                    </div>

                </div>


                <div class="form-buttons">

                    <button type="submit"
                            class="btn btn-primary">

                        <?php
                        echo $editUser
                            ? "✓ Update User"
                            : "+ Add User";
                        ?>

                    </button>


                    <?php if ($editUser): ?>

                        <a href="manage_users.php"
                           class="btn btn-light">

                            Cancel

                        </a>

                    <?php endif; ?>

                </div>

            </form>

        </div>


        <!-- SEARCH -->

        <div class="toolbar">

            <form method="GET"
                  class="search-area">

                <input type="text"
                       name="search"
                       class="search-input"
                       placeholder="Search by name, username, email or phone..."
                       value="<?php
                       echo htmlspecialchars($search);
                       ?>">

                <select name="role">

                    <option value="">
                        All Roles
                    </option>

                    <option value="Administrator"
                        <?php
                        echo $roleFilter === 'Administrator'
                            ? 'selected'
                            : '';
                        ?>>
                        Administrator
                    </option>

                    <option value="Instructor"
                        <?php
                        echo $roleFilter === 'Instructor'
                            ? 'selected'
                            : '';
                        ?>>
                        Instructor
                    </option>

                    <option value="Student"
                        <?php
                        echo $roleFilter === 'Student'
                            ? 'selected'
                            : '';
                        ?>>
                        Student
                    </option>

                    <option value="Staff"
                        <?php
                        echo $roleFilter === 'Staff'
                            ? 'selected'
                            : '';
                        ?>>
                        Staff
                    </option>

                </select>


                <button class="btn btn-dark"
                        type="submit">

                    Search

                </button>


                <a href="manage_users.php"
                   class="btn btn-light">

                    Reset

                </a>

            </form>

        </div>


        <!-- USERS TABLE -->

        <div class="table-panel">

            <div class="panel-header">

                <h2>Registered Users</h2>

            </div>


            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>

                            <th>ID</th>
                            <th>User</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Contact</th>
                            <th>Actions</th>

                        </tr>

                    </thead>


                    <tbody>

                    <?php if ($users->num_rows > 0): ?>

                        <?php while ($user = $users->fetch_assoc()): ?>

                            <tr>

                                <td>
                                    #<?php
                                    echo $user['UserID'];
                                    ?>
                                </td>


                                <td>

                                    <div class="user-name">

                                        <?php
                                        echo htmlspecialchars(
                                            $user['FirstName']
                                            . " "
                                            . $user['LastName']
                                        );
                                        ?>

                                    </div>

                                </td>


                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $user['Username']
                                    );
                                    ?>
                                </td>


                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $user['Email']
                                    );
                                    ?>
                                </td>


                                <td>

                                    <?php

                                    $roleClass = 'role-staff';

                                    if ($user['Role'] === 'Administrator') {
                                        $roleClass = 'role-admin';
                                    }

                                    if ($user['Role'] === 'Student') {
                                        $roleClass = 'role-student';
                                    }

                                    if ($user['Role'] === 'Instructor') {
                                        $roleClass = 'role-instructor';
                                    }

                                    ?>

                                    <span class="role
                                        <?php echo $roleClass; ?>">

                                        <?php
                                        echo htmlspecialchars(
                                            $user['Role']
                                        );
                                        ?>

                                    </span>

                                </td>


                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $user['ContactInformation']
                                        ?: '—'
                                    );
                                    ?>
                                </td>


                                <td>

                                    <div class="actions">

                                        <a href="manage_users.php?edit=<?php
                                            echo $user['UserID'];
                                            ?>"
                                           class="btn btn-warning action-btn">

                                            Edit

                                        </a>


                                        <?php if (
                                            $user['UserID']
                                            != $_SESSION['UserID']
                                        ): ?>

                                            <a href="manage_users.php?delete=<?php
                                                echo $user['UserID'];
                                                ?>"
                                               class="btn btn-danger action-btn"
                                               onclick="return confirm(
                                                   'Are you sure you want to delete this user?'
                                               );">

                                                Delete

                                            </a>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="7"
                                style="text-align:center;padding:35px;color:#718096;">

                                No users found.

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