<?php

require_once __DIR__ . '/connection.php';

// Check that the signed-in user still has an active account.
function get_active_login_user()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $userId = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
    if (!is_scalar($userId) || !ctype_digit((string) $userId)) {
        return null;
    }

    global $pdo;
    $stmt = $pdo->prepare(
        'SELECT user_id, username, first_name, last_name, status
         FROM users
         WHERE user_id = :user_id
         LIMIT 1'
    );
    $stmt->execute([':user_id' => (int) $userId]);
    $user = $stmt->fetch();

    if (!$user || (int) $user['status'] !== 1) {
        $_SESSION = [];
        session_destroy();
        return null;
    }

    $_SESSION['id'] = (int) $user['user_id'];
    $_SESSION['user_id'] = (int) $user['user_id'];
    $_SESSION['user'] = $user['username'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['first_name'] = $user['first_name'];
    $_SESSION['last_name'] = $user['last_name'];
    $_SESSION['role'] = 'USER';

    return $user;
}
