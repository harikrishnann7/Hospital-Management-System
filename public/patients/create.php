<?php
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/config/database.php';
$pdo = require __DIR__ . '/../../app/config/database.php';

require_role(['admin', 'receptionist']);

$errors = [];

$values = [
    'full_name' => '',
    'date_of_birth' => '',
    'gender' => 'unknown',
    'blood_group' => '',
    'phone' => '',
    'email' => '',
    'address' => '',
    'emergency_contact_name' => '',
    'emergency_contact_phone' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Invalid security token. Please refresh the page.');
    }

    foreach ($values as $field => $default) {
        $values[$field] = trim($_POST[$field] ?? $default);
    }

    if ($values['full_name'] === '') {
        $errors[] = 'Full name is required.';
    } elseif (mb_strlen($values['full_name']) > 120) {
        $errors[] = 'Full name must not exceed 120 characters.';
    }

    $allowedGenders = ['male', 'female', 'other', 'unknown'];

    if (!in_array($values['gender'], $allowedGenders, true)) {
        $errors[] = 'Invalid gender selection.';
    }

    if ($values['email'] !== '' &&
        !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }

    if (strlen($values['email']) > 190) {
        $errors[] = 'Email must not exceed 190 characters.';
    }

    if (strlen($values['phone']) > 25) {
        $errors[] = 'Phone must not exceed 25 characters.';
    }

    if (strlen($values['emergency_contact_phone']) > 25) {
        $errors[] = 'Emergency contact phone must not exceed 25 characters.';
    }

    if (mb_strlen($values['emergency_contact_name']) > 120) {
        $errors[] = 'Emergency contact name is too long.';
    }

    if ($values['date_of_birth'] !== '') {
        $dob = DateTime::createFromFormat('!Y-m-d', $values['date_of_birth']);

        if (!$dob || $dob->format('Y-m-d') !== $values['date_of_birth']
            || $dob > new DateTime('today')) {
            $errors[] = 'Enter a valid date of birth that is not in the future.';
        }
    }

    if (strlen($values['blood_group']) > 5) {
        $errors[] = 'Invalid blood group.';
    }

    if (!$errors) {
        try {
            $patientCode = 'HMS-' . date('Ymd') . '-' .
                strtoupper(bin2hex(random_bytes(3)));

            $sql = "INSERT INTO patients (
                patient_code,
                full_name,
                date_of_birth,
                gender,
                blood_group,
                phone,
                email,
                address,
                emergency_contact_name,
                emergency_contact_phone,
                created_by
            ) VALUES (
                :patient_code,
                :full_name,
                :date_of_birth,
                :gender,
                :blood_group,
                :phone,
                :email,
                :address,
                :emergency_contact_name,
                :emergency_contact_phone,
                :created_by
            )";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                'patient_code' => $patientCode,
                'full_name' => $values['full_name'],
                'date_of_birth' => $values['date_of_birth'] ?: null,
                'gender' => $values['gender'],
                'blood_group' => $values['blood_group'] ?: null,
                'phone' => $values['phone'] ?: null,
                'email' => $values['email'] ?: null,
                'address' => $values['address'] ?: null,
                'emergency_contact_name' =>
                    $values['emergency_contact_name'] ?: null,
                'emergency_contact_phone' =>
                    $values['emergency_contact_phone'] ?: null,
                'created_by' => $_SESSION['user_id']
            ]);

            header('Location: /patients/index.php?registered=1');
            exit;

        } catch (PDOException $e) {
            error_log('Patient registration error: ' . $e->getMessage());
            $errors[] = 'Unable to register patient. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Register Patient | HMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
    <link href="/assets/css/style.css" rel="stylesheet">
</head>
<body>
<?php require '/var/www/hms/app/views/navigation.php'; ?>

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Register New Patient</h2>
        <a href="/dashboard.php" class="btn btn-secondary">
            HMS Dashboard
        </a>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" class="card shadow-sm">
        <div class="card-body">

            <input type="hidden" name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <h5 class="mb-3">Patient Information</h5>

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Full Name *</label>
                    <input type="text" name="full_name"
                           class="form-control" maxlength="120"
                           value="<?= e($values['full_name']) ?>"
                           required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Date of Birth</label>
                    <input type="date" name="date_of_birth"
                           class="form-control"
                           max="<?= date('Y-m-d') ?>"
                           value="<?= e($values['date_of_birth']) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Gender</label>
                    <select name="gender" class="form-select">
                        <option value="unknown"
                            <?= $values['gender'] === 'unknown' ? 'selected' : '' ?>>
                            Not specified
                        </option>
                        <option value="male"
                            <?= $values['gender'] === 'male' ? 'selected' : '' ?>>
                            Male
                        </option>
                        <option value="female"
                            <?= $values['gender'] === 'female' ? 'selected' : '' ?>>
                            Female
                        </option>
                        <option value="other"
                            <?= $values['gender'] === 'other' ? 'selected' : '' ?>>
                            Other
                        </option>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Blood Group</label>
                    <select name="blood_group" class="form-select">
                        <option value="">Select blood group</option>
                        <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $group): ?>
                            <option value="<?= e($group) ?>"
                                <?= $values['blood_group'] === $group ? 'selected' : '' ?>>
                                <?= e($group) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone"
                           class="form-control" maxlength="25"
                           value="<?= e($values['phone']) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Email</label>
                    <input type="email" name="email"
                           class="form-control" maxlength="190"
                           value="<?= e($values['email']) ?>">
                </div>

                <div class="col-12">
                    <label class="form-label">Address</label>
                    <textarea name="address" class="form-control"
                              rows="3"><?= e($values['address']) ?></textarea>
                </div>

            </div>

            <hr class="my-4">

            <h5 class="mb-3">Emergency Contact</h5>

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Contact Name</label>
                    <input type="text" name="emergency_contact_name"
                           class="form-control" maxlength="120"
                           value="<?= e($values['emergency_contact_name']) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Contact Phone</label>
                    <input type="text" name="emergency_contact_phone"
                           class="form-control" maxlength="25"
                           value="<?= e($values['emergency_contact_phone']) ?>">
                </div>

            </div>

            <div class="mt-4">
                <button type="submit" class="btn btn-primary">
                    Register Patient
                </button>

                <a href="/patients/index.php" class="btn btn-outline-secondary">
                    Cancel
                </a>
            </div>

        </div>
    </form>

</div>

</body>
</html>
