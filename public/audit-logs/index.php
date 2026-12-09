<?php
declare(strict_types=1);

require_once __DIR__.'/../../app/middleware/auth.php';

require_role(['admin']);

$pdo = require __DIR__.'/../../app/config/database.php';

$action = is_string($_GET['action']??null)
    ? $_GET['action'] : '';

$actions = $pdo->query("
    SELECT DISTINCT action
    FROM audit_logs
    ORDER BY action
")->fetchAll(PDO::FETCH_COLUMN);

$sql = "
    SELECT a.id,a.action,a.entity_type,
           a.entity_id,a.ip_address,a.created_at,
           u.full_name
    FROM audit_logs a
    LEFT JOIN users u ON u.id=a.user_id
";

$params = [];

if ($action !== '') {
    $sql .= " WHERE a.action=?";
    $params[] = $action;
}

$sql .= " ORDER BY a.id DESC LIMIT 200";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$logs = $stmt->fetchAll();

$stats = $pdo->query("
    SELECT action,COUNT(*) AS total
    FROM audit_logs
    GROUP BY action
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Audit Logs | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">
</head>
<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">
<h1>Security &amp; Audit Logs</h1>
<p>Monitor hospital application security events.</p>
</section>

<div class="stats-grid" style="margin:25px 0">

<?php foreach ($stats as $stat): ?>

<div class="stat-card">
<div class="stat-label">
<?= e(str_replace('_',' ',$stat['action'])) ?>
</div>
<div class="stat-number">
<?= (int)$stat['total'] ?>
</div>
</div>

<?php endforeach; ?>

</div>

<section class="hms-card" style="padding:24px">

<h2>Activity History</h2>

<form method="GET"
style="display:flex;gap:10px;margin:20px 0;flex-wrap:wrap">

<select name="action"
style="padding:10px;border:1px solid #cbd5e1;border-radius:6px">

<option value="">All Events</option>

<?php foreach ($actions as $event): ?>

<option value="<?= e($event) ?>"
<?= $action===$event?'selected':'' ?>>

<?= e(str_replace('_',' ',$event)) ?>

</option>

<?php endforeach; ?>

</select>

<button class="hms-btn">Filter</button>

<a class="hms-btn hms-btn-secondary"
href="/audit-logs/index.php">Refresh</a>

</form>

<div class="table-wrapper">

<table class="hms-table">

<thead>
<tr>
<th>ID</th>
<th>Timestamp</th>
<th>User</th>
<th>Action</th>
<th>Entity</th>
<th>IP Address</th>
</tr>
</thead>

<tbody>

<?php foreach ($logs as $log): ?>

<tr>

<td><?= (int)$log['id'] ?></td>

<td><?= e($log['created_at']) ?></td>

<td><?= e($log['full_name']??'Unknown') ?></td>

<td>
<strong style="color:<?= $log['action']==='LOGIN_FAILED'
    ? '#dc2626' : '#176b87' ?>">
<?= e($log['action']) ?>
</strong>
</td>

<td>
<?= e($log['entity_type']??'-') ?>
<?= e((string)($log['entity_id']??'')) ?>
</td>

<td><?= e($log['ip_address']??'-') ?></td>

</tr>

<?php endforeach; ?>

<?php if (!$logs): ?>

<tr>
<td colspan="6">No audit events recorded.</td>
</tr>

<?php endif; ?>

</tbody>
</table>
</div>

<p style="color:#64748b;margin-top:20px">
Showing up to 200 recent matching events.
</p>

</section>

<footer class="hms-footer">
Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
