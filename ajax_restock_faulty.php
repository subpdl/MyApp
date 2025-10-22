<?php
require_once 'includes/db.php';
require_once 'includes/logger.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
$quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 0;

if ($product_id <= 0 || $quantity <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid product or quantity.']);
    exit;
}

$conn->begin_transaction();

try {
    // Decrease faulty quantity and increase sellable quantity
    $stmt = $conn->prepare("UPDATE products SET faulty_quantity = faulty_quantity - ?, quantity = quantity + ? WHERE id = ? AND faulty_quantity >= ?");
    $stmt->bind_param("iiii", $quantity, $quantity, $product_id, $quantity);
    $stmt->execute();

    if ($stmt->affected_rows > 0) {
        $conn->commit();
        log_action('Faulty Stock Restocked', "Product ID: {$product_id}, Quantity: {$quantity} moved from faulty to sellable.");
        echo json_encode(['success' => true, 'message' => 'Stock successfully moved from faulty to sellable.']);
    } else {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Not enough faulty stock to restock or product not found.']);
    }
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>