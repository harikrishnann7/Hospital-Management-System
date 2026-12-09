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
    WHERE id=? AND role=? AND status='active'
");
$account->execute([$userId,$role]);

if (!$account->fetchColumn()) {
    http_response_code(403);
    exit('Access denied.');
}

$id = filter_var($_GET['id'] ?? '',FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid medical record ID.');
}

$sql = "
SELECT m.*,
       p.full_name AS patient_name,
       p.patient_code,
       u.full_name AS doctor_name,
       a.appointment_date,
       a.appointment_time
FROM medical_records m
JOIN patients p ON p.id=m.patient_id
JOIN doctors d ON d.id=m.doctor_id
JOIN users u ON u.id=d.user_id
LEFT JOIN appointments a ON a.id=m.appointment_id
WHERE m.id=?
";

$params = [$id];

if ($role === 'doctor') {
    $sql .= " AND d.user_id=?";
    $params[] = $userId;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$record = $stmt->fetch();

if (!$record) {
    http_response_code(404);
    exit('Medical record not found.');
}

$stmt = $pdo->prepare("
    SELECT medicine_name,dosage,frequency,duration,instructions
    FROM prescriptions
    WHERE medical_record_id=?
    ORDER BY id
");

$stmt->execute([$id]);
$prescriptions = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>View Medical Record | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">
<style>
.clinical-details {
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(260px,1fr));
    gap:20px;
}
.clinical-section {
    background:#f8fafc;
    padding:20px;
    border:1px solid #e2e8f0;
    border-radius:10px;
    overflow-wrap:anywhere;
}
.clinical-section h3 {
    color:#176b87;
}
</style>
</head>
<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">

<h1>Medical Record MR-<?= str_pad((string)$id,5,'0',STR_PAD_LEFT) ?></h1>

<p><?= e($record['patient_name']) ?> |
<?= e($record['patient_code']) ?></p>

</section>

<div class="hms-card">

<div class="clinical-details">

<div class="clinical-section">
<h3>Patient Information</h3>
<p><?= e($record['patient_name']) ?></p>
<p><?= e($record['patient_code']) ?></p>
</div>

<div class="clinical-section">
<h3>Attending Doctor</h3>
<p><?= e($record['doctor_name']) ?></p>
</div>

<div class="clinical-section">
<h3>Appointment</h3>
<p><?= e($record['appointment_date'] ?? 'Not linked') ?></p>
<p><?= e($record['appointment_time']) ?></p>
</div>

<div class="clinical-section">
<h3>Recorded At</h3>
<p><?= e($record['recorded_at']) ?></p>
</div>

<?php foreach ([
    'symptoms'=>'Symptoms',
    'diagnosis'=>'Diagnosis',
    'treatment'=>'Treatment',
    'notes'=>'Clinical Notes'
] as $field=>$label): ?>

<div class="clinical-section">
<h3><?= e($label) ?></h3>
<p><?= nl2br(e($record[$field] ?: 'Not provided')) ?></p>
</div>

<?php endforeach; ?>

</div>

<div style="margin-top:25px;display:flex;gap:10px;flex-wrap:wrap">

<a class="hms-btn"
   href="/medical-records/manage.php?id=<?= $id ?>">
Edit Medical Record
</a>

<a class="hms-btn hms-btn-secondary"
   href="/medical-records/index.php">
Back to Medical Records
</a>

<a class="hms-btn hms-btn-secondary"
   href="/medical-records/index.php?search=<?= urlencode($record['patient_code']) ?>">
Patient Medical History
</a>

</div>
</div>

<div class="hms-card" style="margin-top:25px">

<h2>Prescriptions</h2>

<div style="display:flex;gap:10px;flex-wrap:wrap;margin:15px 0">

<a class="hms-btn"
href="/prescriptions/manage.php?record_id=<?= $id ?>">
+ Add Prescription
</a>

<a class="hms-btn hms-btn-secondary"
href="/prescriptions/print.php?record_id=<?= $id ?>">
Print Prescription
</a>

</div>

<?php if (!$prescriptions): ?>

<p>No prescriptions added to this medical record.</p>

<?php else: ?>

<div class="table-wrapper">
<table class="hms-table">
<thead>
<tr>
<th>Medicine</th>
<th>Dosage</th>
<th>Frequency</th>
<th>Duration</th>
<th>Instructions</th>
</tr>
</thead>
<tbody>

<?php foreach ($prescriptions as $prescription): ?>

<tr>
<?php foreach ([
    'medicine_name','dosage','frequency',
    'duration','instructions'
] as $field): ?>
<td><?= e($prescription[$field]) ?></td>
<?php endforeach; ?>
</tr>

<?php endforeach; ?>

</tbody>
</table>
</div>

<?php endif; ?>

</div>

<footer class="hms-footer">
Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
