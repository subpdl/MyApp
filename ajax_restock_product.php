<?php
require_once 'includes/db.php';
require_once 'includes/ProductRepository.php';
require_once 'includes/permissions.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
    exit;
}

$product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
$quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 0;

if ($product_id <= 0 || $quantity <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid product ID or quantity.']);
    exit;
}

$new_buy_price = null;
// Only admins can update the buy price during restock
if ($_SESSION['role'] === 'admin' && isset($_POST['buy_price']) && is_numeric($_POST['buy_price']) && $_POST['buy_price'] !== '') {
    $new_buy_price = (float)$_POST['buy_price'];
}

$productRepo = new ProductRepository($conn);

try {
    if ($productRepo->restock($product_id, $quantity, $new_buy_price)) {
        echo json_encode(['success' => true, 'message' => 'Stock updated successfully!']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'An error occurred: ' . $e->getMessage()]);
}
?>