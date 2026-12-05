<?php
require_once "database.php";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Incident Reporting System</title>

    <style>
        /* ==============================
           WEBSITE COLOR THEME
        ============================== */

        :root {
            --navy: #0F172A;
            --navy-light: #1E293B;
            --teal: #0F766E;
            --teal-light: #14B8A6;
            --amber: #F59E0B;
            --white: #FFFFFF;
            --background: #F8FAFC;
            --text: #334155;
            --muted: #64748B;
            --border: #E2E8F0;
        }

        /* ==============================
           GENERAL STYLING
        ============================== */

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: var(--background);
            color: var(--text);
            line-height: 1.6;
        }

        a {
            text-decoration: none;
        }

        /* ==============================
           NAVIGATION BAR
        ============================== */

        .navbar {
            width: 100%;
            background: var(--navy);
            padding: 18px 7%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            color: white;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .logo-icon {
            width: 42px;
            height: 42px;
            background: var(--teal);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
        }

        .logo-text h2 {
            font-size: 19px;
            color: white;
        }

        .logo-text span {
            font-size: 11px;
            color: #CBD5E1;
            letter-spacing: 1px;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 28px;
        }

        .nav-links a {
            color: #CBD5E1;
            font-size: 14px;
            transition: 0.3s;
        }

        .nav-links a:hover {
            color: white;
        }

        .login-btn {
            background: var(--teal);
            color: white !important;
            padding: 10px 20px;
            border-radius: 7px;
            font-weight: bold;
        }

        .login-btn:hover {
            background: var(--teal-light);
        }

        /* ==============================
           HERO SECTION
        ============================== */

        .hero {
            min-height: 560px;
            background:
                linear-gradient(
                    115deg,
                    rgba(15, 23, 42, 0.98),
                    rgba(15, 118, 110, 0.90)
                );

            display: flex;
            align-items: center;
            padding: 70px 7%;
            position: relative;
            overflow: hidden;
        }

        .hero::before {
            content: "";
            position: absolute;
            width: 500px;
            height: 500px;
            border: 80px solid rgba(255,255,255,0.04);
            border-radius: 50%;
            right: -180px;
            top: -170px;
        }

        .hero-content {
            max-width: 680px;
            position: relative;
            z-index: 2;
        }

        .hero-label {
            display: inline-block;
            background: rgba(245, 158, 11, 0.15);
            color: #FCD34D;
            border: 1px solid rgba(245,158,11,0.4);
            padding: 7px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 1px;
            margin-bottom: 20px;
        }

        .hero h1 {
            font-size: 52px;
            line-height: 1.1;
            color: white;
            margin-bottom: 22px;
        }

        .hero h1 span {
            color: #5EEAD4;
        }

        .hero p {
            color: #CBD5E1;
            font-size: 17px;
            max-width: 600px;
            margin-bottom: 32px;
        }

        .hero-buttons {
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
        }

        .primary-btn {
            background: var(--amber);
            color: var(--navy);
            padding: 14px 25px;
            border-radius: 7px;
            font-weight: bold;
            display: inline-block;
            transition: 0.3s;
        }

        .primary-btn:hover {
            transform: translateY(-2px);
            background: #FBBF24;
        }

        .secondary-btn {
            border: 1px solid rgba(255,255,255,0.35);
            color: white;
            padding: 14px 25px;
            border-radius: 7px;
            font-weight: bold;
            display: inline-block;
            transition: 0.3s;
        }

        .secondary-btn:hover {
            background: rgba(255,255,255,0.1);
        }

        /* ==============================
           HERO SIDE CARD
        ============================== */

        .hero-card {
            position: absolute;
            right: 8%;
            width: 310px;
            background: rgba(255,255,255,0.97);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 25px 60px rgba(0,0,0,0.25);
        }

        .hero-card-title {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 22px;
        }

        .shield {
            width: 45px;
            height: 45px;
            background: #CCFBF1;
            color: var(--teal);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .hero-card h3 {
            color: var(--navy);
            font-size: 16px;
        }

        .hero-card small {
            color: var(--muted);
        }

        .status-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 13px 0;
            border-bottom: 1px solid var(--border);
        }

        .status-item:last-child {
            border-bottom: none;
        }

        .status-name {
            font-size: 13px;
            color: var(--text);
        }

        .status-number {
            font-weight: bold;
            color: var(--teal);
        }

        /* ==============================
           FEATURES
        ============================== */

        .features {
            padding: 70px 7%;
            text-align: center;
        }

        .section-label {
            color: var(--teal);
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 8px;
        }

        .features h2 {
            font-size: 31px;
            color: var(--navy);
            margin-bottom: 12px;
        }

        .section-description {
            max-width: 600px;
            margin: 0 auto 40px;
            color: var(--muted);
        }

        .feature-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            text-align: left;
        }

        .feature-card {
            background: white;
            padding: 25px;
            border: 1px solid var(--border);
            border-radius: 12px;
            transition: 0.3s;
        }

        .feature-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 30px rgba(15,23,42,0.08);
        }

        .feature-icon {
            width: 48px;
            height: 48px;
            background: #CCFBF1;
            color: var(--teal);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
            margin-bottom: 18px;
        }

        .feature-card h3 {
            color: var(--navy);
            font-size: 16px;
            margin-bottom: 8px;
        }

        .feature-card p {
            color: var(--muted);
            font-size: 13px;
        }

        /* ==============================
           HOW IT WORKS
        ============================== */

        .process {
            background: white;
            padding: 70px 7%;
            text-align: center;
        }

        .process-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 25px;
            margin-top: 40px;
        }

        .process-step {
            position: relative;
        }

        .step-number {
            width: 45px;
            height: 45px;
            margin: 0 auto 15px;
            border-radius: 50%;
            background: var(--navy);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }

        .process-step h3 {
            color: var(--navy);
            font-size: 16px;
            margin-bottom: 7px;
        }

        .process-step p {
            color: var(--muted);
            font-size: 13px;
        }

        /* ==============================
           FOOTER
        ============================== */

        footer {
            background: var(--navy);
            color: #CBD5E1;
            padding: 28px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 13px;
        }

        footer strong {
            color: white;
        }

        /* ==============================
           RESPONSIVE DESIGN
        ============================== */

        @media (max-width: 1000px) {

            .hero-card {
                display: none;
            }

            .feature-grid,
            .process-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .hero h1 {
                font-size: 43px;
            }
        }

        @media (max-width: 650px) {

            .navbar {
                padding: 15px 5%;
            }

            .nav-links a:not(.login-btn) {
                display: none;
            }

            .hero {
                padding: 60px 6%;
            }

            .hero h1 {
                font-size: 37px;
            }

            .feature-grid,
            .process-grid {
                grid-template-columns: 1fr;
            }

            footer {
                flex-direction: column;
                gap: 10px;
                text-align: center;
            }
        }

    </style>
