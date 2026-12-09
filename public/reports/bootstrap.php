<?php
declare(strict_types=1);

require_once __DIR__.'/../../app/middleware/auth.php';
require_role(['admin','accountant']);

$pdo = require __DIR__.'/../../app/config/database.php';

header('Cache-Control: no-store');

$role = $_SESSION['user_role'];

$stmt = $pdo->prepare("
    SELECT id FROM users
    WHERE id=? AND role=? AND status='active'
");

$stmt->execute([
    $_SESSION['user_id'],
    $role
]);

if (!$stmt->fetchColumn()) {
    http_response_code(403);
    exit('Access denied.');
}

$reportQueries = [

'financial' => "
    SELECT
        COUNT(*) AS invoices,
        COALESCE(SUM(total_amount-discount),0) AS billed,
        COALESCE(SUM(collected),0) AS collected,
        COALESCE(SUM(total_amount-discount-collected),0)
            AS outstanding
    FROM (
        SELECT i.id,i.total_amount,i.discount,
               COALESCE(SUM(p.amount),0) AS collected
        FROM invoices i
        LEFT JOIN payments p ON p.invoice_id=i.id
        WHERE i.status!='cancelled'
        GROUP BY i.id,i.total_amount,i.discount
    ) AS totals
",

'revenue' => "
    SELECT DATE_FORMAT(p.payment_date,'%Y-%m') AS month,
           SUM(p.amount) AS revenue
    FROM payments p
    JOIN invoices i ON i.id=p.invoice_id
    WHERE i.status!='cancelled'
    GROUP BY DATE_FORMAT(p.payment_date,'%Y-%m')
    ORDER BY month DESC LIMIT 12
",

'payment_methods' => "
    SELECT p.payment_method AS method,
           COUNT(*) AS transactions,
           SUM(p.amount) AS collected
    FROM payments p
    JOIN invoices i ON i.id=p.invoice_id
    WHERE i.status!='cancelled'
    GROUP BY p.payment_method
",

'invoice_status' => "
    SELECT status,COUNT(*) AS total
    FROM invoices
    GROUP BY status
"

];

if ($role==='admin') {

    $reportQueries += [

    'overview' => "
        SELECT 'Patients' AS module,COUNT(*) AS total FROM patients
        UNION ALL
        SELECT 'Doctors',COUNT(*) FROM doctors
        UNION ALL
        SELECT 'Departments',COUNT(*) FROM departments
        UNION ALL
        SELECT 'Appointments',COUNT(*) FROM appointments
        UNION ALL
        SELECT 'Medical Records',COUNT(*) FROM medical_records
        UNION ALL
        SELECT 'Prescriptions',COUNT(*) FROM prescriptions
    ",

    'appointments' => "
        SELECT status,COUNT(*) AS total
        FROM appointments
        GROUP BY status
    ",

    'doctors' => "
        SELECT u.full_name AS doctor,
               COUNT(a.id) AS appointments,
               SUM(CASE WHEN a.status='completed'
                   THEN 1 ELSE 0 END) AS completed
        FROM doctors d
        JOIN users u ON u.id=d.user_id
        LEFT JOIN appointments a ON a.doctor_id=d.id
        GROUP BY d.id,u.full_name
        ORDER BY appointments DESC
    ",

    'departments' => "
        SELECT dp.name AS department,
               COUNT(d.id) AS doctors
        FROM departments dp
        LEFT JOIN doctors d ON d.department_id=dp.id
        GROUP BY dp.id,dp.name
        ORDER BY doctors DESC,dp.name
    ",

    'patients' => "
        SELECT DATE_FORMAT(created_at,'%Y-%m') AS month,
               COUNT(*) AS registrations
        FROM patients
        GROUP BY DATE_FORMAT(created_at,'%Y-%m')
        ORDER BY month DESC LIMIT 12
    ",

    'doctor_status' => "
        SELECT u.status,COUNT(*) AS total
        FROM doctors d
        JOIN users u ON u.id=d.user_id
        GROUP BY u.status
    "

    ];
}

function reportRows(string $name): array
{
    global $pdo,$reportQueries;

    if (!isset($reportQueries[$name])) {
        http_response_code(403);
        exit('Report unavailable.');
    }

    return $pdo->query($reportQueries[$name])->fetchAll();
}

function reportMoney($amount): string
{
    return '₹'.number_format((float)$amount,2);
}

function reportTitle(string $name): string
{
    return ucwords(str_replace('_',' ',$name));
}
