<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/active_user.php';
// Check that the user is still signed in before returning their details.
$user = get_active_login_user();

if (!$user) {
    http_response_code(401);
    echo json_encode([
        'authenticated' => false,
        'success'       => false,
        'message'       => 'Not logged in'
    ]);
    exit;
}

echo json_encode([
    'authenticated' => true,
    'success'       => true,
    'user_id'       => (int) $user['user_id'],
    'username'      => $user['username'],
    'first_name'    => $user['first_name'],
    'last_name'     => $user['last_name'],
    'role'          => 'USER'
]);