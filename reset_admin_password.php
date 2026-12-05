
<?php
session_start();
require_once 'database.php';

// Temporary password-reset tool for your local project.
// Change these values to match your Users table.
$username = 'apolo';
$newPassword = 'Madline@2002';

$hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

$stmt = $conn->prepare(
    "UPDATE Users SET Password = ? WHERE Username = ?"
);

$stmt->bind_param("ss", $hashedPassword, $username);

if ($stmt->execute() && $stmt->affected_rows > 0) {
    echo "Password updated successfully. You can now log in.";
} else {
    echo "No account was updated. Check the username and try again.";
}

$stmt->close();
?>
