<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/middleware/auth.php';
require_login();

$role = $_SESSION['user_role'];

$roleNames = [
    'admin' => 'Administrator',
    'receptionist' => 'Receptionist',
    'doctor' => 'Doctor',
    'accountant' => 'Accountant'
];

$displayRole = $roleNames[$role] ?? 'User';

$stats = [];
$appointments = [];

if ($role === 'admin') {
    $pdo = require __DIR__ . '/../app/config/database.php';

    foreach (['patients', 'doctors', 'departments', 'appointments'] as $table) {
        $stats[$table] = (int) $pdo
            ->query("SELECT COUNT(*) FROM `$table`")
            ->fetchColumn();
    }

    $appointments = $pdo->query("
        SELECT
            a.appointment_date,
            a.appointment_time,
            a.status,
            p.full_name AS patient_name,
            u.full_name AS doctor_name
        FROM appointments a
        JOIN patients p ON p.id = a.patient_id
        JOIN doctors d ON d.id = a.doctor_id
        JOIN users u ON u.id = d.user_id
        ORDER BY a.appointment_date DESC,
                 a.appointment_time DESC
        LIMIT 5
    ")->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard | HMS</title>
    <link rel="stylesheet" href="/assets/css/hms.css">
</head>
<body>

<aside class="hms-sidebar">
    <div class="hms-brand">
        <a href="/dashboard.php"
           style="color:white;text-decoration:none"
           title="Return to dashboard">
        &#10010; HMS
        <small>Hospital Management System</small></a>
    </div>

    <div class="nav-heading">WORKSPACE</div>

    <nav class="hms-nav">
        <a class="active" href="/dashboard.php">
            Dashboard
        </a>

        <?php if (in_array($role, ['admin','receptionist'], true)): ?>
        <a href="/patients/index.php">
            Patient Management
        </a>
        <?php endif; ?>

        <?php if ($role === 'admin'): ?>
        <a href="/doctors/index.php">
            Doctor Management
        </a>
        <a href="/appointments/index.php">
            Appointments
        </a>
        <a href="/departments/index.php">
            Departments
        </a>

        <div class="nav-heading">CLINICAL SERVICES</div>

        <?php if (in_array($role, ['admin','doctor'], true)): ?>
        <a href="/medical-records/index.php">
            Medical Records
        </a>
        <?php endif; ?>
        <?php if (in_array($role,['admin','doctor'],true)): ?>
        <a href="/prescriptions/index.php">
            Prescriptions
        </a>
        <?php endif; ?>

        <div class="nav-heading">ADMINISTRATION</div>

        <a href="/billing/index.php">
            Billing & Payments
        </a>
        <a href="/reports/index.php">
            Reports & Analytics
        </a>
        <?php if ($role==='admin'): ?>
        <a href="/users/index.php">
            User Management
        </a>
        <a href="/audit-logs/index.php">
            Audit Logs
        </a>
        <?php endif; ?>
        <?php endif; ?>
    </nav>
</aside>

<main class="hms-main">

<header class="hms-topbar">
    <div>
        <strong>Administration Portal</strong>
        <div class="stat-label">
            <?= e(date('l, d F Y')) ?>
        </div>
    </div>

    <div>
        <?= e($displayRole) ?>
    </div>

    <form method="POST" action="/auth/logout.php">
        <input type="hidden" name="csrf_token"
               value="<?= e(csrf_token()) ?>">
        <button class="hms-btn" type="submit">
            Logout
        </button>
    </form>
</header>

<div class="hms-content">

<section class="welcome-banner">
    <h1>Welcome, <?= e($_SESSION['user_name']) ?>!</h1>
    <p>Manage your hospital operations from one
       centralized workspace.</p>
</section>

<?php if ($role === 'admin'): ?>

<div class="stats-grid">

    <div class="stat-card">
        <div class="stat-icon blue">&#128101;</div>
        <div class="stat-label">Total Patients</div>
        <div class="stat-number blue">
            <?= $stats['patients'] ?>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-icon green">&#129658;</div>
        <div class="stat-label">Total Doctors</div>
        <div class="stat-number green">
            <?= $stats['doctors'] ?>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-icon purple">&#127973;</div>
        <div class="stat-label">Departments</div>
        <div class="stat-number purple">
            <?= $stats['departments'] ?>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-icon orange">&#128197;</div>
        <div class="stat-label">Appointments</div>
        <div class="stat-number orange">
            <?= $stats['appointments'] ?>
        </div>
    </div>

</div>

<h2 class="section-title">Hospital Management</h2>

<div class="module-grid">

    <div class="hms-card">
        <div class="stat-icon blue">&#128101;</div>
        <h3>Patient Management</h3>
        <p>Register patients, search records and
           manage patient information.</p>
        <a class="hms-btn" href="/patients/index.php">
            Manage Patients
        </a>
    </div>

    <div class="hms-card">
        <div class="stat-icon green">&#129658;</div>
        <h3>Doctor Management</h3>
        <p>Manage doctor profiles, departments,
           specializations and consultation fees.</p>
        <a class="hms-btn" href="/doctors/index.php">Manage Doctors</a>
    </div>

    <div class="hms-card">
        <div class="stat-icon purple">&#128197;</div>
        <h3>Appointments</h3>
        <p>Schedule consultations and manage
           appointment status.</p>
        <a class="hms-btn" href="/appointments/index.php">
            Manage Appointments
        </a>
    </div>

    <div class="hms-card">
        <div class="stat-icon blue">&#127973;</div>
        <h3>Departments</h3>
        <p>Organize hospital departments and
           medical specializations.</p>
        <a class="hms-btn" href="/departments/index.php">
            Manage Departments
        </a>
    </div>

    <div class="hms-card">
        <div class="stat-icon green">&#128203;</div>
        <h3>Medical Records</h3>
        <p>Manage treatment history, clinical
           records and prescriptions.</p>
        <a class="hms-btn" href="/medical-records/index.php">
            Manage Medical Records
        </a>
    </div>

    <div class="hms-card">
        <div class="stat-icon orange">&#128179;</div>
        <h3>Billing & Payments</h3>
        <p>Manage hospital invoices and
           payment records.</p>
        <a class="hms-btn" href="/billing/index.php">
            Manage Billing
        </a>
    </div>

</div>

<div class="hms-card">
    <h3>Recent Appointments</h3>

    <div class="table-wrapper">
        <table class="hms-table">
            <thead>
                <tr>
                    <th>Patient</th>
                    <th>Doctor</th>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>

            <?php if (!$appointments): ?>
                <tr>
                    <td colspan="5">
                        No appointments scheduled yet.
                    </td>
                </tr>
            <?php endif; ?>

            <?php foreach ($appointments as $appointment): ?>
                <tr>
                    <td><?= e($appointment['patient_name']) ?></td>
                    <td><?= e($appointment['doctor_name']) ?></td>
                    <td><?= e($appointment['appointment_date']) ?></td>
                    <td><?= e($appointment['appointment_time']) ?></td>
                    <td><?= e(ucfirst($appointment['status'])) ?></td>
                </tr>
            <?php endforeach; ?>

            </tbody>
        </table>
    </div>
</div>

<?php elseif ($role === 'receptionist'): ?>

<div class="hms-card">
    <h3>Patient Management</h3>
    <p>Register and manage hospital patients.</p>
    <a class="hms-btn" href="/patients/index.php">
        Manage Patients
    </a>
</div>

<?php else: ?>

<div class="hms-card">
    Your role-specific workspace is under development.
</div>

<?php endif; ?>

<footer class="hms-footer">
    Hospital Management System | Version 1.0 Development
    <br>
    &copy; 2026 Harikrishnan S
</footer>

</div>
</main>
</body>
</html>
