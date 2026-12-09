<?php

declare(strict_types=1);

require_once __DIR__.'/../services/rate_limit.php';

require_once __DIR__.'/../services/audit.php';

class AuthController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function login(string $email, string $password): bool
    {
        try {
            return rateLimitedLogin(
                fn() => $this->authenticate($email, $password)
            );
        } catch (DomainException $e) {
            auditBestEffort(
                $this->pdo,
                'LOGIN_BLOCKED',
                null
            );

            return false;
        } catch (Throwable $e) {
            $_SESSION = [];
            error_log('HMS login protection unavailable.');
            return false;
        }
    }

    private function authenticate(string $email, string $password): bool
    {
        $sql = "
            SELECT id, full_name, email, password_hash, role, status
            FROM users
            WHERE email = :email
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['email' => $email]);

        $user = $stmt->fetch();

        if (
            !$user ||
            $user['status'] !== 'active' ||
            !password_verify($password, $user['password_hash'])
        ) {
            auditBestEffort(
                $this->pdo,
                'LOGIN_FAILED',
                null
            );

            return false;
        }

        // Prevent session fixation after successful authentication.
        session_regenerate_id(true);

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_name'] = $user['full_name'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_role'] = $user['role'];

        $_SESSION['login_time'] = time();
        $_SESSION['last_activity'] = time();

        $_SESSION['password_fingerprint'] = hash(
            'sha256',
            $user['password_hash']
        );

        // Rotate CSRF token after login.
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        auditBestEffort(
            $this->pdo,
            'LOGIN_SUCCESS',
            (int)$user['id']
        );

        return true;
    }

    public function logout(): void
    {
        auditBestEffort(
            $this->pdo,
            'LOGOUT',
            isset($_SESSION['user_id'])
                ? (int)$_SESSION['user_id']
                : null
        );

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax'
                ]
            );
        }

        session_destroy();
    }
}
