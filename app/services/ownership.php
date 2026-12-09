<?php
declare(strict_types=1);

function superAdminId(): int
{
    $config = require '/etc/hms/ownership.php';

    $id = (int)($config['super_admin_id'] ?? 0);

    if ($id <= 0) {
        throw new RuntimeException(
            'Invalid ownership configuration.'
        );
    }

    return $id;
}

function isSuperAdmin(): bool
{
    return ($_SESSION['user_role'] ?? '') === 'admin'
        && (int)($_SESSION['user_id'] ?? 0) === superAdminId();
}

function canManageAccount(array $target): bool
{
    if (($_SESSION['user_role'] ?? '') !== 'admin') {
        return false;
    }

    if (
        (int)$target['id'] === superAdminId()
        || $target['role'] === 'admin'
    ) {
        return isSuperAdmin();
    }

    return true;
}
