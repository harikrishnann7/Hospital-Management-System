<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth.php';
require_role(['admin', 'receptionist']);

$pdo = require __DIR__ . '/../../app/config/database.php';

$statuses = [
    'scheduled',
    'confirmed',
    'completed',
    'cancelled',
    'no_show'
];

$status = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

$status = is_string($status) ? $status : '';
$search = is_string($search) ? trim($search) : '';

$sql = "
SELECT a.id,
       a.appointment_date,
       a.appointment_time,
       a.reason,
       a.status,
       p.full_name AS patient_name,
       p.patient_code,
       u.full_name AS doctor_name,
       dep.name AS department
FROM appointments a
JOIN patients p ON p.id = a.patient_id
JOIN doctors d ON d.id = a.doctor_id
JOIN users u ON u.id = d.user_id
LEFT JOIN departments dep ON dep.id = d.department_id
WHERE 1=1
";

$params = [];

if (in_array($status, $statuses, true)) {
    $sql .= " AND a.status = :status";
    $params['status'] = $status;
}

if ($search !== '') {
    $sql .= " AND (
        p.full_name LIKE :patient
        OR u.full_name LIKE :doctor
        OR p.patient_code LIKE :code
    )";

    $params['patient'] = "%$search%";
    $params['doctor'] = "%$search%";
    $params['code'] = "%$search%";
}

$sql .= "
ORDER BY a.appointment_date DESC,
         a.appointment_time DESC
LIMIT 100
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$appointments = $stmt->fetchAll();

$counts = array_fill_keys($statuses, 0);

foreach ($pdo->query("
    SELECT status, COUNT(*) AS total
    FROM appointments
    GROUP BY status
") as $row) {
    $counts[$row['status']] = (int)$row['total'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Appointments | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">

<style>
.toolbar {
    display:flex;
    flex-wrap:wrap;
    gap:12px;
    margin:20px 0;
}
.toolbar input,
.toolbar select {
    padding:12px;
    border:1px solid #cbd5e1;
    border-radius:8px;
    background:white;
}
.appointment-status {
    display:inline-block;
    padding:6px 10px;
    border-radius:6px;
    font-size:12px;
    font-weight:600;
}
.scheduled {
    background:#dbeafe;
    color:#1d4ed8;
}
.confirmed {
    background:#e0e7ff;
    color:#4338ca;
}
.completed {
    background:#d1fae5;
    color:#047857;
}
.cancelled {
    background:#fee2e2;
    color:#b91c1c;
}
.no_show {
    background:#fef3c7;
    color:#92400e;
}
</style>
</head>

<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">
    <h1>Appointment Management</h1>
    <p>Schedule and monitor hospital consultations.</p>
</section>

<div class="stats-grid">

<?php foreach ($counts as $key => $count): ?>

<div class="stat-card">
    <div class="stat-label">
        <?= e(ucwords(str_replace('_', ' ', $key))) ?>
    </div>
    <div class="stat-number blue">
        <?= $count ?>
    </div>
</div>

<?php endforeach; ?>

</div>

<div class="hms-card">

<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:15px">
    <h2>Appointment Directory</h2>
    <a class="hms-btn" href="/appointments/create.php">
        + Book Appointment
    </a>
</div>

<?php if (isset($_GET['created'])): ?>
<p style="background:#d1fae5;color:#047857;padding:15px;border-radius:8px">
    Appointment booked successfully.
</p>
<?php endif; ?>

<?php if (isset($_GET['updated'])): ?>
<p style="background:#d1fae5;color:#047857;padding:15px;border-radius:8px">
    Appointment updated successfully.
</p>
<?php endif; ?>

<form method="GET" class="toolbar">

<input type="search" name="search"
       placeholder="Patient or doctor name"
       value="<?= e($search) ?>">

<select name="status">
<option value="">All statuses</option>

<?php foreach ($statuses as $option): ?>

<option value="<?= e($option) ?>"
    <?= $status === $option ? 'selected' : '' ?>>
    <?= e(ucwords(str_replace('_',' ',$option))) ?>
</option>

<?php endforeach; ?>

</select>

<button class="hms-btn">Search</button>

<a class="hms-btn hms-btn-secondary"
   href="/appointments/index.php">Reset</a>

</form>

<div class="table-wrapper">

<table class="hms-table">

<thead>
<tr>
    <th>Appointment ID</th>
    <th>Patient</th>
    <th>Doctor</th>
    <th>Department</th>
    <th>Date</th>
    <th>Time</th>
    <th>Status</th>
    <th>Actions</th>
</tr>
</thead>

<tbody>

<?php if (!$appointments): ?>
<tr>
    <td colspan="8" style="text-align:center;padding:35px">
        No appointments found.
    </td>
</tr>
<?php endif; ?>

<?php foreach ($appointments as $appointment): ?>

<tr>
    <td>APT-<?= (int)$appointment['id'] ?></td>

    <td>
        <strong><?= e($appointment['patient_name']) ?></strong>
        <div class="stat-label">
            <?= e($appointment['patient_code']) ?>
        </div>
    </td>

    <td><?= e($appointment['doctor_name']) ?></td>

    <td><?= e($appointment['department'] ?? 'Unassigned') ?></td>

    <td><?= e($appointment['appointment_date']) ?></td>

    <td><?= e(date('h:i A', strtotime($appointment['appointment_time']))) ?></td>

    <td>
        <span class="appointment-status <?= e($appointment['status']) ?>">
            <?= e(ucwords(str_replace('_',' ',$appointment['status']))) ?>
        </span>
    </td>
    <td>
        <a class="hms-btn"
           href="/appointments/edit.php?id=<?= (int)$appointment['id'] ?>">
           <?= in_array($appointment['status'],
               ['completed','cancelled','no_show'], true)
               ? 'View' : 'Edit' ?>
        </a>
    </td>
</tr>

<?php endforeach; ?>

</tbody>
</table>
</div>

<p class="stat-label">Showing up to 100 matching appointments.</p>

</div>

<footer class="hms-footer">
    Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
