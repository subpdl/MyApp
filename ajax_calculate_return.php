<?php
require_once 'includes/db.php';
require_once 'includes/ReturnManager.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
    exit;
}

$post_data = json_decode(file_get_contents('php://input'), true);

$original_sale_id = $post_data['original_sale_id'] ?? 0;
$items_to_return = $post_data['items'] ?? [];

if ($original_sale_id <= 0 || empty($items_to_return)) {
    // Return a default zero-state if there's nothing to calculate
    echo json_encode([
        'success' => true,
        'total_returned_value' => 0,
        'total_exchanged_value' => 0,
        'net_difference' => 0
    ]);
    exit;
}

try {
    $returnManager = new ReturnManager($conn, $original_sale_id, $_SESSION['user_id']);
    
    // We need to format the items array for the addItems method
    $returnManager->addItems(
        array_column($items_to_return, 'product_id'),
        array_column($items_to_return, 'quantity'),
        array_column($items_to_return, 'price_per_unit'),
        array_column($items_to_return, 'return_type'),
        array_column($items_to_return, 'exchange_product_id'),
        array_column($items_to_return, 'reason')
    );

    $financials = $returnManager->calculateFinancials();
    echo json_encode(['success' => true, 'data' => $financials]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>