<?php
declare(strict_types=1);

require_once __DIR__.'/../../app/middleware/auth.php';
require_role(['admin','doctor']);

$pdo = require __DIR__.'/../../app/config/database.php';

header('Cache-Control: no-store');

$role = $_SESSION['user_role'];
$userId = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT id FROM users
    WHERE id=? AND role=? AND status='active'
");

$stmt->execute([$userId,$role]);

if (!$stmt->fetchColumn()) {
    http_response_code(403);
    exit('Access denied.');
}

function authorizedRecord(PDO $pdo, int $id): array
{
    global $role,$userId;

    $sql = "
        SELECT m.id,
               p.full_name AS patient_name,
               p.patient_code,
               u.full_name AS doctor_name,
               m.diagnosis
        FROM medical_records m
        JOIN patients p ON p.id=m.patient_id
        JOIN doctors d ON d.id=m.doctor_id
        JOIN users u ON u.id=d.user_id
        WHERE m.id=?
    ";

    $params = [$id];

    if ($role === 'doctor') {
        $sql .= " AND d.user_id=?";
        $params[] = $userId;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $record = $stmt->fetch();

    if (!$record) {
        http_response_code(404);
        exit('Medical record not found.');
    }

    return $record;
}
