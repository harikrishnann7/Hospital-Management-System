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

$id = 0;

if (isset($_GET['id'])) {
    $id = filter_var($_GET['id'],FILTER_VALIDATE_INT);

    if (!$id || $id < 1) {
        http_response_code(400);
        exit('Invalid record ID.');
    }
}

$doctorSql = "
SELECT d.id,u.full_name
FROM doctors d
JOIN users u ON u.id=d.user_id
WHERE u.status='active' AND u.role='doctor'
";

$doctorParams = [];

if ($role === 'doctor') {
    $doctorSql .= " AND d.user_id=?";
    $doctorParams[] = $userId;
}

$stmt = $pdo->prepare($doctorSql);
$stmt->execute($doctorParams);
$doctors = $stmt->fetchAll();

$doctorIds = array_map(
    'intval',
    array_column($doctors,'id')
);

$record = [
    'patient_id'=>'',
    'doctor_id'=>'',
    'appointment_id'=>'',
    'diagnosis'=>'',
    'symptoms'=>'',
    'treatment'=>'',
    'notes'=>''
];

if ($id > 0) {

    $stmt = $pdo->prepare("
        SELECT m.*,d.user_id
        FROM medical_records m
        JOIN doctors d ON d.id=m.doctor_id
        WHERE m.id=?
    ");

    $stmt->execute([$id]);
    $record = $stmt->fetch();

    if (!$record) {
        http_response_code(404);
        exit('Medical record not found.');
    }

    if ($role === 'doctor' &&
        (int)$record['user_id'] !== $userId) {
        http_response_code(403);
        exit('Access denied.');
    }
}

$patients = $pdo->query("
    SELECT id,patient_code,full_name
    FROM patients
    ORDER BY full_name
")->fetchAll();

$appointmentSql = "
SELECT a.id,a.patient_id,a.doctor_id,
       a.appointment_date,a.appointment_time,
       p.full_name AS patient_name,
       u.full_name AS doctor_name
FROM appointments a
JOIN patients p ON p.id=a.patient_id
JOIN doctors d ON d.id=a.doctor_id
JOIN users u ON u.id=d.user_id
LEFT JOIN medical_records m ON m.appointment_id=a.id
WHERE a.status='completed'
AND m.id IS NULL
";

$appointmentParams = [];

if ($role === 'doctor') {
    $appointmentSql .= " AND d.user_id=?";
    $appointmentParams[] = $userId;
}

$appointmentSql .= " ORDER BY a.appointment_date DESC";

$stmt = $pdo->prepare($appointmentSql);
$stmt->execute($appointmentParams);
$appointments = $stmt->fetchAll();

$error = '';
$title = $id > 0 ? 'Edit Medical Record' : 'New Medical Record';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !verify_csrf_token($token)) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    foreach (['diagnosis','symptoms','treatment','notes'] as $field) {
        $record[$field] = is_string($_POST[$field] ?? null)
            ? trim($_POST[$field]) : '';
    }

    if ($id === 0) {
        $record['patient_id'] = filter_var(
            $_POST['patient_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $record['doctor_id'] = filter_var(
            $_POST['doctor_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $rawAppointment = $_POST['appointment_id'] ?? '';

        $record['appointment_id'] = $rawAppointment === ''
            ? null
            : filter_var($rawAppointment,FILTER_VALIDATE_INT);
    }

    $patientId = (int)$record['patient_id'];
    $doctorId = (int)$record['doctor_id'];
    $appointmentId = $record['appointment_id'];

    $patientIds = array_map(
        'intval',
        array_column($patients,'id')
    );

    if ($record['diagnosis'] === '') {
        $error = 'Diagnosis is required.';
    }

    foreach (['diagnosis','symptoms','treatment','notes'] as $field) {
        if (mb_strlen($record[$field]) > 5000) {
            $error = 'Clinical fields must not exceed 5000 characters.';
        }
    }

    if ($id === 0 && $error === '') {

        if (!in_array($patientId,$patientIds,true)) {
            $error = 'Select a valid patient.';
        } elseif (!in_array($doctorId,$doctorIds,true)) {
            $error = 'Select an active authorized doctor.';
        } elseif ($appointmentId !== null &&
                  (!$appointmentId || $appointmentId < 1)) {
            $error = 'Invalid appointment.';
        }
    }

    if ($error === '') {

        try {

            $pdo->beginTransaction();

            if ($id > 0) {

                $stmt = $pdo->prepare("
                    UPDATE medical_records
                    SET diagnosis=?,symptoms=?,treatment=?,notes=?
                    WHERE id=?
                ");

                $stmt->execute([
                    $record['diagnosis'],
                    $record['symptoms'],
                    $record['treatment'],
                    $record['notes'],
                    $id
                ]);

            } else {

                $stmt = $pdo->prepare("
                    SELECT d.id
                    FROM doctors d
                    JOIN users u ON u.id=d.user_id
                    WHERE d.id=?
                    AND u.status='active'
                    AND u.role='doctor'
                    FOR UPDATE
                ");

                $stmt->execute([$doctorId]);

                if (!$stmt->fetchColumn()) {
                    throw new DomainException(
                        'The selected doctor is no longer active.'
                    );
                }

                if ($appointmentId !== null) {

                    $stmt = $pdo->prepare("
                        SELECT id FROM appointments
                        WHERE id=?
                        AND patient_id=?
                        AND doctor_id=?
                        AND status='completed'
                        FOR UPDATE
                    ");

                    $stmt->execute([
                        $appointmentId,
                        $patientId,
                        $doctorId
                    ]);

                    if (!$stmt->fetchColumn()) {
                        throw new DomainException(
                            'Appointment must be completed and match the patient and doctor.'
                        );
                    }
                }

                $stmt = $pdo->prepare("
                    INSERT INTO medical_records
                    (
                        patient_id,doctor_id,appointment_id,
                        diagnosis,symptoms,treatment,notes
                    )
                    VALUES (?,?,?,?,?,?,?)
                ");

                $stmt->execute([
                    $patientId,
                    $doctorId,
                    $appointmentId,
                    $record['diagnosis'],
                    $record['symptoms'],
                    $record['treatment'],
                    $record['notes']
                ]);
            }

            $pdo->commit();

            header('Location: /medical-records/index.php?saved=1');
            exit;

        } catch (DomainException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $ex->getMessage();

        } catch (PDOException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ((int)($ex->errorInfo[1] ?? 0) === 1062) {
                $error = 'A medical record already exists for this appointment.';
            } else {
                error_log('Medical record save failed: '.$ex->getCode());
                $error = 'Unable to save medical record.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">

<style>
.clinical-form {
    max-width:1000px;
    margin:auto;
}
.form-group {
    margin-bottom:22px;
}
.form-group label {
    display:block;
    font-weight:600;
    margin-bottom:8px;
}
.form-group select,
.form-group textarea {
    width:100%;
    padding:13px;
    border:1px solid #cbd5e1;
    border-radius:8px;
    font:inherit;
    box-sizing:border-box;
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

<main class="hms-content clinical-form">

<section class="welcome-banner">
<h1><?= e($title) ?></h1>
<p>Maintain patient clinical and treatment information.</p>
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

<?php if ($id === 0): ?>

<div class="form-grid">

<div class="form-group">
<label>Patient *</label>

<select name="patient_id" required>
<option value="">Select Patient</option>

<?php foreach ($patients as $patient): ?>
<option value="<?= (int)$patient['id'] ?>"
<?= (int)$record['patient_id']===(int)$patient['id'] ? 'selected':'' ?>>
<?= e($patient['full_name']) ?>
(<?= e($patient['patient_code']) ?>)
</option>
<?php endforeach; ?>

</select>
</div>

<div class="form-group">
<label>Doctor *</label>

<select name="doctor_id" required>
<option value="">Select Doctor</option>

<?php foreach ($doctors as $doctor): ?>
<option value="<?= (int)$doctor['id'] ?>"
<?= (int)$record['doctor_id']===(int)$doctor['id'] ? 'selected':'' ?>>
<?= e($doctor['full_name']) ?>
</option>
<?php endforeach; ?>

</select>
</div>

</div>

<div class="form-group">
<label>Linked Appointment (Optional)</label>

<select name="appointment_id">
<option value="">No linked appointment</option>

<?php foreach ($appointments as $appointment): ?>
<option value="<?= (int)$appointment['id'] ?>"
<?= (int)$record['appointment_id']===(int)$appointment['id'] ? 'selected':'' ?>>
<?= e($appointment['patient_name']) ?> |
<?= e($appointment['doctor_name']) ?> |
<?= e($appointment['appointment_date']) ?> |
<?= e($appointment['appointment_time']) ?>
</option>
<?php endforeach; ?>

</select>

<small>Only completed appointments without an existing medical record are listed.</small>

</div>

<?php else: ?>

<p>Patient, doctor and appointment associations are preserved during editing.</p>

<?php endif; ?>

<?php foreach ([
    'symptoms'=>'Symptoms',
    'diagnosis'=>'Diagnosis',
    'treatment'=>'Treatment',
    'notes'=>'Additional Clinical Notes'
] as $field=>$label): ?>

<div class="form-group">

<label for="<?= e($field) ?>">
<?= e($label) ?><?= $field==='diagnosis'?' *':'' ?>
</label>

<textarea id="<?= e($field) ?>"
          name="<?= e($field) ?>"
          rows="4"
          maxlength="5000"
          <?= $field==='diagnosis'?'required':'' ?>
><?= e($record[$field]) ?></textarea>

</div>

<?php endforeach; ?>

<button type="submit" class="hms-btn">
Save Medical Record
</button>

<a class="hms-btn hms-btn-secondary"
   href="/medical-records/index.php">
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
