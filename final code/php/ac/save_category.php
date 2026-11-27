<?php
ob_start();
ini_set('display_errors', '0');
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
session_start();
header('Content-Type: application/json; charset=utf-8');

// Send the result in a format the app can read.
function respond($status, $payload)
{
    if (ob_get_length()) {
        ob_clean();
    }
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function post_value($key, $data)
{
    if (!isset($data[$key])) {
        return '';
    }
    if (!is_string($data[$key]) && !is_int($data[$key]) && !is_float($data[$key])) {
        respond(400, ['success' => 0, 'message' => 'Invalid ' . $key]);
    }
    return trim((string) $data[$key]);
}

require_once __DIR__ . '/../core/request_input.php';
require_once __DIR__ . '/../core/active_user.php';
// Only active signed-in users can change categories.
if (!get_active_login_user()) {
    respond(401, ['success' => 0, 'message' => 'Not logged in']);
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT'], true)) {
    header('Allow: POST, PUT');
    respond(405, ['success' => 0, 'message' => 'Method not allowed']);
}

try {
    $requestData = read_request_data();
} catch (InvalidArgumentException $e) {
    respond(400, ['success' => 0, 'message' => $e->getMessage()]);
}

$idInput = post_value('id', $requestData);
if ($idInput === '' && isset($_GET['id'])) {
    $idInput = is_string($_GET['id']) ? trim($_GET['id']) : '';
}
$name = post_value('name', $requestData);
$description = post_value('description', $requestData);

// Check the category name and description before saving them.
if ($idInput !== '' && (!ctype_digit($idInput) || (int) $idInput < 1)) {
    respond(400, ['success' => 0, 'message' => 'Invalid category']);
}
if ($_SERVER['REQUEST_METHOD'] === 'PUT' && $idInput === '') {
    respond(400, ['success' => 0, 'message' => 'A category ID is required for updates']);
}
if ($name === '' || strlen($name) > 100) {
    respond(400, ['success' => 0, 'message' => 'Name is required and must be 100 characters or fewer']);
}
if (strlen($description) > 10000) {
    respond(400, ['success' => 0, 'message' => 'Description is too long']);
}

try {
    require_once __DIR__ . '/../core/connections.php';
    if ($idInput === '') {
        // Add a new category when no category number was sent.
        $stmt = $conn->prepare('INSERT INTO categories (name, description) VALUES (?, ?)');
        $stmt->bind_param('ss', $name, $description);
        $stmt->execute();
        $stmt->close();
        respond(201, ['success' => 1, 'message' => 'Category added']);
    }

    // Change the details of the selected category.
    $id = (int) $idInput;
    $stmt = $conn->prepare('UPDATE categories SET name = ?, description = ? WHERE id = ?');
    $stmt->bind_param('ssi', $name, $description, $id);
    $stmt->execute();
    $changed = $stmt->affected_rows;
    $stmt->close();

    $existsStmt = $conn->prepare('SELECT id FROM categories WHERE id = ? LIMIT 1');
    $existsStmt->bind_param('i', $id);
    $existsStmt->execute();
    $exists = $existsStmt->get_result()->num_rows === 1;
    $existsStmt->close();
    if (!$exists) {
        respond(404, ['success' => 0, 'message' => 'Category not found']);
    }

    respond(200, ['success' => 1, 'message' => $changed ? 'Category updated' : 'Category unchanged']);
} catch (mysqli_sql_exception $e) {
    error_log('Category save failed: ' . $e->getMessage());
    if ((int) $e->getCode() === 1062) {
        respond(409, ['success' => 0, 'message' => 'A category with that name already exists']);
    }
    respond(500, ['success' => 0, 'message' => 'Could not save category']);
} catch (Throwable $e) {
    error_log('Category save failed: ' . $e->getMessage());
    respond(500, ['success' => 0, 'message' => 'Could not save category']);
}
