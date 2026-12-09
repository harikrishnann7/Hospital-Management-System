<?php

declare(strict_types=1);

if (isset($pdo) && $pdo instanceof PDO) {
    return $pdo;
}

try {
    $config = parse_ini_file(
        '/etc/hms/database.ini',
        false,
        INI_SCANNER_RAW
    );

    if ($config === false) {
        throw new RuntimeException('Database configuration unavailable');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $config['db_host'],
        $config['db_port'],
        $config['db_name']
    );

    $pdo = new PDO(
        $dsn,
        $config['db_user'],
        $config['db_pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_SSL_CA => $config['db_ssl_ca'],
            PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true
        ]
    );

    return $pdo;

} catch (Throwable $e) {
    error_log('HMS database connection failed: ' . $e->getMessage());
    http_response_code(503);
    exit('Database connection unavailable.');
}
