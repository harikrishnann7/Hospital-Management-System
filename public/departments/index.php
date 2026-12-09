<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth.php';
require_role(['admin']);

$pdo = require __DIR__ . '/../../app/config/database.php';

$departments = $pdo->query("
    SELECT dep.id,
           dep.name,
           dep.description,
           COUNT(d.id) AS total_doctors
    FROM departments dep
    LEFT JOIN doctors d ON d.department_id = dep.id
    GROUP BY dep.id, dep.name, dep.description
    ORDER BY dep.name
")->fetchAll();

$totalDoctors = array_sum(
    array_column($departments, 'total_doctors')
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Departments | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">

<style>
.department-grid {
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(260px,1fr));
    gap:22px;
    margin-top:25px;
}
.department-card {
    background:white;
    padding:24px;
    border:1px solid #e2e8f0;
    border-radius:14px;
    box-shadow:0 3px 12px rgba(0,0,0,.04);
}
.department-icon {
    background:#e0f2fe;
    color:#176b87;
    width:55px;
    height:55px;
    display:grid;
    place-items:center;
    font-size:28px;
    border-radius:12px;
    margin-bottom:16px;
}
.department-card h3 {
    color:#102b46;
    margin:10px 0;
}
.department-description {
    color:#64748b;
    min-height:55px;
    overflow-wrap:anywhere;
}
.department-actions {
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin-top:20px;
}
.department-count {
    color:#176b87;
    font-weight:600;
    padding:12px 0;
    border-top:1px solid #e2e8f0;
}
</style>
</head>

<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">
    <h1>Department Management</h1>
    <p>Manage hospital departments and assigned specialists.</p>
</section>

<div class="stats-grid">

    <div class="stat-card">
        <div class="stat-label">Total Departments</div>
        <div class="stat-number blue">
            <?= count($departments) ?>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-label">Assigned Doctors</div>
        <div class="stat-number green">
            <?= (int)$totalDoctors ?>
        </div>
    </div>

</div>

<div style="display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-top:25px">

    <h2>Hospital Departments</h2>

    <a class="hms-btn" href="/departments/manage.php">
        + Add Department
    </a>

</div>

<?php if (isset($_GET['saved'])): ?>

<p style="background:#d1fae5;color:#047857;padding:15px;border-radius:8px">
    Department saved successfully.
</p>

<?php endif; ?>

<div class="department-grid">

<?php foreach ($departments as $department): ?>

<div class="department-card">

    <div class="department-icon">&#127973;</div>

    <h3><?= e($department['name']) ?></h3>

    <p class="department-description">
        <?= e($department['description'] ?? 'No description available.') ?>
    </p>

    <div class="department-count">
        <?= (int)$department['total_doctors'] ?>
        Assigned Doctor(s)
    </div>

    <div class="department-actions">

        <a class="hms-btn"
           href="/departments/view.php?id=<?= (int)$department['id'] ?>">
            View Doctors
        </a>

        <a class="hms-btn hms-btn-secondary"
           href="/departments/manage.php?id=<?= (int)$department['id'] ?>">
            Edit
        </a>

    </div>

</div>

<?php endforeach; ?>

</div>

<footer class="hms-footer">
Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
