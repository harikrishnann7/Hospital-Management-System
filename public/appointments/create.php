<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth.php';
require_role(['admin', 'receptionist']);

$pdo = require __DIR__ . '/../../app/config/database.php';

date_default_timezone_set('Asia/Kolkata');

$patients = $pdo->query("
    SELECT id, patient_code, full_name
    FROM patients
    ORDER BY full_name
")->fetchAll();

$doctors = $pdo->query("
    SELECT d.id,
           u.full_name,
           d.specialization,
           d.consultation_fee
    FROM doctors d
    JOIN users u ON u.id = d.user_id
    WHERE u.status = 'active'
      AND u.role = 'doctor'
    ORDER BY u.full_name
")->fetchAll();

$error = '';

$values = [
    'patient_id' => '',
    'doctor_id' => '',
    'appointment_date' => date('Y-m-d'),
    'appointment_time' => '',
    'reason' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !verify_csrf_token($token)) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    foreach ($values as $key => $value) {
        $input = $_POST[$key] ?? '';
        $values[$key] = is_string($input) ? trim($input) : '';
    }

    $patientId = filter_var(
        $values['patient_id'],
        FILTER_VALIDATE_INT
    );

    $doctorId = filter_var(
        $values['doctor_id'],
        FILTER_VALIDATE_INT
    );

    $patientIds = array_map(
        'intval',
        array_column($patients, 'id')
    );

    $doctorIds = array_map(
        'intval',
        array_column($doctors, 'id')
    );

    $dateTime = DateTime::createFromFormat(
        '!Y-m-d H:i',
        $values['appointment_date'].' '.$values['appointment_time']
    );

    if (
        !in_array($patientId, $patientIds, true) ||
        !in_array($doctorId, $doctorIds, true) ||
        !$dateTime ||
        $dateTime->format('Y-m-d H:i') !==
            $values['appointment_date'].' '.$values['appointment_time'] ||
        $dateTime <= new DateTime() ||
        mb_strlen($values['reason']) > 2000
    ) {
        if (!in_array($patientId, $patientIds, true)) {
            $error = 'Invalid patient. Please select a registered patient.';
        } elseif (!in_array($doctorId, $doctorIds, true)) {
            $error = 'Invalid doctor. Please select an active doctor.';
        } elseif (!$dateTime) {
            $error = 'Invalid appointment date or time format.';
        } elseif ($dateTime->format('Y-m-d H:i') !==
            $values['appointment_date'].' '.$values['appointment_time']) {
            $error = 'Incorrect date or time format.';
        } elseif ($dateTime <= new DateTime()) {
            $error = 'Appointment time must be in the future. Current IST: '
                . date('d-m-Y h:i A');
        } elseif (mb_strlen($values['reason']) > 2000) {
            $error = 'Consultation reason exceeds 2000 characters.';
        } else {
            $error = 'Invalid appointment details.';
        }
    } else {

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT d.id
                FROM doctors d
                JOIN users u ON u.id = d.user_id
                WHERE d.id = ?
                  AND u.status = 'active'
                  AND u.role = 'doctor'
                FOR UPDATE
            ");

            $stmt->execute([$doctorId]);

            if (!$stmt->fetchColumn()) {
                throw new RuntimeException('Doctor unavailable');
            }

            $stmt = $pdo->prepare("
                INSERT INTO appointments
                (
                    patient_id,
                    doctor_id,
                    appointment_date,
                    appointment_time,
                    reason,
                    status,
                    created_by
                )
                VALUES (?, ?, ?, ?, ?, 'scheduled', ?)
            ");

            $stmt->execute([
                $patientId,
                $doctorId,
                $values['appointment_date'],
                $values['appointment_time'],
                $values['reason'] ?: null,
                $_SESSION['user_id']
            ]);

            $pdo->commit();

            header('Location: /appointments/index.php?created=1');
            exit;

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($ex instanceof PDOException &&
                (int)($ex->errorInfo[1] ?? 0) === 1062) {

                $error = 'This doctor already has an appointment at the selected time. Choose another time.';

            } else {
                error_log('HMS appointment booking failed: '.$ex->getCode());
                $error = 'Unable to book appointment. Check doctor availability and try again.';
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
<title>Book Appointment | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">

<style>
.booking-form {
    max-width:950px;
    margin:auto;
}
.form-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:22px;
}
.form-group label {
    display:block;
    font-weight:600;
    font-size:14px;
    margin-bottom:8px;
}
.form-group input,
.form-group select,
.form-group textarea {
    width:100%;
    padding:13px;
    border:1px solid #cbd5e1;
    border-radius:8px;
    background:white;
    font:inherit;
}
.full-width {
    grid-column:1/-1;
}
.form-actions {
    display:flex;
    gap:12px;
    margin-top:25px;
}
.error-message {
    background:#fee2e2;
    color:#991b1b;
    padding:15px;
    border-radius:8px;
    margin-bottom:20px;
}
@media(max-width:700px) {
    .form-grid {
        grid-template-columns:1fr;
    }
}
</style>
</head>

<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content booking-form">

<section class="welcome-banner">
    <h1>Book New Appointment</h1>
    <p>Schedule a consultation with a hospital doctor.</p>
</section>

<div class="hms-card">

<?php if ($error !== ''): ?>
<div class="error-message"><?= e($error) ?></div>
<?php endif; ?>

<?php if (!$patients || !$doctors): ?>
<div class="error-message">
    At least one registered patient and one active doctor
    are required before booking.
</div>
<?php endif; ?>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">

<div class="form-grid">

<div class="form-group">
<label>Select Patient</label>

<select name="patient_id" required>
<option value="">Choose patient</option>

<?php foreach ($patients as $patient): ?>

<option value="<?= (int)$patient['id'] ?>"
    <?= (string)$patient['id'] === $values['patient_id']
        ? 'selected' : '' ?>>

    <?= e($patient['full_name'].' - '.$patient['patient_code']) ?>

</option>

<?php endforeach; ?>

</select>
</div>

<div class="form-group">
<label>Select Doctor</label>

<select name="doctor_id" required>
<option value="">Choose doctor</option>

<?php foreach ($doctors as $doctor): ?>

<option value="<?= (int)$doctor['id'] ?>"
    <?= (string)$doctor['id'] === $values['doctor_id']
        ? 'selected' : '' ?>>

    <?= e($doctor['full_name'].' - '.$doctor['specialization']) ?>
    (&#8377;<?= e((string)$doctor['consultation_fee']) ?>)

</option>

<?php endforeach; ?>

</select>
</div>

<div class="form-group">
<label>Appointment Date</label>
<input type="date"
       name="appointment_date"
       min="<?= date('Y-m-d') ?>"
       value="<?= e($values['appointment_date']) ?>"
       required>
</div>

<div class="form-group">
<label>Appointment Time (IST)</label>
<input type="time"
       name="appointment_time"
       value="<?= e($values['appointment_time']) ?>"
       required>
</div>

<div class="form-group full-width">
<label>Reason for Consultation</label>
<textarea name="reason"
          rows="5"
          maxlength="2000"
          placeholder="Enter reason for appointment"><?= e($values['reason']) ?></textarea>
</div>

</div>

<div class="form-actions">

<button type="submit" class="hms-btn"
    <?= (!$patients || !$doctors) ? 'disabled' : '' ?>>
    Book Appointment
</button>

<a class="hms-btn hms-btn-secondary"
   href="/appointments/index.php">Cancel</a>

</div>

</form>
</div>

<footer class="hms-footer">
Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
