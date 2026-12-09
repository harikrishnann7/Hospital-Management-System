<?php
declare(strict_types=1);

require_once __DIR__.'/../../app/middleware/auth.php';
require_once __DIR__.'/../../app/services/audit.php';
require_once __DIR__.'/../../app/services/ownership.php';

require_role(['admin']);

$pdo = require __DIR__.'/../../app/config/database.php';

$adminId = (int)$_SESSION['user_id'];
$isOwner = isSuperAdmin();
$error = '';

if ($_SERVER['REQUEST_METHOD']==='POST') {

    try {

        if (!verify_csrf_token($_POST['csrf_token']??null)) {
            throw new DomainException('Invalid security token.');
        }

        $action = $_POST['action']??'';
        $id = (int)($_POST['id']??0);

        $pdo->beginTransaction();

        if ($action==='create') {

            $name = trim($_POST['full_name']??'');
            $email = trim($_POST['email']??'');
            $role = $_POST['role']??'';

            if ($role === 'admin' && !$isOwner) {
                throw new DomainException(
                    'Only the Super Admin can create administrators.'
                );
            }
            $password = $_POST['password']??'';

            if (
                $name==='' ||
                strlen($name)>120 ||
                strlen($email)>190 ||
                !filter_var($email,FILTER_VALIDATE_EMAIL) ||
                !in_array($role,['admin','receptionist','accountant'],true)
            ) {
                throw new DomainException('Enter valid account details.');
            }

            if (strlen($password)<12 || strlen($password)>72) {
                throw new DomainException('Password must contain 12 to 72 bytes.');
            }

            $stmt = $pdo->prepare("
                INSERT INTO users
                (full_name,email,password_hash,role,status)
                VALUES (?,?,?,?,'active')
            ");

            $stmt->execute([
                $name,
                $email,
                password_hash($password,PASSWORD_DEFAULT),
                $role
            ]);

            $id = (int)$pdo->lastInsertId();

            auditLog(
                $pdo,'USER_CREATED',$adminId,
                'user',$id,['role'=>$role]
            );

        } else {

            // Serialize administrator account changes.
            $pdo->query("
                SELECT id FROM users
                WHERE role='admin'
                ORDER BY id FOR UPDATE
            ")->fetchAll();

            $stmt = $pdo->prepare("
                SELECT id,role,status
                FROM users WHERE id=? FOR UPDATE
            ");

            $stmt->execute([$id]);
            $target = $stmt->fetch();

            if (!$target) {
                throw new DomainException('User not found.');
            }

            if (!canManageAccount($target)) {
                throw new DomainException(
                    'This administrator account is protected.'
                );
            }

            if ($action==='edit') {

                $name = trim($_POST['full_name']??'');
                $email = trim($_POST['email']??'');

                if (
                    $name==='' ||
                    strlen($name)>120 ||
                    strlen($email)>190 ||
                    !filter_var($email,FILTER_VALIDATE_EMAIL)
                ) {
                    throw new DomainException('Enter valid name and email.');
                }

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET full_name=?,email=?
                    WHERE id=?
                ");

                $stmt->execute([$name,$email,$id]);

                auditLog(
                    $pdo,'USER_UPDATED',$adminId,'user',$id
                );

            } elseif ($action==='status') {

                $status = $_POST['status']??'';

                if (
                    $id === superAdminId()
                    && $status === 'inactive'
                ) {
                    throw new DomainException(
                        'The Super Admin cannot be deactivated.'
                    );
                }

                if (!in_array($status,['active','inactive'],true)) {
                    throw new DomainException('Invalid status.');
                }

                if ($id===$adminId && $status==='inactive') {
                    throw new DomainException(
                        'You cannot deactivate your own account.'
                    );
                }

                if ($target['role']==='admin' && $status==='inactive') {

                    $count = (int)$pdo->query("
                        SELECT COUNT(*) FROM users
                        WHERE role='admin' AND status='active'
                    ")->fetchColumn();

                    if ($target['status']==='active' && $count<=1) {
                        throw new DomainException(
                            'At least one active administrator is required.'
                        );
                    }
                }

                $stmt = $pdo->prepare("
                    UPDATE users SET status=? WHERE id=?
                ");

                $stmt->execute([$status,$id]);

                auditLog(
                    $pdo,
                    $status==='active'
                        ? 'USER_ACTIVATED'
                        : 'USER_DEACTIVATED',
                    $adminId,'user',$id
                );

            } elseif ($action==='password') {

                $password = $_POST['password']??'';

                if (strlen($password)<12 || strlen($password)>72) {
                    throw new DomainException(
                        'Password must contain 12 to 72 bytes.'
                    );
                }

                $stmt = $pdo->prepare("
                    UPDATE users SET password_hash=? WHERE id=?
                ");

                $stmt->execute([
                    password_hash($password,PASSWORD_DEFAULT),
                    $id
                ]);

                auditLog(
                    $pdo,'PASSWORD_RESET',$adminId,'user',$id
                );

            } else {
                throw new DomainException('Invalid action.');
            }
        }

        $pdo->commit();

        header('Location: /users/index.php?saved=1');
        exit;

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($ex instanceof DomainException) {
            $error = $ex->getMessage();
        } elseif (
            $ex instanceof PDOException &&
            ($ex->errorInfo[1]??0)==1062
        ) {
            $error = 'This email address already exists.';
        } else {
            error_log('HMS user management operation failed.');
            $error = 'Unable to save changes.';
        }
    }
}

$search = is_string($_GET['search']??null)
    ? trim($_GET['search']) : '';

$stmt = $pdo->prepare("
    SELECT id,full_name,email,role,status,created_at
    FROM users
    WHERE full_name LIKE ? OR email LIKE ?
    ORDER BY id DESC LIMIT 200
");

$stmt->execute([
    '%'.$search.'%',
    '%'.$search.'%'
]);

$users = $stmt->fetchAll();

$stats = $pdo->query("
    SELECT role,COUNT(*) AS total
    FROM users GROUP BY role
")->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>User Management | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">

<style>
.user-form {
    display:grid;
    gap:12px;
    margin:15px 0;
}
.user-form input,.user-form select,.search-input {
    width:100%;
    padding:11px;
    border:1px solid #cbd5e1;
    border-radius:7px;
    box-sizing:border-box;
}
.user-form label {
    font-weight:600;
    font-size:14px;
}
.user-actions details {
    margin:8px 0;
    min-width:190px;
}
.user-actions summary {
    cursor:pointer;
    color:#176b87;
    font-weight:600;
}
.status-active {
    color:#15803d;
    font-weight:600;
}
.status-inactive {
    color:#dc2626;
    font-weight:600;
}
</style>
</head>

<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">
<h1>User Management</h1>
<p>Manage hospital staff accounts and access permissions.</p>
</section>

<div class="stats-grid" style="margin:24px 0">

<?php foreach (
    ['admin','doctor','receptionist','accountant'] as $r
): ?>

<div class="stat-card">
<div class="stat-label"><?= e(ucfirst($r)) ?></div>
<div class="stat-number"><?= (int)($stats[$r]??0) ?></div>
</div>

<?php endforeach; ?>

</div>

<?php if ($error!==''): ?>
<p role="alert" style="background:#fee2e2;color:#991b1b;padding:15px">
<?= e($error) ?>
</p>
<?php endif; ?>

<?php if (isset($_GET['saved'])): ?>
<p style="background:#dcfce7;color:#166534;padding:15px">
Account changes saved successfully.
</p>
<?php endif; ?>

<section class="hms-card" style="padding:24px;margin-bottom:24px">

<h2>Create Staff Account</h2>

<form method="POST" class="user-form">

<input type="hidden" name="csrf_token"
value="<?= e(csrf_token()) ?>">

<input type="hidden" name="action" value="create">

<label>Full Name</label>
<input name="full_name" maxlength="120" required>

<label>Email Address</label>
<input type="email" name="email" maxlength="190" required>

<label>Role</label>
<select name="role" required>
<option value="receptionist">Receptionist</option>
<option value="accountant">Accountant</option>
<?php if ($isOwner): ?>
<option value="admin">Administrator</option>
<?php endif; ?>
</select>

<label>Password (minimum 12 characters)</label>
<input type="password" name="password"
minlength="12" maxlength="72"
autocomplete="new-password" required>

<button class="hms-btn">Create Account</button>

</form>

<p style="color:#64748b">
To register a doctor, use the Doctors module.
</p>

</section>

<section class="hms-card" style="padding:24px">

<h2>Hospital Staff Accounts</h2>

<form method="GET" class="user-form">
<input class="search-input" name="search"
placeholder="Search name or email"
value="<?= e($search) ?>">
<button class="hms-btn">Search</button>
</form>

<div class="table-wrapper">

<table class="hms-table">

<thead>
<tr>
<th>ID</th>
<th>Name</th>
<th>Email</th>
<th>Role</th>
<th>Status</th>
<th>Actions</th>
</tr>
</thead>

<tbody>

<?php foreach ($users as $staff): ?>

<tr>

<td><?= (int)$staff['id'] ?></td>
<td><?= e($staff['full_name']) ?></td>
<td><?= e($staff['email']) ?></td>
<td>
<?php if ((int)$staff['id'] === superAdminId()): ?>
<strong style="color:#176b87">Super Admin</strong>
<?php else: ?>
<?= e(ucfirst($staff['role'])) ?>
<?php endif; ?>
</td>

<td class="status-<?= e($staff['status']) ?>">
<?= e(ucfirst($staff['status'])) ?>
</td>

<td class="user-actions">

<?php if (canManageAccount($staff)): ?>

<details>
<summary>Edit Account</summary>

<form method="POST" class="user-form">

<input type="hidden" name="csrf_token"
value="<?= e(csrf_token()) ?>">

<input type="hidden" name="action" value="edit">
<input type="hidden" name="id"
value="<?= (int)$staff['id'] ?>">

<input name="full_name" maxlength="120"
value="<?= e($staff['full_name']) ?>" required>

<input type="email" name="email" maxlength="190"
value="<?= e($staff['email']) ?>" required>

<button class="hms-btn">Save Changes</button>

</form>
</details>

<details>
<summary>Reset Password</summary>

<form method="POST" class="user-form">

<input type="hidden" name="csrf_token"
value="<?= e(csrf_token()) ?>">

<input type="hidden" name="action" value="password">
<input type="hidden" name="id"
value="<?= (int)$staff['id'] ?>">

<input type="password" name="password"
minlength="12" maxlength="72"
autocomplete="new-password"
placeholder="New password" required>

<button class="hms-btn">Reset Password</button>

</form>
</details>

<?php if (
    (int)$staff['id'] !== $adminId
    && (int)$staff['id'] !== superAdminId()
): ?>

<form method="POST" class="user-form">

<input type="hidden" name="csrf_token"
value="<?= e(csrf_token()) ?>">

<input type="hidden" name="action" value="status">

<input type="hidden" name="id"
value="<?= (int)$staff['id'] ?>">

<input type="hidden" name="status"
value="<?= $staff['status']==='active'
    ? 'inactive':'active' ?>">

<button class="hms-btn hms-btn-secondary">
<?= $staff['status']==='active'
    ? 'Deactivate':'Activate' ?>
</button>

</form>

<?php endif; ?>

<?php else: ?>

<span style="color:#64748b;font-weight:600">
Protected Account
</span>

<?php endif; ?>

</td>
</tr>

<?php endforeach; ?>

<?php if (!$users): ?>
<tr><td colspan="6">No matching accounts.</td></tr>
<?php endif; ?>

</tbody>
</table>
</div>
</section>

<footer class="hms-footer">
Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
