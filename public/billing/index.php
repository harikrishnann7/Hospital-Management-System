<?php
declare(strict_types=1);

require __DIR__.'/bootstrap.php';

$stats = $pdo->query("
    SELECT COUNT(*) AS invoices,
           COALESCE(SUM(total_amount-discount),0) AS billed
    FROM invoices
    WHERE status!='cancelled'
")->fetch();

$collected = $pdo->query("
    SELECT COALESCE(SUM(p.amount),0)
    FROM payments p
    JOIN invoices i ON i.id=p.invoice_id
    WHERE i.status!='cancelled'
")->fetchColumn();

$billed = paise((string)$stats['billed']);
$paid = paise((string)$collected);

$search = is_string($_GET['search']??null)
    ? trim($_GET['search']) : '';

$term = '%'.$search.'%';

$stmt = $pdo->prepare("
    SELECT i.*,p.full_name AS patient_name,
           p.patient_code,
           COALESCE((
               SELECT SUM(amount)
               FROM payments
               WHERE invoice_id=i.id
           ),0) AS collected
    FROM invoices i
    JOIN patients p ON p.id=i.patient_id
    WHERE p.full_name LIKE ?
       OR i.invoice_number LIKE ?
       OR p.patient_code LIKE ?
    ORDER BY i.id DESC LIMIT 100
");

$stmt->execute([$term,$term,$term]);
$invoices = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Billing & Payments | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">
</head>
<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">
<h1>Billing &amp; Payments</h1>
<p>Manage invoices, revenue and patient payments.</p>
</section>

<div class="stats-grid">

<?php foreach ([
    'Total Billed'=>currency($billed),
    'Collected Payments'=>currency($paid),
    'Outstanding Balance'=>currency(max(0,$billed-$paid)),
    'Active Invoices'=>(string)$stats['invoices']
] as $statName=>$statValue): ?>

<div class="stat-card">
<div class="stat-label"><?= e($statName) ?></div>
<div class="stat-number"><?= e($statValue) ?></div>
</div>

<?php endforeach; ?>

</div>

<div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:15px;margin:25px 0">

<form method="GET">

<input type="search" name="search"
placeholder="Patient or invoice number"
value="<?= e($search) ?>"
style="padding:12px;border:1px solid #cbd5e1;border-radius:8px">

<button class="hms-btn">Search</button>

<a class="hms-btn hms-btn-secondary"
href="/billing/index.php">Reset</a>

</form>

<a class="hms-btn" href="/billing/create.php">
+ Create Invoice
</a>

</div>

<div class="hms-card">
<div class="table-wrapper">
<table class="hms-table">

<thead>
<tr>
<th>Invoice</th>
<th>Patient</th>
<th>Net Amount</th>
<th>Paid</th>
<th>Balance</th>
<th>Status</th>
<th>Actions</th>
</tr>
</thead>

<tbody>

<?php foreach ($invoices as $inv):
$net = paise($inv['total_amount'])-paise($inv['discount']);
$received = paise((string)$inv['collected']);
?>

<tr>
<td><?= e($inv['invoice_number']) ?></td>
<td><?= e($inv['patient_name']) ?></td>
<td><?= currency($net) ?></td>
<td><?= currency($received) ?></td>
<td><?= $inv['status']==='cancelled'
    ? '—' : currency(max(0,$net-$received)) ?></td>
<td><?= e(ucwords(str_replace('_',' ',$inv['status']))) ?></td>
<td>
<a class="hms-btn"
href="/billing/view.php?id=<?= (int)$inv['id'] ?>">
View
</a>
</td>
</tr>

<?php endforeach; ?>

<?php if (!$invoices): ?>
<tr>
<td colspan="7" style="text-align:center;padding:35px">
No invoices available.
</td>
</tr>
<?php endif; ?>

</tbody>
</table>
</div>
</div>

<footer class="hms-footer">
Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
