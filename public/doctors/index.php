<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth.php';
require_role(['admin']);

$pdo = require __DIR__ . '/../../app/config/database.php';

$search = trim($_GET['search'] ?? '');

$sql = "
SELECT d.id, u.full_name, u.email, u.status,
       d.license_number, d.specialization,
       d.phone, d.consultation_fee,
       dep.name AS department
FROM doctors d
JOIN users u ON u.id = d.user_id
LEFT JOIN departments dep ON dep.id = d.department_id
";

$params = [];

if ($search !== '') {
    $sql .= " WHERE u.full_name LIKE :name
              OR d.specialization LIKE :specialization
              OR d.license_number LIKE :license";

    $params = [
        'name' => "%$search%",
        'specialization' => "%$search%",
        'license' => "%$search%"
    ];
}

$sql .= " ORDER BY d.id DESC LIMIT 100";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$doctors = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Doctor Management | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">
<style>
.search-input {
    padding: 12px;
    border: 1px solid #dbe3eb;
    border-radius: 8px;
    width: min(350px, 100%);
}
.toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin: 20px 0;
}
.status-active {
    color: #047857;
    background: #d1fae5;
    padding: 6px 10px;
    border-radius: 6px;
}
.status-inactive {
    color: #b91c1c;
    background: #fee2e2;
    padding: 6px 10px;
    border-radius: 6px;
}
</style>
</head>
<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">
    <h1>Doctor Management</h1>
    <p>Manage hospital doctors and medical specialists.</p>
</section>

<div class="hms-card">

<div style="display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap">
<h2>Doctor Directory</h2>
<a class="hms-btn" href="/doctors/create.php">
    + Add Doctor
</a>
</div>

<?php if (isset($_GET['created'])): ?>
<div style="background:#d1fae5;color:#047857;padding:15px;border-radius:8px">
    Doctor registered successfully.
</div>
<?php endif; ?>

<?php if (isset($_GET['updated'])): ?>
<div style="background:#d1fae5;color:#047857;padding:15px;border-radius:8px">
    Doctor information updated successfully.
</div>
<?php endif; ?>

<form method="GET" class="toolbar">
    <input class="search-input"
           type="search"
           name="search"
           placeholder="Search name, specialization or license"
           value="<?= e($search) ?>">

    <button class="hms-btn">Search</button>

    <a class="hms-btn hms-btn-secondary"
       href="/doctors/index.php">Reset</a>
</form>

<div class="table-wrapper">
<table class="hms-table">
<thead>
<tr>
    <th>Doctor</th>
    <th>Department</th>
    <th>Specialization</th>
    <th>License</th>
    <th>Phone</th>
    <th>Consultation Fee</th>
    <th>Status</th>
    <th>Actions</th>
</tr>
</thead>
<tbody>

<?php if (!$doctors): ?>
<tr>
    <td colspan="8" style="text-align:center;padding:35px">
        No doctors registered yet.
    </td>
</tr>
<?php endif; ?>

<?php foreach ($doctors as $doctor): ?>
<tr>
    <td>
        <strong><?= e($doctor['full_name']) ?></strong>
        <div class="stat-label">
            <?= e($doctor['email']) ?>
        </div>
    </td>
    <td><?= e($doctor['department'] ?? 'Unassigned') ?></td>
    <td><?= e($doctor['specialization']) ?></td>
    <td><?= e($doctor['license_number']) ?></td>
    <td><?= e($doctor['phone']) ?></td>
    <td>
        &#8377;<?= number_format((float)$doctor['consultation_fee'], 2) ?>
    </td>
    <td>
        <span class="<?= $doctor['status'] === 'active'
            ? 'status-active' : 'status-inactive' ?>">
            <?= e(ucfirst($doctor['status'])) ?>
        </span>
    </td>
    <td>
        <a class="hms-btn"
           href="/doctors/edit.php?id=<?= (int)$doctor['id'] ?>">
            Edit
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
