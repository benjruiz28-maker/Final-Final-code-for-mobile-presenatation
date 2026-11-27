<?php
ob_start();
ini_set('display_errors', '0');
error_reporting(E_ALL);
session_start();
header('Content-Type: application/json; charset=utf-8');

function respond($status, $payload)
{
    if (ob_get_length()) {
        ob_clean();
    }
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

require_once __DIR__ . '/../core/active_user.php';
// Only active signed-in users can view the history.
if (!get_active_login_user()) {
    respond(401, ['success' => 0, 'message' => 'Not logged in']);
}

try {
    require_once __DIR__ . '/../core/connections.php';
    // Get each history entry with the related user and product names.
    $stmt = $conn->prepare(
        'SELECT sl.id, sl.created_at, sl.user_id, u.username, u.first_name, u.last_name,
                sl.action_type, sl.product_id, p.name AS product_name, p.sku,
                sl.quantity_changed, sl.platform
         FROM stock_logs sl
         LEFT JOIN users u ON u.user_id = sl.user_id
         LEFT JOIN products p ON p.id = sl.product_id
         ORDER BY sl.created_at DESC, sl.id DESC'
    );
    $stmt->execute();
    $logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $today = date('Y-m-d');
    $stockChangesToday = 0;
    $productChangesToday = 0;
    // Prepare the values for the page and count today's changes.
    foreach ($logs as &$log) {
        $log['id'] = (int) $log['id'];
        $log['user_id'] = $log['user_id'] === null ? null : (int) $log['user_id'];
        $log['product_id'] = (int) $log['product_id'];
        $log['quantity_changed'] = (int) $log['quantity_changed'];
        if ($log['created_at'] !== null && substr($log['created_at'], 0, 10) === $today) {
            if (in_array($log['action_type'], ['STOCK_IN', 'STOCK_OUT'], true)) {
                $stockChangesToday++;
            } elseif (in_array($log['action_type'], ['CREATED', 'UPDATED', 'DELETED'], true)) {
                $productChangesToday++;
            }
        }
    }
    unset($log);

    respond(200, [
        'success' => 1,
        'logs' => $logs,
        'stats' => [
            'total_logs' => count($logs),
            'stock_changes_today' => $stockChangesToday,
            'product_changes_today' => $productChangesToday
        ]
    ]);
} catch (Throwable $e) {
    error_log('Audit log query failed: ' . $e->getMessage());
    respond(500, ['success' => 0, 'message' => 'Could not load audit logs']);
}
