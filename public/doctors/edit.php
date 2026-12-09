<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth.php';
require_role(['admin']);

$pdo = require __DIR__ . '/../../app/config/database.php';

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid doctor ID.');
}

$stmt = $pdo->prepare("
    SELECT d.*, u.full_name, u.email, u.status
    FROM doctors d
    JOIN users u ON u.id = d.user_id
    WHERE d.id = ? AND u.role = 'doctor'
");

$stmt->execute([$id]);
$doctor = $stmt->fetch();

if (!$doctor) {
    http_response_code(404);
    exit('Doctor not found.');
}

$departments = $pdo->query("
    SELECT id, name
    FROM departments
    ORDER BY name
")->fetchAll();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !verify_csrf_token($token)) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    $fields = [
        'full_name',
        'email',
        'license_number',
        'specialization',
        'phone',
        'consultation_fee',
        'department_id',
        'status'
    ];

    foreach ($fields as $field) {
        $value = $_POST[$field] ?? '';
        $doctor[$field] = is_string($value)
            ? trim($value) : '';
    }

    $departmentIds = array_map(
        'intval',
        array_column($departments, 'id')
    );

    if (
        $doctor['full_name'] === '' ||
        mb_strlen($doctor['full_name']) > 120 ||
        !filter_var($doctor['email'], FILTER_VALIDATE_EMAIL) ||
        strlen($doctor['email']) > 190 ||
        $doctor['license_number'] === '' ||
        mb_strlen($doctor['license_number']) > 80 ||
        mb_strlen($doctor['specialization']) > 120 ||
        mb_strlen($doctor['phone']) > 25 ||
        !ctype_digit($doctor['department_id']) ||
        !in_array((int)$doctor['department_id'], $departmentIds, true) ||
        !preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $doctor['consultation_fee']) ||
        !in_array($doctor['status'], ['active','inactive'], true)
    ) {
        $error = 'Please enter valid doctor information.';
    } else {

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE users
                SET full_name = ?,
                    email = ?,
                    status = ?
                WHERE id = ? AND role = 'doctor'
            ");

            $stmt->execute([
                $doctor['full_name'],
                $doctor['email'],
                $doctor['status'],
                $doctor['user_id']
            ]);

            $stmt = $pdo->prepare("
                UPDATE doctors
                SET department_id = ?,
                    license_number = ?,
                    specialization = ?,
                    phone = ?,
                    consultation_fee = ?
                WHERE id = ?
            ");

            $stmt->execute([
                (int)$doctor['department_id'],
                $doctor['license_number'],
                $doctor['specialization'],
                $doctor['phone'],
                $doctor['consultation_fee'],
                $id
            ]);

            $pdo->commit();

            header('Location: /doctors/index.php?updated=1');
            exit;

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Doctor update failed: ' . $ex->getCode()
            );

            $error = 'Unable to update doctor. Check for duplicate email or license number.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Edit Doctor | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">

<style>
.doctor-form {
    max-width: 950px;
    margin: auto;
}
.form-grid {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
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
    background: white;
    font-size: 14px;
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
    <h1>Edit Doctor Information</h1>
    <p>Update professional details and account status.</p>
</section>

<div class="hms-card">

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
       maxlength="120"
       value="<?= e($doctor['full_name']) ?>" required>
</div>

<div class="form-group">
<label>Email Address</label>
<input type="email" name="email"
       maxlength="190"
       value="<?= e($doctor['email']) ?>" required>
</div>

<div class="form-group">
<label>Medical License Number</label>
<input type="text" name="license_number"
       maxlength="80"
       value="<?= e($doctor['license_number']) ?>" required>
</div>

<div class="form-group">
<label>Department</label>
<select name="department_id" required>
<option value="">Select department</option>

<?php foreach ($departments as $department): ?>

<option value="<?= (int)$department['id'] ?>"
    <?= (int)$doctor['department_id'] ===
        (int)$department['id'] ? 'selected' : '' ?>>
    <?= e($department['name']) ?>
</option>

<?php endforeach; ?>

</select>
</div>

<div class="form-group">
<label>Specialization</label>
<input type="text" name="specialization"
       maxlength="120"
       value="<?= e($doctor['specialization']) ?>">
</div>

<div class="form-group">
<label>Phone Number</label>
<input type="tel" name="phone"
       maxlength="25"
       value="<?= e($doctor['phone']) ?>">
</div>

<div class="form-group">
<label>Consultation Fee (INR)</label>
<input type="number" name="consultation_fee"
       min="0" max="99999999.99" step="0.01"
       value="<?= e((string)$doctor['consultation_fee']) ?>"
       required>
</div>

<div class="form-group">
<label>Account Status</label>

<select name="status" required>

<option value="active"
    <?= $doctor['status'] === 'active'
        ? 'selected' : '' ?>>
    Active
</option>

<option value="inactive"
    <?= $doctor['status'] === 'inactive'
        ? 'selected' : '' ?>>
    Inactive
</option>

</select>
</div>

</div>

<div class="form-actions">

<button type="submit" class="hms-btn">
    Save Changes
</button>

<a class="hms-btn hms-btn-secondary"
   href="/doctors/index.php">
    Cancel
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
