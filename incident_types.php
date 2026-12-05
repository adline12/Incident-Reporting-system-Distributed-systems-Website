```php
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
// Administrator information
$firstName = $_SESSION['FirstName'] ?? 'Administrator';
$lastName  = $_SESSION['LastName'] ?? '';

$fullName = trim($firstName . ' ' . $lastName);

/*
|--------------------------------------------------------------------------
| MESSAGE VARIABLES
|--------------------------------------------------------------------------
*/

$message = "";
$messageType = "";

/*
|--------------------------------------------------------------------------
| ADD INCIDENT TYPE
|--------------------------------------------------------------------------
*/

if (isset($_POST['add_type'])) {

    $name = trim($_POST['incident_type_name']);
    $description = trim($_POST['description']);

    if ($name === "") {

        $message = "Please enter the incident type name.";
        $messageType = "error";

    } else {

        // Check whether the incident type already exists
        $check = $conn->prepare(
            "SELECT IncidentTypeID FROM IncidentTypes
             WHERE IncidentTypeName = ?"
        );

        $check->bind_param("s", $name);
        $check->execute();
        $checkResult = $check->get_result();

        if ($checkResult->num_rows > 0) {

            $message = "This incident type already exists.";
            $messageType = "error";

        } else {

            $stmt = $conn->prepare(
                "INSERT INTO IncidentTypes
                (IncidentTypeName, Description)
                VALUES (?, ?)"
            );

            $stmt->bind_param("ss", $name, $description);

            if ($stmt->execute()) {
                $message = "Incident type added successfully.";
                $messageType = "success";
            } else {
                $message = "Unable to add the incident type.";
                $messageType = "error";
            }

            $stmt->close();
        }

        $check->close();
    }
}

/*
|--------------------------------------------------------------------------
| UPDATE INCIDENT TYPE
|--------------------------------------------------------------------------
*/

if (isset($_POST['update_type'])) {

    $id = intval($_POST['incident_type_id']);
    $name = trim($_POST['incident_type_name']);
    $description = trim($_POST['description']);

    if ($name === "") {

        $message = "Please enter the incident type name.";
        $messageType = "error";

    } else {

        $stmt = $conn->prepare(
            "UPDATE IncidentTypes
             SET IncidentTypeName = ?, Description = ?
             WHERE IncidentTypeID = ?"
        );

        $stmt->bind_param("ssi", $name, $description, $id);

        if ($stmt->execute()) {
            $message = "Incident type updated successfully.";
            $messageType = "success";
        } else {
            $message = "Unable to update the incident type.";
            $messageType = "error";
        }

        $stmt->close();
    }
}

/*
|--------------------------------------------------------------------------
| DELETE INCIDENT TYPE
|--------------------------------------------------------------------------
*/

if (isset($_GET['delete'])) {

    $id = intval($_GET['delete']);

    // Check whether this type is being used by an incident
    $check = $conn->prepare(
        "SELECT IncidentID
         FROM Incidents
         WHERE IncidentTypeID = ?
         LIMIT 1"
    );

    $check->bind_param("i", $id);
    $check->execute();
    $checkResult = $check->get_result();

    if ($checkResult->num_rows > 0) {

        $message = "This incident type cannot be deleted because it is already being used by an incident.";
        $messageType = "error";

    } else {

        $stmt = $conn->prepare(
            "DELETE FROM IncidentTypes
             WHERE IncidentTypeID = ?"
        );

        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            $message = "Incident type deleted successfully.";
            $messageType = "success";
        } else {
            $message = "Unable to delete the incident type.";
            $messageType = "error";
        }

        $stmt->close();
    }

    $check->close();
}

/*
|--------------------------------------------------------------------------
| SEARCH
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');

if ($search !== '') {

    $stmt = $conn->prepare(
        "SELECT *
         FROM IncidentTypes
         WHERE IncidentTypeName LIKE ?
         OR Description LIKE ?
         ORDER BY IncidentTypeID DESC"
    );

    $searchValue = "%" . $search . "%";

    $stmt->bind_param("ss", $searchValue, $searchValue);
    $stmt->execute();

    $typesResult = $stmt->get_result();

} else {

    $typesResult = $conn->query(
        "SELECT *
         FROM IncidentTypes
         ORDER BY IncidentTypeID DESC"
    );
}

/*
|--------------------------------------------------------------------------
| COUNT INCIDENT TYPES
|--------------------------------------------------------------------------
*/

$countResult = $conn->query(
    "SELECT COUNT(*) AS total FROM IncidentTypes"
);

$totalTypes = 0;

if ($countResult) {
    $countRow = $countResult->fetch_assoc();
    $totalTypes = $countRow['total'];
}

/*
|--------------------------------------------------------------------------
| EDIT RECORD
|--------------------------------------------------------------------------
*/

$editType = null;

if (isset($_GET['edit'])) {

    $editID = intval($_GET['edit']);

    $stmt = $conn->prepare(
        "SELECT *
         FROM IncidentTypes
         WHERE IncidentTypeID = ?"
    );

    $stmt->bind_param("i", $editID);
    $stmt->execute();

    $editResult = $stmt->get_result();

    if ($editResult->num_rows === 1) {
        $editType = $editResult->fetch_assoc();
    }

    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Incident Types | Administrator</title>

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

.profile {
    display: flex;
    align-items: center;
    gap: 12px;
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

.profile strong {
    display: block;
}

.profile span {
    color: #718096;
    font-size: 12px;
}

/* CONTENT */

.content {
    padding: 30px 35px;
}

.card {
    background: white;
    border-radius: 15px;
    border: 1px solid #e8edf3;
    box-shadow: 0 4px 15px rgba(15,23,42,0.04);
    margin-bottom: 25px;
}

.card-header {
    padding: 20px 22px;
    border-bottom: 1px solid #edf0f4;
}

.card-header h2 {
    font-size: 17px;
    color: #092c4c;
}

.card-header p {
    font-size: 12px;
    color: #718096;
    margin-top: 4px;
}

.card-body {
    padding: 22px;
}

/* FORM */

.form-grid {
    display: grid;
    grid-template-columns: 1fr 2fr;
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group label {
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 7px;
}

.form-group input,
.form-group textarea {
    padding: 12px;
    border: 1px solid #d7dee8;
    border-radius: 9px;
    outline: none;
    font-family: inherit;
}

.form-group input:focus,
.form-group textarea:focus {
    border-color: #0f8b8d;
    box-shadow: 0 0 0 3px rgba(15,139,141,0.1);
}

.form-group textarea {
    min-height: 90px;
    resize: vertical;
}

.button-area {
    margin-top: 18px;
    display: flex;
    gap: 10px;
}

.btn {
    border: none;
    padding: 11px 18px;
    border-radius: 9px;
    cursor: pointer;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
}

.btn-primary {
    background: #0f8b8d;
    color: white;
}

.btn-primary:hover {
    background: #0b7072;
}

.btn-secondary {
    background: #edf0f3;
    color: #374151;
}

.btn-warning {
    background: #fff2df;
    color: #b45309;
}

.btn-danger {
    background: #fdecec;
    color: #c53030;
}

/* ALERT */

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 20px;
    font-size: 13px;
}

.alert-success {
    background: #e8f7ef;
    color: #16804b;
}

.alert-error {
    background: #fdecec;
    color: #c53030;
}

/* SEARCH */

.search-box {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.search-box input {
    flex: 1;
    padding: 12px;
    border: 1px solid #d7dee8;
    border-radius: 9px;
    outline: none;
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
    text-align: left;
    font-size: 11px;
    text-transform: uppercase;
    color: #718096;
    padding: 14px 18px;
    background: #f8fafc;
}

td {
    padding: 15px 18px;
    border-top: 1px solid #edf0f4;
    font-size: 13px;
}

.description {
    max-width: 450px;
}

.empty {
    text-align: center;
    padding: 30px;
    color: #718096;
}

/* RESPONSIVE */

@media (max-width: 850px) {

    .sidebar {
        width: 210px;
    }

    .main {
        margin-left: 210px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>

<!-- SIDEBAR -->

<div class="sidebar">

    <div class="logo-area">

        <div class="logo-icon">IR</div>

        <h2>Incident System</h2>

        <p>Administrator Panel</p>

    </div>

    <div class="menu-title">Main Menu</div>

    <a href="administrator.php" class="nav-link">
        <span class="nav-icon">⌂</span>
        Dashboard
    </a>

    <a href="manage_users.php" class="nav-link">
        <span class="nav-icon">👥</span>
        Manage Users
    </a>

    <a href="view_incidents.php" class="nav-link">
        <span class="nav-icon">⚠</span>
        Incidents
    </a>

    <a href="incident_types.php" class="nav-link active">
        <span class="nav-icon">▣</span>
        Incident Types
    </a>

    <a href="#" class="nav-link">
        <span class="nav-icon">📊</span>
        Reports
    </a>

    <a href="#" class="nav-link">
        <span class="nav-icon">🔎</span>
        Investigations
    </a>

    <a href="#" class="nav-link">
        <span class="nav-icon">🔔</span>
        Notifications
    </a>

    <div class="logout">

        <a href="logout.php" class="nav-link">
            <span class="nav-icon">↪</span>
            Logout
        </a>

    </div>

</div>


<!-- MAIN -->

<div class="main">

    <div class="topbar">

        <div class="page-title">

            <h1>Incident Types</h1>

            <p>Manage the categories of incidents in the system</p>

        </div>

        <div class="profile">

            <div class="avatar">
                <?= strtoupper(substr($firstName, 0, 1)); ?>
            </div>

            <div>
                <strong><?= htmlspecialchars($fullName); ?></strong>
                <span>Administrator</span>
            </div>

        </div>

    </div>


    <div class="content">


        <?php if ($message !== ""): ?>

            <div class="alert <?= $messageType === 'success'
                ? 'alert-success'
                : 'alert-error'; ?>">

                <?= htmlspecialchars($message); ?>

            </div>

        <?php endif; ?>


        <!-- ADD / EDIT -->

        <div class="card">

            <div class="card-header">

                <h2>
                    <?= $editType
                        ? 'Edit Incident Type'
                        : 'Add New Incident Type'; ?>
                </h2>

                <p>
                    Incident types entered here will be available when incidents are reported.
                </p>

            </div>

            <div class="card-body">

                <form method="POST">

                    <?php if ($editType): ?>

                        <input
                            type="hidden"
                            name="incident_type_id"
                            value="<?= $editType['IncidentTypeID']; ?>"
                        >

                    <?php endif; ?>


                    <div class="form-grid">

                        <div class="form-group">

                            <label>Incident Type Name</label>

                            <input
                                type="text"
                                name="incident_type_name"
                                placeholder="e.g. Accident"
                                value="<?= htmlspecialchars(
                                    $editType['IncidentTypeName'] ?? ''
                                ); ?>"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label>Description</label>

                            <textarea
                                name="description"
                                placeholder="Describe this incident type..."
                            ><?= htmlspecialchars(
                                $editType['Description'] ?? ''
                            ); ?></textarea>

                        </div>

                    </div>


                    <div class="button-area">

                        <?php if ($editType): ?>

                            <button
                                type="submit"
                                name="update_type"
                                class="btn btn-primary"
                            >
                                Update Incident Type
                            </button>

                            <a
                                href="incident_types.php"
                                class="btn btn-secondary"
                            >
                                Cancel
                            </a>

                        <?php else: ?>

                            <button
                                type="submit"
                                name="add_type"
                                class="btn btn-primary"
                            >
                                + Add Incident Type
                            </button>

                        <?php endif; ?>

                    </div>

                </form>

            </div>

        </div>


        <!-- INCIDENT TYPES LIST -->

        <div class="card">

            <div class="card-header">

                <h2>Incident Types</h2>

                <p>
                    Total incident types:
                    <strong><?= $totalTypes; ?></strong>
                </p>

            </div>

            <div class="card-body">

                <form method="GET" class="search-box">

                    <input
                        type="text"
                        name="search"
                        placeholder="Search incident types..."
                        value="<?= htmlspecialchars($search); ?>"
                    >

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >
                        Search
                    </button>

                    <?php if ($search !== ''): ?>

                        <a
                            href="incident_types.php"
                            class="btn btn-secondary"
                        >
                            Clear
                        </a>

                    <?php endif; ?>

                </form>


                <div class="table-wrapper">

                    <table>

                        <thead>

                            <tr>

                                <th>ID</th>
                                <th>Incident Type</th>
                                <th>Description</th>
                                <th>Actions</th>

                            </tr>

                        </thead>

                        <tbody>

                        <?php if ($typesResult && $typesResult->num_rows > 0): ?>

                            <?php while ($type = $typesResult->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <?= $type['IncidentTypeID']; ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= htmlspecialchars(
                                                $type['IncidentTypeName']
                                            ); ?>
                                        </strong>
                                    </td>

                                    <td class="description">
                                        <?= htmlspecialchars(
                                            $type['Description'] ?? ''
                                        ); ?>
                                    </td>

                                    <td>

                                        <a
                                            href="incident_types.php?edit=<?= $type['IncidentTypeID']; ?>"
                                            class="btn btn-warning"
                                        >
                                            Edit
                                        </a>

                                        <a
                                            href="incident_types.php?delete=<?= $type['IncidentTypeID']; ?>"
                                            class="btn btn-danger"
                                            onclick="return confirm('Are you sure you want to delete this incident type?');"
                                        >
                                            Delete
                                        </a>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="4" class="empty">
                                    No incident types found.
                                </td>

                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    </div>

</div>

</body>
</html>
```

