<?php
session_start();
require_once __DIR__ . '/../core/connection.php';
require_once __DIR__ . '/../core/request_input.php';

$jsonResponse = request_wants_json();

// The website form and app send the username and password when signing in.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($jsonResponse) {
        header('Content-Type: application/json; charset=utf-8');
        header('Allow: POST');
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Use POST for login']);
        exit;
    }
    header('Location: ../../login.html');
    exit;
}

try {
    $requestData = read_request_data();
} catch (InvalidArgumentException $e) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}

// Use the username and password only when they are plain text.
$loginInput = isset($requestData['username']) && is_string($requestData['username'])
    ? trim($requestData['username'])
    : '';
$passwordInput = isset($requestData['password']) && is_string($requestData['password'])
    ? $requestData['password']
    : '';

if ($loginInput === '' || $passwordInput === '') {
    if ($jsonResponse) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Username and password are required']);
        exit;
    }
    header('Location: ../../login.html?error=empty_fields');
    exit;
}

$sql = 'SELECT user_id, username, first_name, last_name, password
        FROM users
        WHERE username = :username
          AND status = 1
        LIMIT 1';

$stmt = $pdo->prepare($sql);
$stmt->execute([':username' => $loginInput]);
$user = $stmt->fetch();

// If the password matches, start a fresh sign-in session and save the user's details.
if ($user && hash_equals(strtolower((string) $user['password']), md5($passwordInput))) {
    session_regenerate_id(true);
    $_SESSION['id']        = $user['user_id'];
    $_SESSION['user_id']   = $user['user_id'];
    $_SESSION['user']      = $user['username'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['first_name'] = $user['first_name'];
    $_SESSION['last_name']  = $user['last_name'];
    $_SESSION['role']       = 'USER';

    if ($jsonResponse) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'authenticated' => true,
            'success' => true,
            'user_id' => (int) $user['user_id'],
            'username' => $user['username'],
            'first_name' => $user['first_name'],
            'last_name' => $user['last_name']
        ]);
        exit;
    }

    header('Location: ../../dashboard.html');
    exit;
}

if ($jsonResponse) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Invalid username or password']);
    exit;
}

header('Location: ../../login.html?error=invalid_credentials');
exit;