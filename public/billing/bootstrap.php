<?php
declare(strict_types=1);

require_once __DIR__.'/../../app/middleware/auth.php';
require_role(['admin','accountant']);

$pdo = require __DIR__.'/../../app/config/database.php';

header('Cache-Control: no-store');

$stmt = $pdo->prepare("
    SELECT id FROM users
    WHERE id=? AND role=? AND status='active'
");

$stmt->execute([
    $_SESSION['user_id'],
    $_SESSION['user_role']
]);

if (!$stmt->fetchColumn()) {
    http_response_code(403);
    exit('Access denied.');
}

function paise(string $value): int
{
    $value = trim($value);

    if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/D',$value)) {
        throw new DomainException('Invalid amount.');
    }

    $parts = explode('.',$value);

    return ((int)$parts[0]*100)
        +(int)str_pad($parts[1]??'',2,'0');
}

function decimalAmount(int $value): string
{
    return intdiv($value,100).'.'.
        str_pad((string)($value%100),2,'0',STR_PAD_LEFT);
}

function currency(int $value): string
{
    return '₹'.number_format($value/100,2);
}

function invoiceData(PDO $pdo,int $id): array
{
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
        WHERE i.id=?
    ");

    $stmt->execute([$id]);
    $invoice = $stmt->fetch();

    if (!$invoice) {
        http_response_code(404);
        exit('Invoice not found.');
    }

    return $invoice;
}
