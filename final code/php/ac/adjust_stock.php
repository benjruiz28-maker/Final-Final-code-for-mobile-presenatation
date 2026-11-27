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

require_once __DIR__ . '/../core/request_input.php';
require_once __DIR__ . '/../core/active_user.php';
// Only active signed-in users can change stock.
if (!get_active_login_user()) {
    respond(401, ['success' => 0, 'message' => 'Not logged in']);
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'PATCH'], true)) {
    header('Allow: PUT, PATCH');
    respond(405, ['success' => 0, 'message' => 'Use PUT or PATCH to adjust stock']);
}

try {
    $requestData = read_request_data();
} catch (InvalidArgumentException $e) {
    respond(400, ['success' => 0, 'message' => $e->getMessage()]);
}

// Check the product number and stock change before updating anything.
$idValue = $requestData['id'] ?? $requestData['product_id'] ?? $_GET['id'] ?? null;
$changeValue = $requestData['quantity_change'] ?? null;
if ((!is_string($idValue) && !is_int($idValue))
    || !ctype_digit((string) $idValue)
    || (int) $idValue < 1) {
    respond(400, ['success' => 0, 'message' => 'A valid product ID is required']);
}
if ((!is_string($changeValue) && !is_int($changeValue))
    || !preg_match('/^-?\d+$/', (string) $changeValue)
    || abs((int) $changeValue) > 1000000000) {
    respond(400, ['success' => 0, 'message' => 'quantity_change must be a whole number between -1000000000 and 1000000000']);
}

$productId = (int) $idValue;
$quantityChange = (int) $changeValue;
$userId = (int) $_SESSION['id'];

try {
    require_once __DIR__ . '/../core/connections.php';
    $conn->query('SET @inventory_app_audit_managed = 1');
    $conn->begin_transaction();

    // Prevent another change from replacing the quantity while it is being saved.
    $productStmt = $conn->prepare('SELECT quantity FROM products WHERE id = ? FOR UPDATE');
    $productStmt->bind_param('i', $productId);
    $productStmt->execute();
    $product = $productStmt->get_result()->fetch_assoc();
    $productStmt->close();

    if (!$product) {
        $conn->rollback();
        respond(404, ['success' => 0, 'message' => 'Product not found']);
    }

    $previousQuantity = (int) $product['quantity'];
    $newQuantity = $previousQuantity + $quantityChange;
    if ($newQuantity < 0) {
        $conn->rollback();
        respond(409, [
            'success' => 0,
            'message' => 'Not enough stock. Only ' . $previousQuantity . ' in stock.'
        ]);
    }
    if ($newQuantity > 1000000000) {
        $conn->rollback();
        respond(400, ['success' => 0, 'message' => 'Quantity is too large']);
    }

    if ($quantityChange !== 0) {
        // Save the new quantity and its history entry together.
        $updateStmt = $conn->prepare('UPDATE products SET quantity = ? WHERE id = ?');
        $updateStmt->bind_param('ii', $newQuantity, $productId);
        $updateStmt->execute();
        $updateStmt->close();

        $action = $quantityChange > 0 ? 'STOCK_IN' : 'STOCK_OUT';
        $platform = 'MOBILE';
        $logStmt = $conn->prepare(
            'INSERT INTO stock_logs (product_id, user_id, action_type, quantity_changed, platform)
             VALUES (?, ?, ?, ?, ?)'
        );
        $logStmt->bind_param('iisis', $productId, $userId, $action, $quantityChange, $platform);
        $logStmt->execute();
        $logStmt->close();
    }

    $conn->commit();
    respond(200, [
        'success' => 1,
        'product_id' => $productId,
        'previous_quantity' => $previousQuantity,
        'quantity' => $newQuantity,
        'quantity_change' => $quantityChange,
        'action_type' => $quantityChange > 0 ? 'STOCK_IN' : ($quantityChange < 0 ? 'STOCK_OUT' : null),
        'platform' => 'MOBILE'
    ]);
} catch (Throwable $e) {
    if (isset($conn) && $conn->connect_errno === 0) {
        $conn->rollback();
    }
    error_log('Stock adjustment failed: ' . $e->getMessage());
    respond(500, ['success' => 0, 'message' => 'Could not adjust stock']);
}
