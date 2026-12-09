<?php
declare(strict_types=1);

require __DIR__.'/bootstrap.php';

$id = filter_var($_GET['id']??'',FILTER_VALIDATE_INT);

if (!$id || $id<1) {
    http_response_code(400);
    exit('Invalid invoice.');
}

$inv = invoiceData($pdo,$id);

$gross = paise($inv['total_amount']);
$discount = paise($inv['discount']);
$net = $gross-$discount;
$paid = paise((string)$inv['collected']);
$balance = max(0,$net-$paid);

$stmt = $pdo->prepare("
    SELECT * FROM payments
    WHERE invoice_id=?
    ORDER BY id DESC
");

$stmt->execute([$id]);
$payments = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($inv['invoice_number']) ?> | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">
<style>
@media print {
.hms-global-nav,.hms-breadcrumb,.no-print {display:none!important}
body {background:white}
.hms-card {box-shadow:none}
}
</style>
</head>
<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">
<h1>Patient Invoice</h1>
<p><?= e($inv['invoice_number']) ?></p>
</section>

<div class="hms-card">

<h2>Hospital Management System</h2>
<p>Demonstration Invoice</p>
<hr>

<p><strong>Invoice:</strong> <?= e($inv['invoice_number']) ?></p>
<p><strong>Patient:</strong> <?= e($inv['patient_name']) ?></p>
<p><strong>Patient Code:</strong> <?= e($inv['patient_code']) ?></p>
<p><strong>Issued:</strong> <?= e($inv['issued_at']) ?></p>
<p><strong>Status:</strong> <?= e(ucwords(str_replace('_',' ',$inv['status']))) ?></p>

<table class="hms-table">

<?php foreach ([
    'Gross Amount'=>currency($gross),
    'Discount'=>currency($discount),
    'Net Payable'=>currency($net),
    'Amount Paid'=>currency($paid),
    'Outstanding Balance'=>$inv['status']==='cancelled'
        ? 'Cancelled' : currency($balance)
] as $name=>$value): ?>

<tr>
<th><?= e($name) ?></th>
<td><?= e($value) ?></td>
</tr>

<?php endforeach; ?>

</table>

<div class="no-print" style="margin-top:20px;display:flex;gap:10px;flex-wrap:wrap">

<?php if ($balance>0 && $inv['status']!=='cancelled'): ?>

<a class="hms-btn"
href="/billing/payment.php?id=<?= $id ?>">
+ Record Payment
</a>

<?php endif; ?>

<button class="hms-btn" onclick="window.print()">
Print Invoice
</button>

<a class="hms-btn hms-btn-secondary"
href="/billing/index.php">Back to Billing</a>

</div>
</div>

<div class="hms-card" style="margin-top:25px">

<h2>Payment History</h2>

<div class="table-wrapper">
<table class="hms-table">

<thead>
<tr>
<th>Payment ID</th>
<th>Amount</th>
<th>Method</th>
<th>Reference</th>
<th>Date</th>
</tr>
</thead>

<tbody>

<?php foreach ($payments as $payment): ?>

<tr>
<td>PAY-<?= (int)$payment['id'] ?></td>
<td><?= currency(paise($payment['amount'])) ?></td>
<td><?= e(strtoupper($payment['payment_method'])) ?></td>
<td><?= e($payment['transaction_reference']) ?></td>
<td><?= e($payment['payment_date']) ?></td>
</tr>

<?php endforeach; ?>

<?php if (!$payments): ?>
<tr><td colspan="5">No payments recorded.</td></tr>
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
