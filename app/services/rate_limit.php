<?php
declare(strict_types=1);

function rateLimitedLogin(callable $authenticate): bool
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    $file = '/var/lib/hms/login-attempts/'
        . hash('sha256', $ip) . '.json';

    $handle = fopen($file, 'c+');

    if (!$handle) {
        throw new RuntimeException(
            'Login protection unavailable.'
        );
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException(
                'Login protection unavailable.'
            );
        }

        $now = time();

        $state = json_decode(
            stream_get_contents($handle),
            true
        );

        if (!is_array($state)) {
            $state = [];
        }

        $blockedUntil = (int)($state['blocked_until'] ?? 0);

        if ($blockedUntil > $now) {
            throw new DomainException(
                'Too many login attempts. Please try again later.'
            );
        }

        $attempts = array_values(array_filter(
            $state['attempts'] ?? [],
            static fn($t) => is_int($t) && $t > $now - 900
        ));

        $success = $authenticate();

        if ($success) {
            $state = [
                'attempts' => [],
                'blocked_until' => 0
            ];
        } else {
            $attempts[] = $now;

            $state = [
                'attempts' => $attempts,
                'blocked_until' =>
                    count($attempts) >= 5 ? $now + 900 : 0
            ];
        }

        rewind($handle);

        $data = json_encode($state, JSON_THROW_ON_ERROR);

        if (!ftruncate($handle, 0)
            || fwrite($handle, $data) !== strlen($data)
            || !fflush($handle)) {
            throw new RuntimeException(
                'Login protection storage unavailable.'
            );
        }

        return $success;

    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
