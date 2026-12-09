<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth.php';
require_role(['admin','doctor']);

$pdo = require __DIR__ . '/../../app/config/database.php';

header('Cache-Control: no-store');

$role = $_SESSION['user_role'];
$userId = (int)$_SESSION['user_id'];

$account = $pdo->prepare("
    SELECT id FROM users
    WHERE id = ? AND role = ? AND status = 'active'
");
$account->execute([$userId,$role]);

if (!$account->fetchColumn()) {
    http_response_code(403);
    exit('Access denied.');
}

$search = is_string($_GET['search'] ?? null)
    ? trim($_GET['search']) : '';

$sql = "
SELECT m.*,
       p.full_name AS patient_name,
       p.patient_code,
       u.full_name AS doctor_name
FROM medical_records m
JOIN patients p ON p.id = m.patient_id
JOIN doctors d ON d.id = m.doctor_id
JOIN users u ON u.id = d.user_id
WHERE 1=1
";

$params = [];

if ($role === 'doctor') {
    $sql .= " AND d.user_id = ?";
    $params[] = $userId;
}

if ($search !== '') {
    $sql .= " AND (
        p.full_name LIKE ?
        OR p.patient_code LIKE ?
        OR u.full_name LIKE ?
        OR m.diagnosis LIKE ?
    )";

    $term = '%'.$search.'%';

    array_push($params,$term,$term,$term,$term);
}

$sql .= " ORDER BY m.id DESC LIMIT 100";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

$countSql = "
SELECT COUNT(*) AS total,
       COUNT(DISTINCT m.patient_id) AS patients
FROM medical_records m
JOIN doctors d ON d.id = m.doctor_id
";

$countParams = [];

if ($role === 'doctor') {
    $countSql .= " WHERE d.user_id = ?";
    $countParams[] = $userId;
}

$stmt = $pdo->prepare($countSql);
$stmt->execute($countParams);
$stats = $stmt->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Medical Records | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">
<style>
.record-toolbar {
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:15px;
    margin:25px 0;
}
.record-search {
    display:flex;
    flex-wrap:wrap;
    gap:10px;
}
.record-search input {
    padding:12px;
    border:1px solid #cbd5e1;
    border-radius:8px;
    min-width:240px;
}
</style>
</head>
<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">
<h1>Medical Records</h1>
<p>Manage patient diagnoses, treatments and clinical history.</p>
</section>

<div class="stats-grid">

<div class="stat-card">
<div class="stat-label">Total Medical Records</div>
<div class="stat-number blue"><?= (int)$stats['total'] ?></div>
</div>

<div class="stat-card">
<div class="stat-label">Patients With Records</div>
<div class="stat-number green"><?= (int)$stats['patients'] ?></div>
</div>

</div>

<?php if (isset($_GET['saved'])): ?>
<p style="background:#d1fae5;color:#047857;padding:15px;border-radius:8px">
Medical record saved successfully.
</p>
<?php endif; ?>

<div class="record-toolbar">

<form method="GET" class="record-search">
<input type="search"
       name="search"
       placeholder="Search patient, doctor or diagnosis"
       value="<?= e($search) ?>">
<button class="hms-btn">Search</button>
<a class="hms-btn hms-btn-secondary"
   href="/medical-records/index.php">Reset</a>
</form>

<a class="hms-btn"
   href="/medical-records/manage.php">
+ New Medical Record
</a>

</div>

<div class="hms-card">
<div class="table-wrapper">

<table class="hms-table">
<thead>
<tr>
<th>Record ID</th>
<th>Patient</th>
<th>Doctor</th>
<th>Diagnosis</th>
<th>Recorded At</th>
<th>Actions</th>
</tr>
</thead>

<tbody>

<?php if (!$records): ?>
<tr>
<td colspan="6" style="text-align:center;padding:35px">
No medical records found.
</td>
</tr>
<?php endif; ?>

<?php foreach ($records as $record): ?>

<tr>
<td>MR-<?= str_pad((string)$record['id'],5,'0',STR_PAD_LEFT) ?></td>

<td>
<strong><?= e($record['patient_name']) ?></strong>
<br>
<small><?= e($record['patient_code']) ?></small>
</td>

<td><?= e($record['doctor_name']) ?></td>

<td><?= e(mb_strimwidth($record['diagnosis'],0,100,'...')) ?></td>

<td><?= e($record['recorded_at']) ?></td>

<td>
<a class="hms-btn"
   href="/medical-records/view.php?id=<?= (int)$record['id'] ?>">
View
</a>

<a class="hms-btn hms-btn-secondary"
   href="/medical-records/manage.php?id=<?= (int)$record['id'] ?>">
Edit
</a>
</td>

</tr>

<?php endforeach; ?>

</tbody>
</table>

</div>
<p>Showing up to 100 matching medical records.</p>
</div>

<footer class="hms-footer">
Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
