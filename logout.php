<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

verify_csrf();

$userId = isset($_SESSION['user']['user_id'])
    ? (int)$_SESSION['user']['user_id']
    : null;

if ($userId !== null) {
    audit_log(
        $pdo,
        $userId,
        'LOGOUT',
        'user',
        $userId,
        'User logged out'
    );
}

$_SESSION = [];

if (session_status() === PHP_SESSION_ACTIVE && ini_get('session.use_cookies')) {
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

if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

header('Location: login.php');
exit;
