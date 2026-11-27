<?php
session_start();
require_once __DIR__ . '/../core/request_input.php';

$jsonResponse = request_wants_json();
// Only allow the sign-out methods used by the website and app.
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    if ($jsonResponse) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        exit;
    }
    http_response_code(405);
    exit;
}

// Clear the saved sign-in details and remove the session cookie.
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

if ($jsonResponse) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'message' => 'Logged out']);
    exit;
}

header('Location: ../../login.html');
exit;