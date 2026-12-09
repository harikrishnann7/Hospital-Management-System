<?php
declare(strict_types=1);

require __DIR__.'/bootstrap.php';

$search = is_string($_GET['search'] ?? null)
    ? trim($_GET['search']) : '';

$sql = "
SELECT pr.*,
       p.full_name AS patient_name,
       p.patient_code,
       u.full_name AS doctor_name
FROM prescriptions pr
JOIN medical_records m ON m.id=pr.medical_record_id
JOIN patients p ON p.id=m.patient_id
JOIN doctors d ON d.id=m.doctor_id
JOIN users u ON u.id=d.user_id
WHERE 1=1
";

$params = [];

if ($role === 'doctor') {
    $sql .= " AND d.user_id=?";
    $params[] = $userId;
}

if ($search !== '') {
    $sql .= " AND (
        p.full_name LIKE ?
        OR p.patient_code LIKE ?
        OR u.full_name LIKE ?
        OR pr.medicine_name LIKE ?
    )";

    $term = '%'.$search.'%';
    array_push($params,$term,$term,$term,$term);
}

$sql .= " ORDER BY pr.id DESC LIMIT 100";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$prescriptions = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Prescriptions | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">
</head>
<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">
<h1>Prescription Management</h1>
<p>Manage patient medicines and treatment instructions.</p>
</section>

<div class="stats-grid">
<div class="stat-card">
<div class="stat-label">Matching Prescriptions (max 100)</div>
<div class="stat-number blue">
<?= count($prescriptions) ?>
</div>
</div>
</div>

<?php if (isset($_GET['saved'])): ?>
<p style="background:#d1fae5;color:#047857;padding:15px;border-radius:8px">
Prescription saved successfully.
</p>
<?php endif; ?>

<div style="display:flex;justify-content:space-between;gap:15px;flex-wrap:wrap;margin:25px 0">

<form method="GET" style="display:flex;gap:10px;flex-wrap:wrap">

<input type="search"
       name="search"
       placeholder="Search patient or medicine"
       value="<?= e($search) ?>"
       style="padding:12px;border:1px solid #cbd5e1;border-radius:8px">

<button class="hms-btn">Search</button>

<a class="hms-btn hms-btn-secondary"
href="/prescriptions/index.php">Reset</a>

</form>

<a class="hms-btn"
href="/prescriptions/manage.php">
+ New Prescription
</a>

</div>

<div class="hms-card">
<div class="table-wrapper">

<table class="hms-table">

<thead>
<tr>
<th>ID</th>
<th>Patient</th>
<th>Doctor</th>
<th>Medicine</th>
<th>Dosage</th>
<th>Frequency</th>
<th>Duration</th>
<th>Actions</th>
</tr>
</thead>

<tbody>

<?php if (!$prescriptions): ?>
<tr>
<td colspan="8" style="text-align:center;padding:35px">
No prescriptions available.
</td>
</tr>
<?php endif; ?>

<?php foreach ($prescriptions as $rx): ?>

<tr>

<td>RX-<?= (int)$rx['id'] ?></td>
<td><?= e($rx['patient_name']) ?></td>
<td><?= e($rx['doctor_name']) ?></td>
<td><?= e($rx['medicine_name']) ?></td>
<td><?= e($rx['dosage']) ?></td>
<td><?= e($rx['frequency']) ?></td>
<td><?= e($rx['duration']) ?></td>

<td>
<a class="hms-btn"
href="/prescriptions/manage.php?id=<?= (int)$rx['id'] ?>">
Edit
</a>

<a class="hms-btn hms-btn-secondary"
href="/prescriptions/print.php?record_id=<?= (int)$rx['medical_record_id'] ?>">
Print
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
