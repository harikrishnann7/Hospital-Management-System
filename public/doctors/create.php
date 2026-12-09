<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth.php';
require_role(['admin']);

$pdo = require __DIR__ . '/../../app/config/database.php';

$departments = $pdo->query(
    "SELECT id, name FROM departments ORDER BY name"
)->fetchAll();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $license = trim($_POST['license_number'] ?? '');
    $specialization = trim($_POST['specialization'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $department = (int) ($_POST['department_id'] ?? 0);
    $fee = trim($_POST['consultation_fee'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!hash_equals(csrf_token(), (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    $departmentIds = array_map('intval', array_column($departments, 'id'));

    if (
        $name === '' ||
        mb_strlen($name) > 120 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 190 ||
        $license === '' ||
        mb_strlen($license) > 80 ||
        mb_strlen($specialization) > 120 ||
        mb_strlen($phone) > 25 ||
        !in_array($department, $departmentIds, true) ||
        !preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $fee) ||
        strlen($password) < 12 ||
        strlen($password) > 72
    ) {
        $error = 'Please enter valid details and a password of 12–72 bytes.';
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO users
                (full_name, email, password_hash, role, status)
                VALUES (?, ?, ?, 'doctor', 'active')
            ");

            $stmt->execute([
                $name,
                $email,
                password_hash($password, PASSWORD_DEFAULT)
            ]);

            $userId = $pdo->lastInsertId();

            $stmt = $pdo->prepare("
                INSERT INTO doctors
                (user_id, department_id, license_number,
                 specialization, phone, consultation_fee)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $userId,
                $department,
                $license,
                $specialization,
                $phone,
                $fee
            ]);

            $pdo->commit();

            header('Location: /doctors/index.php?created=1');
            exit;

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('HMS doctor registration failed: ' . $ex->getCode());

            $error = 'Registration failed. Check for duplicate email or license number.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Add Doctor | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">

<style>
.doctor-form {
    max-width: 950px;
    margin: auto;
}
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}
.form-group label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 8px;
}
.form-group input,
.form-group select {
    width: 100%;
    padding: 13px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #fff;
    font-size: 14px;
}
.form-group input:focus,
.form-group select:focus {
    outline: 2px solid #176b87;
}
.form-actions {
    display: flex;
    gap: 12px;
    margin-top: 25px;
}
.error-message {
    background: #fee2e2;
    color: #991b1b;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}
@media(max-width:700px) {
    .form-grid {
        grid-template-columns: 1fr;
    }
}
</style>
</head>
<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content doctor-form">

<section class="welcome-banner">
    <h1>Register New Doctor</h1>
    <p>Create a doctor profile and hospital login account.</p>
</section>

<div class="hms-card">

<h2>Professional Information</h2>

<?php if ($error !== ''): ?>
<div class="error-message"><?= e($error) ?></div>
<?php endif; ?>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">

<div class="form-grid">

<div class="form-group">
<label>Doctor Full Name</label>
<input type="text" name="full_name"
       placeholder="Dr. Example Kumar"
       maxlength="120" required>
</div>

<div class="form-group">
<label>Email Address</label>
<input type="email" name="email"
       placeholder="doctor@example.com"
       maxlength="190" required>
</div>

<div class="form-group">
<label>Medical License Number</label>
<input type="text" name="license_number"
       placeholder="DEMO-MED-001"
       maxlength="80" required>
</div>

<div class="form-group">
<label>Department</label>
<select name="department_id" required>
<option value="">Select department</option>
<?php foreach ($departments as $department): ?>
<option value="<?= (int)$department['id'] ?>">
    <?= e($department['name']) ?>
</option>
<?php endforeach; ?>
</select>
</div>

<div class="form-group">
<label>Specialization</label>
<input type="text" name="specialization"
       placeholder="Cardiologist"
       maxlength="120" required>
</div>

<div class="form-group">
<label>Phone Number</label>
<input type="tel" name="phone"
       maxlength="25"
       placeholder="Contact number">
</div>

<div class="form-group">
<label>Consultation Fee (INR)</label>
<input type="number" name="consultation_fee"
       min="0" max="99999999.99"
       step="0.01" value="500" required>
</div>

<div class="form-group">
<label>Doctor Login Password</label>
<input type="password" name="password"
       minlength="12" maxlength="72"
       autocomplete="new-password"
       placeholder="Minimum 12 characters" required>
</div>

</div>

<div class="form-actions">
<button type="submit" class="hms-btn">
    Register Doctor
</button>

<a class="hms-btn hms-btn-secondary"
   href="/doctors/index.php">Cancel</a>
</div>

</form>
</div>

<footer class="hms-footer">
Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
