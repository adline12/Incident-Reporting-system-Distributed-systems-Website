<?php

require_once 'database.php';

$users = [

    [
        'Test',
        'Administrator',
        'testadmin',
        'testadmin@school.com',
        'Admin@123',
        'Administrator',
        '0700000001'
    ],

    [
        'Test',
        'Instructor',
        'testinstructor',
        'testinstructor@school.com',
        'Instructor@123',
        'Instructor',
        '0700000002'
    ],

    [
        'Test',
        'Staff',
        'teststaff',
        'teststaff@school.com',
        'Staff@123',
        'Staff',
        '0700000003'
    ],

    [
        'Test',
        'Student',
        'teststudent',
        'teststudent@school.com',
        'Student@123',
        'Student',
        '0700000004'
    ]

];

$created = 0;
$alreadyExists = 0;
$errors = [];

foreach ($users as $user) {

    $firstName = $user[0];
    $lastName = $user[1];
    $username = $user[2];
    $email = $user[3];
    $plainPassword = $user[4];
    $role = $user[5];
    $contact = $user[6];

    // Check if username already exists
    $check = mysqli_prepare(
        $conn,
        "SELECT UserID FROM Users WHERE Username = ? OR Email = ? LIMIT 1"
    );

    mysqli_stmt_bind_param(
        $check,
        "ss",
        $username,
        $email
    );

    mysqli_stmt_execute($check);

    $result = mysqli_stmt_get_result($check);

    if (mysqli_num_rows($result) > 0) {

        $alreadyExists++;

        mysqli_stmt_close($check);

        continue;
    }

    mysqli_stmt_close($check);

    // Hash the password
    $hashedPassword = password_hash(
        $plainPassword,
        PASSWORD_DEFAULT
    );

    // Insert user
    $insert = mysqli_prepare(
        $conn,
        "INSERT INTO Users
        (FirstName, LastName, Username, Email, Password, Role, ContactInformation)
        VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    if (!$insert) {

        $errors[] = "Could not prepare account for $username.";
        continue;
    }

    mysqli_stmt_bind_param(
        $insert,
        "sssssss",
        $firstName,
        $lastName,
        $username,
        $email,
        $hashedPassword,
        $role,
        $contact
    );

    if (mysqli_stmt_execute($insert)) {

        $created++;

    } else {

        $errors[] = "Could not create account: $username";
    }

    mysqli_stmt_close($insert);
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Test Users Setup</title>

<style>

* {
    box-sizing: border-box;
}

body {

    margin: 0;

    min-height: 100vh;

    font-family: Arial, sans-serif;

    background:
        linear-gradient(
            135deg,
            #0F172A,
            #0F766E
        );

    display: flex;

    align-items: center;

    justify-content: center;

    padding: 25px;
}

.card {

    width: 100%;

    max-width: 700px;

    background: white;

    border-radius: 22px;

    padding: 40px;

    box-shadow:
        0 25px 60px
        rgba(0,0,0,0.3);

}

h1 {

    color: #0F172A;

    margin-top: 0;

}

.success {

    background: #ECFDF5;

    border-left:
        5px solid #10B981;

    padding: 15px;

    border-radius: 8px;

    color: #047857;

    margin-bottom: 20px;

}

.info {

    background: #F8FAFC;

    border-radius: 12px;

    padding: 20px;

    margin-top: 20px;

}

.account {

    padding: 15px 0;

    border-bottom:
        1px solid #E2E8F0;

}

.account:last-child {

    border-bottom: none;

}

.role {

    font-weight: bold;

    color: #0F766E;

    font-size: 16px;

}

.credentials {

    margin-top: 6px;

    color: #475569;

    line-height: 1.7;

}

code {

    background: #F1F5F9;

    padding: 3px 7px;

    border-radius: 5px;

    color: #0F172A;

}

.warning {

    margin-top: 25px;

    background: #FFFBEB;

    border-left:
        5px solid #F59E0B;

    padding: 15px;

    border-radius: 8px;

    color: #92400E;

    font-size: 13px;

}

a {

    display: inline-block;

    margin-top: 25px;

    padding: 13px 20px;

    background: #0F766E;

    color: white;

    text-decoration: none;

    border-radius: 10px;

}

</style>

</head>

<body>

<div class="card">

<h1>✓ Test Users Ready</h1>

<div class="success">

<?php echo $created; ?>
new test account(s) were created successfully.

<?php if ($alreadyExists > 0): ?>

<br>

<?php echo $alreadyExists; ?>
account(s) already existed and were not duplicated.

<?php endif; ?>

</div>


<div class="info">

<h3>Login Accounts</h3>


<div class="account">

<div class="role">
Administrator
</div>

<div class="credentials">

Username:
<code>testadmin</code>

<br>

Password:
<code>Admin@123</code>

</div>

</div>


<div class="account">

<div class="role">
Instructor
</div>

<div class="credentials">

Username:
<code>testinstructor</code>

<br>

Password:
<code>Instructor@123</code>

</div>

</div>


<div class="account">

<div class="role">
Staff
</div>

<div class="credentials">

Username:
<code>teststaff</code>

<br>

Password:
<code>Staff@123</code>

</div>

</div>


<div class="account">

<div class="role">
Student
</div>

<div class="credentials">

Username:
<code>teststudent</code>

<br>

Password:
<code>Student@123</code>

</div>

</div>

</div>


<div class="warning">

<strong>Important:</strong>

Run this setup page only when needed.
The passwords are automatically converted into secure
hashes before being stored in the database.

</div>


<a href="login.php">
Go to Login →
</a>

</div>

</body>

</html>