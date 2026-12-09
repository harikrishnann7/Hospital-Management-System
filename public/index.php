<?php
require_once __DIR__ . '/../app/middleware/auth.php';

if (is_logged_in()) {
    header('Location: /dashboard.php');
} else {
    header('Location: /auth/login.php');
}

exit;
