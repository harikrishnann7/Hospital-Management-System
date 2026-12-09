
<?php
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/config/database.php';

require_role(['admin', 'receptionist']);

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

function patientField($value): string
{
    return ($value !== null && $value !== '')
        ? e((string) $value)
        : 'Not provided';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Patient Details | HMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
    <link href="/assets/css/style.css" rel="stylesheet">
</head>
<body>
<?php require '/var/www/hms/app/views/navigation.php'; ?>

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Patient Details</h2>
        <a href="/patients/index.php" class="btn btn-secondary">
            Back to Patients
        </a>
    </div>

    <div class="card shadow-sm">

        <div class="card-header">
            <strong>Patient ID:</strong>
            <?= (int) $patient['id'] ?>

            <span class="ms-3">
                <strong>Patient Code:</strong>
                <?= patientField($patient['patient_code']) ?>
            </span>
        </div>

        <div class="card-body">

            <h4 class="mb-4">
                <?= patientField($patient['full_name']) ?>
            </h4>

            <h5>Personal Information</h5>
            <hr>

            <div class="row g-3">

                <div class="col-md-6">
                    <strong>Date of Birth</strong>
                    <p><?= patientField($patient['date_of_birth']) ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Gender</strong>
                    <p><?= patientField($patient['gender']) ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Blood Group</strong>
                    <p><?= patientField($patient['blood_group']) ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Phone</strong>
                    <p><?= patientField($patient['phone']) ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Email</strong>
                    <p><?= patientField($patient['email']) ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Address</strong>
                    <p><?= nl2br(patientField($patient['address'])) ?></p>
                </div>

            </div>

            <h5 class="mt-4">Emergency Contact</h5>
            <hr>

            <div class="row g-3">

                <div class="col-md-6">
                    <strong>Contact Name</strong>
                    <p><?= patientField($patient['emergency_contact_name']) ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Contact Phone</strong>
                    <p><?= patientField($patient['emergency_contact_phone']) ?></p>
                </div>

            </div>

            <h5 class="mt-4">Record Information</h5>
            <hr>

            <div class="row g-3">

                <div class="col-md-6">
                    <strong>Created At</strong>
                    <p><?= patientField($patient['created_at']) ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Last Updated</strong>
                    <p><?= patientField($patient['updated_at']) ?></p>
                </div>

            </div>

            <a href="/patients/edit.php?id=<?= (int) $patient['id'] ?>"
               class="btn btn-primary mt-3">
                Edit Patient
            </a>

        </div>
    </div>

</div>

</body>
</html>
