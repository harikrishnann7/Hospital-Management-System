<?php
declare(strict_types=1);

require __DIR__.'/bootstrap.php';

$id = filter_var($_GET['id']??'',FILTER_VALIDATE_INT);

if (!$id || $id<1) {
    http_response_code(400);
    exit('Invalid invoice.');
}

$inv = invoiceData($pdo,$id);

$balance = paise($inv['total_amount'])
    -paise($inv['discount'])
    -paise((string)$inv['collected']);

$methods = [
    'cash','upi','card','bank_transfer','other'
];

$error = '';

if ($_SERVER['REQUEST_METHOD']==='POST') {

    if (!is_string($_POST['csrf_token']??null)
        || !verify_csrf_token($_POST['csrf_token'])) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    try {

        $amount = paise((string)($_POST['amount']??''));
        $method = $_POST['method']??'';

        $reference = is_string($_POST['reference']??null)
            ? trim($_POST['reference']) : '';

        if ($amount<=0) {
            throw new DomainException(
                'Payment amount must be greater than zero.'
            );
        }

        if (!in_array($method,$methods,true)) {
            throw new DomainException('Invalid payment method.');
        }

        if (mb_strlen($reference)>120) {
            throw new DomainException('Reference is too long.');
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT * FROM invoices
            WHERE id=? FOR UPDATE
        ");

        $stmt->execute([$id]);
        $locked = $stmt->fetch();

        if (!$locked || $locked['status']==='cancelled') {
            throw new DomainException('Invoice unavailable.');
        }

        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount),0)
            FROM payments WHERE invoice_id=?
        ");

        $stmt->execute([$id]);

        $alreadyPaid = paise((string)$stmt->fetchColumn());

        $net = paise($locked['total_amount'])
            -paise($locked['discount']);

        $remaining = $net-$alreadyPaid;

        if ($amount>$remaining) {
            throw new DomainException(
                'Payment exceeds outstanding balance.'
            );
        }

        $stmt = $pdo->prepare("
            INSERT INTO payments
            (
                invoice_id,amount,payment_method,
                transaction_reference
            )
            VALUES (?,?,?,?)
        ");

        $stmt->execute([
            $id,
            decimalAmount($amount),
            $method,
            $reference===''?null:$reference
        ]);

        $status = ($alreadyPaid+$amount)===$net
            ? 'paid' : 'partially_paid';

        $stmt = $pdo->prepare("
            UPDATE invoices SET status=? WHERE id=?
        ");

        $stmt->execute([$status,$id]);

        $pdo->commit();

        header('Location: /billing/view.php?id='.$id);
        exit;

    } catch (DomainException $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $ex->getMessage();

    } catch (PDOException $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Payment failed: '.$ex->getCode());
        $error = 'Unable to record payment.';
    }

    $inv = invoiceData($pdo,$id);

    $balance = paise($inv['total_amount'])
        -paise($inv['discount'])
        -paise((string)$inv['collected']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Record Payment | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">
<style>
.field {margin-bottom:20px}
.field label {display:block;font-weight:600;margin-bottom:8px}
.field input,.field select {
width:100%;padding:13px;border:1px solid #cbd5e1;
border-radius:8px;box-sizing:border-box;font:inherit
}
</style>
</head>
<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">
<h1>Record Payment</h1>
<p><?= e($inv['invoice_number']) ?></p>
</section>

<div class="hms-card" style="max-width:750px;margin:auto">

<p><strong>Patient:</strong> <?= e($inv['patient_name']) ?></p>

<h2>Outstanding: <?= currency(max(0,$balance)) ?></h2>

<?php if ($error): ?>
<p style="background:#fee2e2;color:#991b1b;padding:15px">
<?= e($error) ?>
</p>
<?php endif; ?>

<?php if ($balance>0 && $inv['status']!=='cancelled'): ?>

<form method="POST">

<input type="hidden" name="csrf_token"
value="<?= e(csrf_token()) ?>">

<div class="field">
<label>Payment Amount (₹)</label>

<input type="number" name="amount"
min="0.01" step="0.01"
max="<?= decimalAmount($balance) ?>"
required>
</div>

<div class="field">
<label>Payment Method</label>

<select name="method" required>

<?php foreach ($methods as $method): ?>

<option value="<?= e($method) ?>">
<?= e(ucwords(str_replace('_',' ',$method))) ?>
</option>

<?php endforeach; ?>

</select>
</div>

<div class="field">
<label>Transaction Reference (Optional)</label>

<input name="reference" maxlength="120"
placeholder="Receipt or transaction reference">
</div>

<button class="hms-btn">Confirm Payment</button>

</form>

<?php else: ?>

<p>No payment can be recorded against this invoice.</p>

<?php endif; ?>

<a class="hms-btn hms-btn-secondary"
style="margin-top:15px"
href="/billing/view.php?id=<?= $id ?>">Back to Invoice</a>

</div>
</main>
</body>
</html>
