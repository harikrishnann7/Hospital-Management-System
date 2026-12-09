<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth.php';

require_role(['admin', 'receptionist']);

$pdo = require __DIR__ . '/../../app/config/database.php';

$patientId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$patientId || $patientId < 1) {
    http_response_code(400);
    exit('Invalid patient ID.');
}

$stmt = $pdo->prepare("SELECT * FROM patients WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $patientId]);

$patient = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$patient) {
    http_response_code(404);
    exit('Patient not found.');
}

$errors = [];
$success = false;

$fields = [
    'full_name',
    'date_of_birth',
    'gender',
    'blood_group',
    'phone',
    'email',
    'address',
    'emergency_contact_name',
    'emergency_contact_phone'
];

$values = [];

foreach ($fields as $field) {
    $values[$field] = (string) ($patient[$field] ?? '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log("HMS DEBUG: Patient edit POST received");
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Invalid security token. Refresh the page and try again.');
    }

    foreach ($fields as $field) {
        $values[$field] = trim($_POST[$field] ?? '');
    }

    if ($values['full_name'] === '') {
        $errors[] = 'Full name is required.';
    } elseif (mb_strlen($values['full_name']) > 120) {
        $errors[] = 'Full name must not exceed 120 characters.';
    }

    if (!in_array(
        $values['gender'],
        ['male', 'female', 'other', 'unknown'],
        true
    )) {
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
        $errors[] = 'Emergency contact name must not exceed 120 characters.';
    }

    if ($values['date_of_birth'] !== '') {
        $dob = DateTime::createFromFormat('!Y-m-d', $values['date_of_birth']);

        if (
            !$dob ||
            $dob->format('Y-m-d') !== $values['date_of_birth'] ||
            $dob > new DateTime('today')
        ) {
            $errors[] = 'Enter a valid date of birth that is not in the future.';
        }
    }

    $allowedBloodGroups = [
        '', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'
    ];

    if (!in_array($values['blood_group'], $allowedBloodGroups, true)) {
        $errors[] = 'Invalid blood group selection.';
    }

    if (!$errors) {
        try {
            $sql = "UPDATE patients SET
                full_name = :full_name,
                date_of_birth = :date_of_birth,
                gender = :gender,
                blood_group = :blood_group,
                phone = :phone,
                email = :email,
                address = :address,
                emergency_contact_name = :emergency_contact_name,
                emergency_contact_phone = :emergency_contact_phone
                WHERE id = :id";

            $update = $pdo->prepare($sql);

            $update->execute([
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
                'id' => $patientId
            ]);

            header('Location: /patients/view.php?id=' . $patientId . '&updated=1');
            exit;

        } catch (PDOException $e) {
            error_log('Patient update error: ' . $e->getMessage());
            $errors[] = 'Unable to update patient. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Edit Patient | HMS</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >
</head>

<body class="bg-light">
<?php require '/var/www/hms/app/views/navigation.php'; ?>

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Edit Patient</h2>

        <a href="/patients/index.php" class="btn btn-secondary">
            Back to Patients
        </a>
    </div>

    <div class="card shadow-sm border-0">

        <div class="card-header bg-primary text-white">
            Patient Code: <?= e($patient['patient_code']) ?>
        </div>

        <div class="card-body">

            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <h5 class="mb-3">Patient Information</h5>

                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="form-label">Full Name *</label>
                        <input
                            type="text"
                            name="full_name"
                            class="form-control"
                            maxlength="120"
                            value="<?= e($values['full_name']) ?>"
                            required
                        >
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Date of Birth</label>
                        <input
                            type="date"
                            name="date_of_birth"
                            class="form-control"
                            max="<?= date('Y-m-d') ?>"
                            value="<?= e($values['date_of_birth']) ?>"
                        >
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Gender</label>
                        <select name="gender" class="form-select">
                            <?php
                            $genders = [
                                'unknown' => 'Not specified',
                                'male' => 'Male',
                                'female' => 'Female',
                                'other' => 'Other'
                            ];
                            ?>

                            <?php foreach ($genders as $key => $label): ?>
                                <option
                                    value="<?= e($key) ?>"
                                    <?= $values['gender'] === $key ? 'selected' : '' ?>
                                >
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Blood Group</label>
                        <select name="blood_group" class="form-select">
                            <option value="">Select blood group</option>

                            <?php foreach (
                                ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']
                                as $group
                            ): ?>
                                <option
                                    value="<?= e($group) ?>"
                                    <?= $values['blood_group'] === $group ? 'selected' : '' ?>
                                >
                                    <?= e($group) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Phone</label>
                        <input
                            type="text"
                            name="phone"
                            class="form-control"
                            maxlength="25"
                            value="<?= e($values['phone']) ?>"
                        >
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Email</label>
                        <input
                            type="email"
                            name="email"
                            class="form-control"
                            maxlength="190"
                            value="<?= e($values['email']) ?>"
                        >
                    </div>

                    <div class="col-12">
                        <label class="form-label">Address</label>
                        <textarea
                            name="address"
                            class="form-control"
                            rows="3"
                        ><?= e($values['address']) ?></textarea>
                    </div>

                </div>

                <hr class="my-4">

                <h5 class="mb-3">Emergency Contact</h5>

                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="form-label">Contact Name</label>
                        <input
                            type="text"
                            name="emergency_contact_name"
                            class="form-control"
                            maxlength="120"
                            value="<?= e($values['emergency_contact_name']) ?>"
                        >
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Contact Phone</label>
                        <input
                            type="text"
                            name="emergency_contact_phone"
                            class="form-control"
                            maxlength="25"
                            value="<?= e($values['emergency_contact_phone']) ?>"
                        >
                    </div>

                </div>

                <hr class="my-4">

                <button type="submit" class="btn btn-primary">
                    Save Changes
                </button>

                <a
                    href="/patients/view.php?id=<?= (int) $patientId ?>"
                    class="btn btn-outline-secondary"
                >
                    Cancel
                </a>

            </form>

        </div>
    </div>

</div>

</body>
</html>
