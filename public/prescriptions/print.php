<?php
declare(strict_types=1);

require __DIR__.'/bootstrap.php';

$id = filter_var(
    $_GET['record_id'] ?? '',
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid medical record.');
}

$record = authorizedRecord($pdo,$id);

$stmt = $pdo->prepare("
    SELECT * FROM prescriptions
    WHERE medical_record_id=?
    ORDER BY id
");

$stmt->execute([$id]);
$medicines = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Prescription MR-<?= $id ?> | HMS</title>

<style>
body {
    font-family:Arial,sans-serif;
    background:#f1f5f9;
    color:#102b46;
    margin:0;
    padding:30px;
}
.sheet {
    max-width:900px;
    margin:auto;
    background:white;
    padding:35px;
    border:1px solid #cbd5e1;
}
.header {
    border-bottom:3px solid #176b87;
    padding-bottom:20px;
}
table {
    border-collapse:collapse;
    width:100%;
    margin:25px 0;
}
td,th {
    border:1px solid #cbd5e1;
    padding:12px;
    text-align:left;
    overflow-wrap:anywhere;
}
th {
    background:#e0f2fe;
}
button,a {
    display:inline-block;
    padding:12px 20px;
    background:#176b87;
    color:white;
    border:0;
    border-radius:7px;
    text-decoration:none;
    cursor:pointer;
}
@media print {
    .no-print {display:none;}
    body {background:white;padding:0;}
    .sheet {border:0;padding:10px;}
}
</style>
</head>
<body>

<div class="sheet">

<div class="header">

<h1>Hospital Management System</h1>
<h2>Patient Prescription</h2>

<p>Medical Record: MR-<?= $id ?></p>
<p>DEMONSTRATION — NOT FOR CLINICAL USE</p>

</div>

<p><strong>Patient:</strong>
<?= e($record['patient_name']) ?></p>

<p><strong>Patient ID:</strong>
<?= e($record['patient_code']) ?></p>

<p><strong>Doctor:</strong>
<?= e($record['doctor_name']) ?></p>

<p><strong>Diagnosis:</strong>
<?= e($record['diagnosis']) ?></p>

<table>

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

<?php foreach ($medicines as $medicine): ?>

<tr>

<?php foreach ([
    'medicine_name','dosage','frequency',
    'duration','instructions'
] as $field): ?>

<td><?= nl2br(e($medicine[$field])) ?></td>

<?php endforeach; ?>

</tr>

<?php endforeach; ?>

<?php if (!$medicines): ?>
<tr><td colspan="5">No medicines prescribed.</td></tr>
<?php endif; ?>

</tbody>
</table>

<p>Generated on:
<?= date('d M Y',time()) ?></p>

<hr>

<p>Hospital Management System &copy; 2026 Harikrishnan S</p>

<div class="no-print">

<button onclick="window.print()">Print Prescription</button>

<a href="/prescriptions/index.php">Back</a>

<a href="/dashboard.php">HMS Home</a>

</div>

</div>
</body>
</html>
