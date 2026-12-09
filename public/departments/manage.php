<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth.php';
require_role(['admin']);

$pdo = require __DIR__ . '/../../app/config/database.php';

$id = 0;

if (isset($_GET['id'])) {
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT);

    if (!$id || $id < 1) {
        http_response_code(400);
        exit('Invalid department ID.');
    }
}

$department = [
    'name' => '',
    'description' => ''
];

if ($id > 0) {

    $stmt = $pdo->prepare("
        SELECT id, name, description
        FROM departments
        WHERE id = ?
    ");

    $stmt->execute([$id]);
    $department = $stmt->fetch();

    if (!$department) {
        http_response_code(404);
        exit('Department not found.');
    }
}

$error = '';

$title = $id > 0
    ? 'Edit Department'
    : 'Add Department';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !verify_csrf_token($token)) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    $name = $_POST['name'] ?? '';
    $description = $_POST['description'] ?? '';

    $name = is_string($name) ? trim($name) : '';
    $description = is_string($description)
        ? trim($description) : '';

    $department['name'] = $name;
    $department['description'] = $description;

    if (
        $name === '' ||
        mb_strlen($name) > 120 ||
        mb_strlen($description) > 2000
    ) {
        $error = 'Enter a valid department name and description.';
    } else {

        try {

            if ($id > 0) {

                $stmt = $pdo->prepare("
                    UPDATE departments
                    SET name = ?, description = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $name,
                    $description,
                    $id
                ]);

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO departments
                    (name, description)
                    VALUES (?, ?)
                ");

                $stmt->execute([
                    $name,
                    $description
                ]);
            }

            header('Location: /departments/index.php?saved=1');
            exit;

        } catch (PDOException $ex) {

            if ((int)($ex->errorInfo[1] ?? 0) === 1062) {
                $error = 'A department with this name already exists.';
            } else {
                error_log('Department save failed: '.$ex->getCode());
                $error = 'Unable to save department.';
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
.department-form {
    max-width:850px;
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
.form-group input,
.form-group textarea {
    width:100%;
    padding:14px;
    border:1px solid #cbd5e1;
    border-radius:8px;
    font:inherit;
    box-sizing:border-box;
}
.error-message {
    background:#fee2e2;
    color:#991b1b;
    padding:15px;
    border-radius:8px;
    margin-bottom:20px;
}
.form-actions {
    display:flex;
    flex-wrap:wrap;
    gap:12px;
}
</style>
</head>

<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content department-form">

<section class="welcome-banner">
    <h1><?= e($title) ?></h1>
    <p>Maintain hospital department information.</p>
</section>

<div class="hms-card">

<?php if ($error !== ''): ?>
<div class="error-message"><?= e($error) ?></div>
<?php endif; ?>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">

<div class="form-group">

<label for="name">Department Name</label>

<input id="name"
       type="text"
       name="name"
       maxlength="120"
       placeholder="Example: Dermatology"
       value="<?= e($department['name']) ?>"
       required>

</div>

<div class="form-group">

<label for="description">Department Description</label>

<textarea id="description"
          name="description"
          maxlength="2000"
          rows="6"
          placeholder="Describe department services"><?= e($department['description']) ?></textarea>

</div>

<div class="form-actions">

<button type="submit" class="hms-btn">
    Save Department
</button>

<a class="hms-btn hms-btn-secondary"
   href="/departments/index.php">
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
