<?php
declare(strict_types=1);

require __DIR__.'/bootstrap.php';

$id = filter_var($_GET['id'] ?? 0,FILTER_VALIDATE_INT);
if ($id === false || $id < 0) {
    http_response_code(400);
    exit('Invalid prescription ID.');
}

$rx = [
    'medical_record_id'=>'',
    'medicine_name'=>'',
    'dosage'=>'',
    'frequency'=>'',
    'duration'=>'',
    'instructions'=>''
];

if ($id > 0) {

    $stmt = $pdo->prepare("
        SELECT * FROM prescriptions WHERE id=?
    ");

    $stmt->execute([$id]);
    $rx = $stmt->fetch();

    if (!$rx) {
        http_response_code(404);
        exit('Prescription not found.');
    }

    authorizedRecord($pdo,(int)$rx['medical_record_id']);

} elseif (isset($_GET['record_id'])) {

    $recordId = filter_var($_GET['record_id'],FILTER_VALIDATE_INT);

    if (!$recordId || $recordId < 1) {
        http_response_code(400);
        exit('Invalid medical record.');
    }

    authorizedRecord($pdo,$recordId);
    $rx['medical_record_id'] = $recordId;
}

$sql = "
SELECT m.id,p.full_name AS patient_name,
       u.full_name AS doctor_name
FROM medical_records m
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

$sql .= " ORDER BY m.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

$error = '';

$fields = [
    'medicine_name'=>150,
    'dosage'=>100,
    'frequency'=>100,
    'duration'=>100,
    'instructions'=>5000
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !verify_csrf_token($token)) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    if ($id === 0) {
        $rx['medical_record_id'] = filter_var(
            $_POST['medical_record_id'] ?? '',
            FILTER_VALIDATE_INT
        );
    }

    foreach ($fields as $field=>$limit) {

        $rx[$field] = is_string($_POST[$field] ?? null)
            ? trim($_POST[$field]) : '';

        if (mb_strlen($rx[$field]) > $limit) {
            $error = 'One or more fields exceed the allowed length.';
        }
    }

    if ($rx['medicine_name'] === '') {
        $error = 'Medicine name is required.';
    }

    $recordId = (int)$rx['medical_record_id'];

    if ($recordId < 1) {
        $error = 'Select a medical record.';
    }

    if ($error === '') {

        authorizedRecord($pdo,$recordId);

        try {

            if ($id > 0) {

                $stmt = $pdo->prepare("
                    UPDATE prescriptions
                    SET medicine_name=?,dosage=?,
                        frequency=?,duration=?,instructions=?
                    WHERE id=? AND medical_record_id=?
                ");

                $stmt->execute([
                    $rx['medicine_name'],
                    $rx['dosage'],
                    $rx['frequency'],
                    $rx['duration'],
                    $rx['instructions'],
                    $id,
                    $recordId
                ]);

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO prescriptions
                    (
                        medical_record_id,medicine_name,
                        dosage,frequency,duration,instructions
                    )
                    VALUES (?,?,?,?,?,?)
                ");

                $stmt->execute([
                    $recordId,
                    $rx['medicine_name'],
                    $rx['dosage'],
                    $rx['frequency'],
                    $rx['duration'],
                    $rx['instructions']
                ]);
            }

            header('Location: /prescriptions/index.php?saved=1');
            exit;

        } catch (PDOException $ex) {
            error_log('Prescription save failed: '.$ex->getCode());
            $error = 'Unable to save prescription.';
        }
    }
}

$title = $id > 0 ? 'Edit Prescription' : 'New Prescription';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">

<style>
.rx-form {
    max-width:900px;
    margin:auto;
}
.form-group {
    margin-bottom:20px;
}
.form-group label {
    display:block;
    font-weight:600;
    margin-bottom:8px;
}
.form-group input,
.form-group select,
.form-group textarea {
    width:100%;
    padding:13px;
    border:1px solid #cbd5e1;
    border-radius:8px;
    box-sizing:border-box;
    font:inherit;
}
.form-grid {
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(240px,1fr));
    gap:20px;
}
</style>
</head>
<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content rx-form">

<section class="welcome-banner">
<h1><?= e($title) ?></h1>
<p>Add medicine details to a patient medical record.</p>
</section>

<div class="hms-card">

<?php if ($error !== ''): ?>
<p style="background:#fee2e2;color:#991b1b;padding:15px;border-radius:8px">
<?= e($error) ?>
</p>
<?php endif; ?>

<form method="POST">

<input type="hidden" name="csrf_token"
value="<?= e(csrf_token()) ?>">

<div class="form-group">

<label>Medical Record *</label>

<select name="medical_record_id"
<?= $id>0?'disabled':'required' ?>>

<option value="">Select Medical Record</option>

<?php foreach ($records as $record): ?>

<option value="<?= (int)$record['id'] ?>"
<?= (int)$rx['medical_record_id']===(int)$record['id']?'selected':'' ?>>

MR-<?= (int)$record['id'] ?> |
<?= e($record['patient_name']) ?> |
<?= e($record['doctor_name']) ?>

</option>

<?php endforeach; ?>

</select>

</div>

<div class="form-group">

<label>Medicine Name *</label>

<input name="medicine_name"
maxlength="150"
value="<?= e($rx['medicine_name']) ?>"
required>

</div>

<div class="form-grid">

<?php foreach ([
    'dosage'=>'Dosage',
    'frequency'=>'Frequency',
    'duration'=>'Duration'
] as $field=>$label): ?>

<div class="form-group">

<label><?= e($label) ?></label>

<input name="<?= e($field) ?>"
maxlength="100"
value="<?= e($rx[$field]) ?>">

</div>

<?php endforeach; ?>

</div>

<div class="form-group">

<label>Special Instructions</label>

<textarea name="instructions"
rows="5"
maxlength="5000"><?= e($rx['instructions']) ?></textarea>

</div>

<button class="hms-btn" type="submit">
Save Prescription
</button>

<a class="hms-btn hms-btn-secondary"
href="/prescriptions/index.php">
Cancel
</a>

</form>

</div>

<footer class="hms-footer">
Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
