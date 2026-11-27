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
    echo json_encode($payload);
    exit;
}

require_once __DIR__ . '/../core/active_user.php';
// Only active signed-in users can view products.
if (!get_active_login_user()) {
    respond(401, ['success' => 0, 'message' => 'Not logged in']);
}

$searchInput = $_GET['search'] ?? '';
$categoryId = $_GET['category_id'] ?? '';
$idInput = $_GET['id'] ?? '';
$sort = $_GET['sort'] ?? 'name';

// Check the search, category, product number, and sort choice.
if (!is_string($searchInput)) {
    respond(400, ['success' => 0, 'message' => 'Search must be text']);
}
if (!is_string($categoryId) || ($categoryId !== '' && !ctype_digit($categoryId))) {
    respond(400, ['success' => 0, 'message' => 'Invalid category']);
}
if (!is_string($idInput) || ($idInput !== '' && (!ctype_digit($idInput) || (int) $idInput < 1))) {
    respond(400, ['success' => 0, 'message' => 'Invalid product ID']);
}
if (!is_string($sort)) {
    respond(400, ['success' => 0, 'message' => 'Invalid sort order']);
}

$search = trim($searchInput);
if (strlen($search) > 150) {
    respond(400, ['success' => 0, 'message' => 'Search must be 150 characters or fewer']);
}
if (!in_array($sort, ['name', 'low_stock', 'newest'], true)) {
    respond(400, ['success' => 0, 'message' => 'Invalid sort order']);
}

try {
    require_once __DIR__ . '/../core/connections.php';

    // Use only the sort choices supported by the page.
    $categoryId = $categoryId === '' ? 0 : (int) $categoryId;
    $productId = $idInput === '' ? 0 : (int) $idInput;
    $orderBy = [
        'name' => 'p.name ASC, p.id ASC',
        'low_stock' => '(p.quantity < p.min_stock_threshold) DESC, p.id DESC',
        'newest' => 'p.id DESC'
    ][$sort];
    $sql = 'SELECT p.id, p.name, p.sku, p.category_id, c.name AS category_name,
                   p.description, p.unit_price, p.quantity,
                   p.min_stock_threshold, p.image_path, p.updated_at
            FROM products p
            INNER JOIN categories c ON c.id = p.category_id
            WHERE (? = ? OR p.name LIKE CONCAT("%", ?, "%")
                          OR p.sku LIKE CONCAT("%", ?, "%")
                          OR p.description LIKE CONCAT("%", ?, "%"))
              AND (? = 0 OR p.category_id = ?)
              AND (? = 0 OR p.id = ?)
            ORDER BY ' . $orderBy;
    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        'sssssiiii',
        $search,
        $search,
        $search,
        $search,
        $search,
        $categoryId,
        $categoryId,
        $productId,
        $productId
    );
    $stmt->execute();
    $products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Prepare product numbers and image links for the website and app.
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $basePath = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
    foreach ($products as &$product) {
        $product['id'] = (int) $product['id'];
        $product['category_id'] = (int) $product['category_id'];
        $product['unit_price'] = (float) $product['unit_price'];
        $product['quantity'] = (int) $product['quantity'];
        $product['min_stock_threshold'] = (int) $product['min_stock_threshold'];
        $product['is_low_stock'] = $product['quantity'] < $product['min_stock_threshold'];
        $product['image_url'] = $product['image_path']
            ? $scheme . '://' . $host . $basePath . '/' . ltrim($product['image_path'], '/')
            : null;
    }
    unset($product);

    respond(200, ['success' => 1, 'message' => 'Products loaded', 'products' => $products]);
} catch (Throwable $e) {
    error_log('Product list failed: ' . $e->getMessage());
    respond(500, ['success' => 0, 'message' => 'Could not load products']);
}
