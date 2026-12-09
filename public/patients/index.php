<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth.php';

require_role(['admin', 'receptionist']);

$pdo = require __DIR__ . '/../../app/config/database.php';

$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT id, patient_code, full_name, date_of_birth,
           gender, phone, email, created_at
    FROM patients
";

$params = [];

if ($search !== '') {
    $sql .= "
        WHERE patient_code LIKE :code
           OR full_name LIKE :name
           OR phone LIKE :phone
    ";

    $term = '%' . $search . '%';

    $params = [
        'code' => $term,
        'name' => $term,
        'phone' => $term
    ];
}

$sql .= " ORDER BY id DESC LIMIT 100";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$patients = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Patient Records | HMS</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >
</head>

<body class="bg-light">

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<div class="container py-5">

    <h2>Patient Records</h2>

    <?php if (isset($_GET['registered'])): ?>
        <div class="alert alert-success">
            Patient registered successfully!
        </div>
    <?php endif; ?>

    <form method="GET" class="row g-2 my-4">

        <div class="col-md-6">
            <input
                type="search"
                name="search"
                class="form-control"
                placeholder="Search patient ID, name or phone"
                value="<?= e($search) ?>"
            >
        </div>

        <div class="col-auto">
            <button class="btn btn-primary">Search</button>

            <a href="/patients/index.php" class="btn btn-secondary">
                Reset
            </a>
        </div>

    </form>

    <div class="card border-0 shadow-sm">

        <div class="table-responsive">

            <table class="table table-striped table-hover mb-0">

                <thead class="table-dark">
                    <tr>
                        <th>Patient ID</th>
                        <th>Name</th>
                        <th>Date of Birth</th>
                        <th>Gender</th>
                        <th>Phone</th>
                        <th>Registered</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$patients): ?>

                    <tr>
                        <td colspan="7" class="text-center py-4">
                            No patient records found.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($patients as $patient): ?>

                        <tr>
                            <td>
                                <?= e($patient['patient_code']) ?>
                            </td>

                            <td>
                                <?= e($patient['full_name']) ?>
                            </td>

                            <td>
                                <?= e($patient['date_of_birth'] ?? 'Not provided') ?>
                            </td>

                            <td>
                                <?= e($patient['gender']) ?>
                            </td>

                            <td>
                                <?= e($patient['phone'] ?? 'Not provided') ?>
                            </td>

                            <td>
                                <?= e($patient['created_at']) ?>
                            </td>

                            <td>
                                <div class="d-flex gap-2">

                                    <a
                                        href="/patients/view.php?id=<?= (int) $patient['id'] ?>"
                                        class="btn btn-sm btn-info"
                                    >
                                        View
                                    </a>

                                    <a
                                        href="/patients/edit.php?id=<?= (int) $patient['id'] ?>"
                                        class="btn btn-sm btn-warning"
                                    >
                                        Edit
                                    </a>

                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>
    </div>

    <p class="text-muted mt-3">
        Showing up to 100 most recent patient records.
    </p>

</div>

</body>
</html>
