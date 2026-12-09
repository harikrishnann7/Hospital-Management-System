<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Authentication and session management
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = (
        isset($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== 'off'
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

/*
|--------------------------------------------------------------------------
| Check whether a user is logged in
|--------------------------------------------------------------------------
*/

function is_logged_in(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['user_role']);
}

/*
|--------------------------------------------------------------------------
| Protect pages from unauthenticated access
|--------------------------------------------------------------------------
*/

function require_login(): void
{
    static $validated = false;

    if (!is_logged_in()) {
        header('Location: /auth/login.php');
        exit;
    }

    if ($validated) {
        return;
    }

    header('Cache-Control: no-store');

    $now = time();

    $expired =
        !isset($_SESSION['last_activity'],
               $_SESSION['login_time'],
               $_SESSION['password_fingerprint'])
        || $now - (int)$_SESSION['last_activity'] >= 1800
        || $now - (int)$_SESSION['login_time'] >= 28800;

    if (!$expired) {

        $pdo = require __DIR__.'/../config/database.php';

        $stmt = $pdo->prepare(
            "SELECT full_name,email,role,status,password_hash
             FROM users WHERE id=?"
        );

        $stmt->execute([$_SESSION['user_id']]);

        $user = $stmt->fetch();

        $expired = !$user
            || $user['status'] !== 'active'
            || $user['role'] !== $_SESSION['user_role']
            || !hash_equals(
                $_SESSION['password_fingerprint'],
                hash('sha256', $user['password_hash'])
            );
    }

    if ($expired) {

        $_SESSION = [];
        session_regenerate_id(true);

        header('Location: /auth/login.php');
        exit;
    }

    $_SESSION['user_name'] = $user['full_name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['last_activity'] = $now;

    $validated = true;
}

/*
|--------------------------------------------------------------------------
| Restrict access based on user role
|--------------------------------------------------------------------------
*/

function require_role(array $allowedRoles): void
{
    require_login();

    if (!in_array($_SESSION['user_role'], $allowedRoles, true)) {
        http_response_code(403);
        exit('403 - Access denied');
    }
}

/*
|--------------------------------------------------------------------------
| Generate CSRF token
|--------------------------------------------------------------------------
*/

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/*
|--------------------------------------------------------------------------
| Validate CSRF token
|--------------------------------------------------------------------------
*/

function verify_csrf_token($token): bool
{
    return isset($_SESSION['csrf_token'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_token'], $token);
}

/*
|--------------------------------------------------------------------------
| Escape output before displaying user-provided data
|--------------------------------------------------------------------------
*/

function e(?string $value): string
{
    return htmlspecialchars(
        $value ?? '',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}