This page is **not just decoration**. It uses `database.php`, reads your actual `IncidentTypes` table, inserts new types, updates them, searches them, and checks `Incidents` before deleting a type.

---

### 2. Create `logout.php`

Create another file in the **same folder** called:

**`logout.php`**

Paste this:

```php
<?php

session_start();

/*
|--------------------------------------------------------------------------
| DESTROY LOGIN SESSION
|--------------------------------------------------------------------------
*/

$_SESSION = [];

session_destroy();

/*
|--------------------------------------------------------------------------
| RETURN TO LOGIN PAGE
|--------------------------------------------------------------------------
*/

header("Location: login.php");
exit();

?>
```

### Now fix the Administrator Dashboard buttons

In the `administrator.php` you sent me, the **Incident Types** button should point to:

```php
<a href="incident_types.php" class="nav-link">
```

And the **Logout** button should point to:

```php
<a href="logout.php" class="nav-link">
```

Your existing Administrator page already has the database connection at the top through `database.php`.

### 🧪 Test these two now

Do **not** move to another page yet.

1. Open your Administrator Dashboard.
2. Click **Incident Types**.
3. It should open `incident_types.php`.
4. You should see the incident types that are **actually in your database**.
5. Try adding one.
6. Go to phpMyAdmin → `incidentreportingsystem` → `IncidentTypes` and confirm it appears there.
7. Try editing it.
8. Try deleting it.
9. Go back to Administrator Dashboard.
10. Click **Logout**.
11. You should be returned to `login.php`.

**If anything gives you an error, send me the screenshot of the error before changing anything.** We'll fix that exact problem rather than guessing.
