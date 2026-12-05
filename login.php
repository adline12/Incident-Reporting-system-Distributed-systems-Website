<?php
session_start();
require_once 'database.php';

$error = '';
$success = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = "Please enter both username and password.";
    } else {

        // Search for the user by username or email
        $sql = "SELECT * FROM Users WHERE Username = ? OR Email = ? LIMIT 1";

        $stmt = mysqli_prepare($conn, $sql);

        if ($stmt) {

            mysqli_stmt_bind_param($stmt, "ss", $username, $username);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);

            if ($result && mysqli_num_rows($result) === 1) {

                $user = mysqli_fetch_assoc($result);

                // Verify the hashed password
                if (password_verify($password, $user['Password'])) {

                    // Store important user information in the session
                    $_SESSION['UserID'] = $user['UserID'];
                    $_SESSION['Username'] = $user['Username'];
                    $_SESSION['FirstName'] = $user['FirstName'];
                    $_SESSION['LastName'] = $user['LastName'];
                    $_SESSION['Email'] = $user['Email'];
                    $_SESSION['Role'] = $user['Role'];

                   // Successful login
$success = "Login successful! Welcome, " . htmlspecialchars($user['FirstName']) . ".";

// Redirect the user according to their role
switch ($user['Role']) {

    case 'Administrator':
        header("Location: administrator.php");
        exit();

    case 'Instructor':
        header("Location: instructor.php");
        exit();

    case 'Staff':
        header("Location: staff.php");
        exit();

    case 'Student':
        header("Location: student.php");
        exit();

    default:
        $error = "Your account has an invalid user role.";
        break;
}
                } else {
                    $error = "Incorrect username/email or password.";
                }

            } else {
                $error = "Incorrect username/email or password.";
            }

            mysqli_stmt_close($stmt);

        } else {
            $error = "Something went wrong while processing your login.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Incident Reporting System</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            min-height: 100vh;
            background:
                linear-gradient(135deg, rgba(15, 23, 42, 0.97), rgba(15, 118, 110, 0.92)),
                #0F172A;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 25px;
            color: #334155;
        }

        .login-wrapper {
            width: 100%;
            max-width: 1000px;
            min-height: 580px;
            background: #FFFFFF;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.30);
            display: grid;
            grid-template-columns: 1fr 1fr;
        }

        /* LEFT SIDE */

        .welcome-section {
            background:
                linear-gradient(145deg, #0F172A, #1E293B);
            color: #FFFFFF;
            padding: 55px 45px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        .welcome-section::before {
            content: "";
            position: absolute;
            width: 280px;
            height: 280px;
            border: 50px solid rgba(20, 184, 166, 0.08);
            border-radius: 50%;
            top: -100px;
            right: -100px;
        }

        .welcome-section::after {
            content: "";
            position: absolute;
            width: 220px;
            height: 220px;
            border: 40px solid rgba(245, 158, 11, 0.07);
            border-radius: 50%;
            bottom: -100px;
            left: -80px;
        }

        .brand {
            position: relative;
            z-index: 2;
        }

        .shield {
            width: 75px;
            height: 75px;
            background: linear-gradient(135deg, #14B8A6, #0F766E);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 35px;
            margin-bottom: 25px;
            box-shadow: 0 10px 25px rgba(20, 184, 166, 0.25);
        }

        .welcome-section h1 {
            font-size: 35px;
            line-height: 1.2;
            margin-bottom: 18px;
        }

        .welcome-section h1 span {
            color: #14B8A6;
        }

        .welcome-section p {
            color: #CBD5E1;
            line-height: 1.7;
            font-size: 15px;
            max-width: 410px;
        }

        .features {
            margin-top: 35px;
            position: relative;
            z-index: 2;
        }

        .feature {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 17px;
            color: #E2E8F0;
            font-size: 14px;
        }

        .feature-icon {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: rgba(20, 184, 166, 0.15);
            color: #14B8A6;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }

        /* RIGHT SIDE */

        .login-section {
            padding: 55px 50px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #FFFFFF;
        }

        .login-heading {
            margin-bottom: 30px;
        }

        .login-heading h2 {
            color: #0F172A;
            font-size: 30px;
            margin-bottom: 8px;
        }

        .login-heading p {
            color: #64748B;
            font-size: 14px;
        }

        .alert {
            padding: 13px 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .error {
            background: #FEF2F2;
            color: #B91C1C;
            border: 1px solid #FECACA;
        }

        .success {
            background: #ECFDF5;
            color: #047857;
            border: 1px solid #A7F3D0;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #334155;
            font-size: 14px;
            font-weight: 600;
        }

        .input-wrapper {
            position: relative;
        }

        .input-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #64748B;
            font-size: 18px;
        }

        .form-control {
            width: 100%;
            padding: 14px 45px 14px 45px;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            font-size: 15px;
            color: #334155;
            outline: none;
            transition: 0.3s;
            background: #F8FAFC;
        }

        .form-control:focus {
            border-color: #14B8A6;
            background: #FFFFFF;
            box-shadow: 0 0 0 4px rgba(20, 184, 166, 0.10);
        }

        .toggle-password {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            cursor: pointer;
            color: #64748B;
            font-size: 16px;
        }

        .login-button {
            width: 100%;
            border: none;
            padding: 15px;
            border-radius: 12px;
            background: linear-gradient(135deg, #0F766E, #14B8A6);
            color: #FFFFFF;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.3s;
            box-shadow: 0 8px 20px rgba(15, 118, 110, 0.22);
            margin-top: 5px;
        }

        .login-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 25px rgba(15, 118, 110, 0.30);
        }

        .login-button:active {
            transform: translateY(0);
        }

        .security-note {
            margin-top: 25px;
            padding: 12px;
            background: #FFFBEB;
            border-left: 4px solid #F59E0B;
            border-radius: 8px;
            color: #92400E;
            font-size: 12px;
            line-height: 1.5;
        }

        .back-home {
            text-align: center;
            margin-top: 25px;
        }

        .back-home a {
            color: #0F766E;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        }

        .back-home a:hover {
            color: #14B8A6;
            text-decoration: underline;
        }

        /* MOBILE */

        @media (max-width: 800px) {

            .login-wrapper {
                grid-template-columns: 1fr;
                max-width: 520px;
            }

            .welcome-section {
                padding: 40px 35px;
                min-height: 350px;
            }

            .welcome-section h1 {
                font-size: 28px;
            }

            .features {
                margin-top: 25px;
            }

            .login-section {
                padding: 40px 30px;
            }
        }

        @media (max-width: 480px) {

            body {
                padding: 15px;
            }

            .welcome-section,
            .login-section {
                padding: 30px 22px;
            }

            .login-heading h2 {
                font-size: 25px;
            }
        }

    </style>
</head>

<body>

<div class="login-wrapper">

    <!-- LEFT SIDE -->
    <div class="welcome-section">

        <div class="brand">

            <div class="shield">🛡️</div>

            <h1>
                Incident <span>Reporting</span> System
            </h1>

            <p>
                A secure platform for reporting, tracking and resolving
                incidents and safety concerns within the institution.
            </p>

            <div class="features">

                <div class="feature">
                    <div class="feature-icon">✓</div>
                    <span>Report incidents quickly and easily</span>
                </div>

                <div class="feature">
                    <div class="feature-icon">✓</div>
                    <span>Track incident progress</span>
                </div>

                <div class="feature">
                    <div class="feature-icon">✓</div>
                    <span>Improve institutional safety</span>
                </div>

            </div>

        </div>

    </div>


    <!-- RIGHT SIDE -->
    <div class="login-section">

        <div class="login-heading">

            <h2>Welcome Back</h2>

            <p>
                Sign in to access your Incident Reporting System account.
            </p>

        </div>


        <?php if (!empty($error)): ?>

            <div class="alert error">
                ⚠️ <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>


        <?php if (!empty($success)): ?>

            <div class="alert success">
                ✓ <?php echo htmlspecialchars($success); ?>
            </div>

        <?php endif; ?>


        <form method="POST" action="">

            <div class="form-group">

                <label for="username">
                    Username or Email
                </label>

                <div class="input-wrapper">

                    <span class="input-icon">👤</span>

                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="form-control"
                        placeholder="Enter your username or email"
                        autocomplete="username"
                        required
                    >

                </div>

            </div>


            <div class="form-group">

                <label for="password">
                    Password
                </label>

                <div class="input-wrapper">

                    <span class="input-icon">🔒</span>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="toggle-password"
                        onclick="togglePassword()"
                        aria-label="Show or hide password"
                    >
                        👁
                    </button>

                </div>

            </div>


            <button type="submit" class="login-button">
                Sign In
            </button>

        </form>


        <div class="security-note">
            🔐 Your account information is protected.
            Only authorized users can access the system.
        </div>


        <div class="back-home">
            <a href="index.php">← Back to Home</a>
        </div>

    </div>

</div>


<script>

function togglePassword() {

    const password = document.getElementById("password");

    if (password.type === "password") {
        password.type = "text";
    } else {
        password.type = "password";
    }

}

</script>

</body>
</html>