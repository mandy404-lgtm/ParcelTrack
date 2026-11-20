<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

function require_login(): void
{
    global $pdo;

    if (empty($_SESSION['user']['user_id'])) {
        flash('error', 'Please sign in to continue.');
        redirect('../login.php');
    }

    $userId = (int)$_SESSION['user']['user_id'];

    $stmt = $pdo->prepare(
        "SELECT user_id, full_name, email, role, account_status
         FROM users
         WHERE user_id = ?
         LIMIT 1"
    );

    $stmt->execute([$userId]);

    $user = $stmt->fetch();

    if (!$user || $user['account_status'] !== 'Active') {

        $_SESSION = [];

        session_destroy();

        redirect('../login.php');
    }

    // Refresh session information from the database.
    $_SESSION['user'] = [
        'user_id' => (int)$user['user_id'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role']
    ];
}

function require_role(string|array $roles): void
{
    require_login();

    $roles = (array) $roles;
    $currentRole = $_SESSION['user']['role'] ?? '';

    if (!in_array($currentRole, $roles, true)) {
        http_response_code(403);
        exit('Access denied. You do not have permission to view this page.');
    }
}

function current_user(): array
{
    return $_SESSION['user'] ?? [];
}
