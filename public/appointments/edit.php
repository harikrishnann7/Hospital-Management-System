<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth.php';
require_role(['admin', 'receptionist']);

$pdo = require __DIR__ . '/../../app/config/database.php';

date_default_timezone_set('Asia/Kolkata');

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid appointment ID.');
}

$stmt = $pdo->prepare("
    SELECT a.*, p.full_name AS patient_name,
           p.patient_code
    FROM appointments a
    JOIN patients p ON p.id = a.patient_id
    WHERE a.id = ?
");

$stmt->execute([$id]);
$appointment = $stmt->fetch();

if (!$appointment) {
    http_response_code(404);
    exit('Appointment not found.');
}

$original = $appointment;

$transitions = [
    'scheduled' => ['scheduled','confirmed','cancelled','no_show','completed'],
    'confirmed' => ['confirmed','scheduled','completed','cancelled','no_show'],
    'completed' => ['completed'],
    'cancelled' => ['cancelled'],
    'no_show' => ['no_show']
];

$terminal = in_array(
    $original['status'],
    ['completed','cancelled','no_show'],
    true
);

$statuses = $transitions[$original['status']];

$stmt = $pdo->prepare("
    SELECT d.id, u.full_name,
           d.specialization, u.status
    FROM doctors d
    JOIN users u ON u.id = d.user_id
    WHERE (u.status = 'active' AND u.role = 'doctor')
       OR d.id = ?
    ORDER BY u.full_name
");

$stmt->execute([$original['doctor_id']]);
$doctors = $stmt->fetchAll();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !verify_csrf_token($token)) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    if ($terminal) {
        http_response_code(409);
        exit('This appointment is already closed.');
    }

    foreach ([
        'doctor_id',
        'appointment_date',
        'appointment_time',
        'reason',
        'status'
    ] as $field) {
        $value = $_POST[$field] ?? '';
        $appointment[$field] = is_string($value)
            ? trim($value) : '';
    }

    $doctorId = filter_var(
        $appointment['doctor_id'],
        FILTER_VALIDATE_INT
    );

    $doctorIds = array_map(
        'intval',
        array_column($doctors, 'id')
    );

    $dateTime = DateTime::createFromFormat(
        '!Y-m-d H:i',
        $appointment['appointment_date'].' '.
        $appointment['appointment_time']
    );

    $rescheduled =
        (int)$original['doctor_id'] !== $doctorId ||
        $original['appointment_date'] !==
            $appointment['appointment_date'] ||
        substr($original['appointment_time'],0,5) !==
            $appointment['appointment_time'];

    $active = in_array(
        $appointment['status'],
        ['scheduled','confirmed'],
        true
    );

    if (
        !in_array($doctorId, $doctorIds, true) ||
        !in_array($appointment['status'], $statuses, true) ||
        !$dateTime ||
        $dateTime->format('Y-m-d H:i') !==
            $appointment['appointment_date'].' '.
            $appointment['appointment_time'] ||
        mb_strlen($appointment['reason']) > 2000 ||
        ($rescheduled && (!$active || $dateTime <= new DateTime())) ||
        (in_array($appointment['status'], ['completed','no_show'], true)
            && $dateTime > new DateTime())
    ) {
        $error = 'Invalid appointment details, time or status.';
    } else {

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT *
                FROM appointments
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->execute([$id]);
            $current = $stmt->fetch();

            if (!$current) {
                throw new RuntimeException('Appointment unavailable');
            }

            foreach ([
                'doctor_id','appointment_date',
                'appointment_time','reason','status','updated_at'
            ] as $field) {
                if ((string)$current[$field] !==
                    (string)$original[$field]) {
                    throw new RuntimeException('Appointment changed');
                }
            }

            if ($active) {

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
            }

            $stmt = $pdo->prepare("
                UPDATE appointments
                SET doctor_id = ?,
                    appointment_date = ?,
                    appointment_time = ?,
                    reason = ?,
                    status = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $doctorId,
                $appointment['appointment_date'],
                $appointment['appointment_time'],
                $appointment['reason'] ?: null,
                $appointment['status'],
                $id
            ]);

            $pdo->commit();

            header('Location: /appointments/index.php?updated=1');
            exit;

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($ex instanceof PDOException &&
                (int)($ex->errorInfo[1] ?? 0) === 1062) {

                $error = 'The selected doctor already has an appointment at this time.';

            } else {

                error_log(
                    'Appointment update failed: '.$ex->getCode()
                );

                $error = 'Unable to update appointment. Reload the page and check doctor availability.';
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
<title>Edit Appointment | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">

<style>
.appointment-form {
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
    flex-wrap:wrap;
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

<main class="hms-content appointment-form">

<section class="welcome-banner">
    <h1>Edit Appointment</h1>
    <p>Appointment Reference: APT-<?= (int)$id ?></p>
</section>

<div class="hms-card">

<?php if ($error !== ''): ?>
<div class="error-message"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($terminal): ?>
<p>This appointment is closed and cannot be modified.</p>
<?php endif; ?>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">

<fieldset style="border:0;padding:0"
    <?= $terminal ? 'disabled' : '' ?>>

<div class="form-grid">

<div class="form-group">
<label>Patient Name</label>
<input type="text"
       value="<?= e($appointment['patient_name']) ?>"
       readonly>
</div>

<div class="form-group">
<label>Patient Code</label>
<input type="text"
       value="<?= e($appointment['patient_code']) ?>"
       readonly>
</div>

<div class="form-group">
<label>Assigned Doctor</label>

<select name="doctor_id" required>

<?php foreach ($doctors as $doctor): ?>

<option value="<?= (int)$doctor['id'] ?>"
    <?= (int)$doctor['id'] ===
        (int)$appointment['doctor_id']
        ? 'selected' : '' ?>>

    <?= e($doctor['full_name'].' - '.
          $doctor['specialization']) ?>

    <?= $doctor['status'] === 'inactive'
        ? ' (Inactive)' : '' ?>

</option>

<?php endforeach; ?>

</select>
</div>

<div class="form-group">
<label>Appointment Status</label>

<select name="status" required>

<?php foreach ($statuses as $status): ?>

<option value="<?= e($status) ?>"
    <?= $appointment['status'] === $status
        ? 'selected' : '' ?>>

    <?= e(ucwords(str_replace('_',' ',$status))) ?>

</option>

<?php endforeach; ?>

</select>
</div>

<div class="form-group">
<label>Appointment Date</label>
<input type="date"
       name="appointment_date"
       value="<?= e($appointment['appointment_date']) ?>"
       required>
</div>

<div class="form-group">
<label>Appointment Time (IST)</label>
<input type="time"
       name="appointment_time"
       value="<?= e(substr($appointment['appointment_time'],0,5)) ?>"
       required>
</div>

<div class="form-group full-width">
<label>Reason for Consultation</label>
<textarea name="reason"
          rows="5"
          maxlength="2000"><?= e($appointment['reason']) ?></textarea>
</div>

</div>

</fieldset>

<div class="form-actions">

<?php if (!$terminal): ?>
<button type="submit" class="hms-btn">
    Save Changes
</button>
<?php endif; ?>

<a class="hms-btn hms-btn-secondary"
   href="/appointments/index.php">
    Back to Appointments
</a>

</div>

</form>
</div>

<footer class="hms-footer">
Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
