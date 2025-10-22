<?php
session_start();

require_once '../includes/db.php';
require_once '../includes/logger.php';
require_once '../includes/permissions.php';
require_once '../includes/ReturnManager.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_return'])) {
    $original_sale_id = (int)$_POST['original_sale_id'];
    $remarks = $_POST['return_remarks'] ?? null;

    try {
        $returnManager = new ReturnManager($conn, $original_sale_id, $_SESSION['user_id']);
        $returnManager->addItems(
            $_POST['product_id'],
            $_POST['return_qty'],
            $_POST['return_price'],
            $_POST['return_type'],
            $_POST['exchange_product_id'] ?? [], // Pass new exchange items
            $_POST['item_reason']
        );
        if (isset($_POST['exchange_product_id']) && isset($_POST['exchange_qty'])) {
            $returnManager->addNewExchangeItems($_POST['exchange_product_id'], $_POST['exchange_qty']);
        }
        $returnManager->setRemarks($remarks);

        $result = $returnManager->process();
        $credit_note_id = $result['credit_note_id'];

        $_SESSION['toast_message'] = ['message' => "Credit Note #{$credit_note_id} created successfully."];
        header("Location: ../credit_note_invoice.php?id=" . $credit_note_id);
        exit();
    } catch (Exception $e) {
        $_SESSION['toast_message'] = ['message' => 'No items selected for return.', 'error' => true];
        header("Location: ../returns.php?sale_id=" . $original_sale_id);
        exit();
    }
}

// Fallback redirect if accessed directly
header("Location: ../returns.php");
exit();