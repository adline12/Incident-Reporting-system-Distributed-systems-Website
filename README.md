# Incident Reporting System

A PHP and MySQL web application for recording incidents, monitoring investigations, tracking corrective actions, and reviewing incident reports. The project is currently organized for local development with XAMPP.

## Features

- User sign-in with username or email and hashed-password verification.
- Role-based workflows for administrators, instructors, staff, and students.
- Incident reporting with location, incident type, description, and status tracking.
- Administrator tools for managing users, incident types, and incident records.
- Investigation records, findings, recommendations, and resolution details.
- Corrective actions and incident notifications.
- Searchable reports, summary statistics, date/status filters, and CSV export.
- Incident comments for sharing follow-up information.

Incident statuses used by the application are `Reported`, `Under Investigation`, `Resolved`, and `Closed`.

## Technology

- PHP (with the `mysqli` extension)
- MySQL or MariaDB
- Apache (XAMPP is suitable for local development)
- HTML, CSS, and JavaScript

No Composer or npm dependencies are currently evident in the project.

## Project files

| File | Purpose |
| --- | --- |
| `index.php` | Public landing page |
| `login.php`, `logout.php` | Authentication and session logout |
| `administrator.php` | Administrator dashboard and summary statistics |
| `incidents.php`, `view_incidents.php` | Report, search, filter, and update incidents |
| `incident_types.php` | Manage incident categories |
| `nvestigations.php` | Record and manage investigations |
| `corrective_actions.php` | Track follow-up corrective actions |
| `reports.php` | Incident summaries, filters, and CSV export |
| `manage_users.php`, `create-user.php` | User management and local sample-account setup |
| `notifications.php` | Manage incident notifications |
| `database.php` | Intended shared database bootstrap; see the setup note below |

## Local setup (XAMPP)

1. Copy the project folder into XAMPP's `htdocs` directory. For this checkout, the expected location is `C:\xampp\htdocs\INCIDENT REPORTING SYSTEM`.
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Create a MySQL database and tables matching the application queries. The repository currently does **not** include a database dump or schema/migration file. The code expects tables including `Users`, `Incidents`, `IncidentLocations`, `IncidentTypes`, `Investigations`, `CorrectiveActions`, `IncidentNotifications`, and `incidentcomments`.
4. Configure a shared MySQLi connection that sets `$conn` in `database.php` (host, database name, username, and password). Keep local credentials out of version control.
5. Open `http://localhost/INCIDENT%20REPORTING%20SYSTEM/` in a browser.

### Important: verify `database.php` before starting

In the current checkout, `database.php` does not appear to establish a MySQLi connection: it includes itself and contains page/comment-handling code. Other pages require this file and expect it to define `$conn`. Replace or repair it as the shared connection bootstrap before running the application; otherwise the application will not connect correctly. Also ensure the comment page has its own filename and does not use `database.php` as its page URL.

The login flow also redirects non-administrator roles to `instructor.php`, `staff.php`, and `student.php`; those pages are not present in the current project tree and need to be added or the redirects adjusted if those roles are used.

## Local sample accounts and security

`create-user.php` contains code for inserting sample accounts, and `reset_admin_password.php` is a temporary password-reset utility. Only use these in a disposable local environment after reviewing their contents. Remove or disable both scripts before deploying, and do not expose hard-coded development credentials. Passwords created by the user setup flow are stored using PHP's password hashing functions.

For deployment, also disable public PHP error display, use environment-based database credentials, enforce HTTPS, and review authorization checks for every role and action.

## Troubleshooting

- **Database connection errors:** confirm MySQL is running, the database and expected tables exist, and `database.php` initializes `$conn` with valid credentials.
- **Login fails:** confirm the user exists in `Users`, the stored password is a PHP `password_hash()` hash, and the role value is supported by the login flow.
- **A role redirects to a missing page:** add the corresponding role dashboard or change the redirect in `login.php`.