</head>

<body>

    <!-- ==============================
         NAVIGATION
    ============================== -->

    <nav class="navbar">

        <div class="logo">

            <div class="logo-icon">
                🛡
            </div>

            <div class="logo-text">
                <h2>Incident Reporting</h2>
                <span>SAFETY MANAGEMENT SYSTEM</span>
            </div>

        </div>

        <div class="nav-links">

            <a href="#home">Home</a>
            <a href="#features">Features</a>
            <a href="#process">How It Works</a>

            <a href="login.php" class="login-btn">
                Login
            </a>

        </div>

    </nav>


    <!-- ==============================
         HERO SECTION
    ============================== -->

    <section class="hero" id="home">

        <div class="hero-content">

            <div class="hero-label">
                VOCATIONAL SCHOOL SAFETY
            </div>

            <h1>
                Report it.<br>
                Track it.<br>
                <span>Resolve it.</span>
            </h1>

            <p>
                A centralized incident reporting and tracking system
                designed to help our school community report incidents,
                manage investigations, track corrective actions and
                promote a safer learning environment.
            </p>

            <div class="hero-buttons">

                <a href="login.php" class="primary-btn">
                    Report an Incident →
                </a>

                <a href="#features" class="secondary-btn">
                    Explore the System
                </a>

            </div>

        </div>


        <!-- Dashboard Preview -->

        <div class="hero-card">

            <div class="hero-card-title">

                <div class="shield">
                    🛡
                </div>

                <div>
                    <h3>Incident Overview</h3>
                    <small>System monitoring</small>
                </div>

            </div>

            <div class="status-item">
                <span class="status-name">Reported</span>
                <span class="status-number">—</span>
            </div>

            <div class="status-item">
                <span class="status-name">Under Investigation</span>
                <span class="status-number">—</span>
            </div>

            <div class="status-item">
                <span class="status-name">Resolved</span>
                <span class="status-number">—</span>
            </div>

            <div class="status-item">
                <span class="status-name">Closed</span>
                <span class="status-number">—</span>
            </div>

        </div>

    </section>


    <!-- ==============================
         FEATURES
    ============================== -->

    <section class="features" id="features">

        <div class="section-label">
            SYSTEM CAPABILITIES
        </div>

        <h2>Everything in One Place</h2>

        <p class="section-description">
            The system provides a structured way to record, investigate,
            manage and resolve incidents within the school.
        </p>


        <div class="feature-grid">

            <div class="feature-card">

                <div class="feature-icon">
                    📝
                </div>

                <h3>Report Incidents</h3>

                <p>
                    Quickly submit details about accidents, injuries,
                    hazards, theft, damage and other incidents.
                </p>

            </div>


            <div class="feature-card">

                <div class="feature-icon">
                    🔎
                </div>

                <h3>Investigate</h3>

                <p>
                    Record investigations, findings, recommendations
                    and the progress of each incident.
                </p>

            </div>


            <div class="feature-card">

                <div class="feature-icon">
                    🛠
                </div>

                <h3>Take Action</h3>

                <p>
                    Assign corrective actions, monitor deadlines and
                    record completed actions.
                </p>

            </div>


            <div class="feature-card">

                <div class="feature-icon">
                    🔔
                </div>

                <h3>Stay Informed</h3>

                <p>
                    Receive notifications and follow incident status
                    changes from report to closure.
                </p>

            </div>

        </div>

    </section>


    <!-- ==============================
         HOW IT WORKS
    ============================== -->

    <section class="process" id="process">

        <div class="section-label">
            SIMPLE WORKFLOW
        </div>

        <h2>From Report to Resolution</h2>

        <p class="section-description">
            Every incident follows a clear process so that important
            issues can be properly followed up.
        </p>


        <div class="process-grid">

            <div class="process-step">

                <div class="step-number">
                    1
                </div>

                <h3>Report</h3>

                <p>
                    An incident is recorded with its type,
                    location, date and description.
                </p>

            </div>


            <div class="process-step">

                <div class="step-number">
                    2
                </div>

                <h3>Investigate</h3>

                <p>
                    Responsible users review the incident
                    and record investigation findings.
                </p>

            </div>


            <div class="process-step">

                <div class="step-number">
                    3
                </div>

                <h3>Take Action</h3>

                <p>
                    Corrective actions are assigned and
                    monitored until completion.
                </p>

            </div>


            <div class="process-step">

                <div class="step-number">
                    4
                </div>

                <h3>Resolve & Close</h3>

                <p>
                    The incident is resolved and eventually
                    closed after appropriate follow-up.
                </p>

            </div>

        </div>

    </section>


    <!-- ==============================
         FOOTER
    ============================== -->

    <footer>

        <div>
            © 2026 <strong>Incident Reporting System</strong>
        </div>

        <div>
            Vocational School Safety Management
        </div>

    </footer>

</body>
</html>