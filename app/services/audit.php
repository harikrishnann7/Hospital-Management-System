<?php
declare(strict_types=1);

function auditLog(
    PDO $pdo,
    string $action,
    ?int $userId = null,
    ?string $entityType = null,
    ?int $entityId = null,
    array $details = []
): void {

    $ip = $_SERVER['REMOTE_ADDR'] ?? null;

    if ($ip && !filter_var($ip,FILTER_VALIDATE_IP)) {
        $ip = null;
    }

    $stmt = $pdo->prepare("
        INSERT INTO audit_logs
        (user_id,action,entity_type,entity_id,details,ip_address)
        VALUES (?,?,?,?,?,?)
    ");

    $stmt->execute([
        $userId,
        $action,
        $entityType,
        $entityId,
        json_encode($details,JSON_THROW_ON_ERROR),
        $ip
    ]);
}

function auditBestEffort(
    PDO $pdo,
    string $action,
    ?int $userId = null
): void {
    try {
        auditLog($pdo,$action,$userId);
    } catch (Throwable $e) {
        error_log('HMS audit write failed: '.$action);
    }
}
