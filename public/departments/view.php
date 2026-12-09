<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth.php';
require_role(['admin']);

$pdo = require __DIR__ . '/../../app/config/database.php';

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid department ID.');
}

$stmt = $pdo->prepare("
    SELECT id, name, description
    FROM departments
    WHERE id = ?
");

$stmt->execute([$id]);
$department = $stmt->fetch();

if (!$department) {
    http_response_code(404);
    exit('Department not found.');
}

$stmt = $pdo->prepare("
    SELECT d.id,
           u.full_name,
           u.email,
           u.status,
           d.specialization,
           d.phone,
           d.consultation_fee
    FROM doctors d
    JOIN users u ON u.id = d.user_id
    WHERE d.department_id = ?
    ORDER BY u.full_name
");

$stmt->execute([$id]);
$doctors = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($department['name']) ?> | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">
</head>

<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">

    <h1><?= e($department['name']) ?></h1>

    <p><?= e($department['description']) ?></p>

</section>

<div class="hms-card">

<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">

    <h2>Assigned Doctors (<?= count($doctors) ?>)</h2>

    <a class="hms-btn"
       href="/departments/index.php">
        Back to Departments
    </a>

</div>

<div class="table-wrapper">

<table class="hms-table">

<thead>
<tr>
    <th>Doctor Name</th>
    <th>Specialization</th>
    <th>Email</th>
    <th>Phone</th>
    <th>Consultation Fee</th>
    <th>Status</th>
    <th>Action</th>
</tr>
</thead>

<tbody>

<?php if (!$doctors): ?>

<tr>
    <td colspan="7" style="text-align:center;padding:35px">
        No doctors assigned to this department.
    </td>
</tr>

<?php endif; ?>

<?php foreach ($doctors as $doctor): ?>

<tr>

    <td><?= e($doctor['full_name']) ?></td>

    <td><?= e($doctor['specialization']) ?></td>

    <td><?= e($doctor['email']) ?></td>

    <td><?= e($doctor['phone']) ?></td>

    <td>
        &#8377;<?= number_format((float)$doctor['consultation_fee'],2) ?>
    </td>

    <td style="color:<?= $doctor['status'] === 'active'
        ? '#047857' : '#b91c1c' ?>">
        <?= e(ucfirst($doctor['status'])) ?>
    </td>

    <td>
        <a class="hms-btn"
           href="/doctors/edit.php?id=<?= (int)$doctor['id'] ?>">
            Edit Doctor
        </a>
    </td>

</tr>

<?php endforeach; ?>

</tbody>
</table>

</div>
</div>

<footer class="hms-footer">
Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
