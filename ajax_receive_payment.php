<?php
require_once 'includes/db.php';
require_once 'includes/logger.php';
require_once 'includes/PaymentRepository.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

$sale_id = isset($data['sale_id']) ? (int)$data['sale_id'] : 0;
$amount = isset($data['amount']) ? (float)$data['amount'] : 0;
// Combine the selected date with the current time for accurate sorting.
// Use DateTime to ensure the time respects the PHP timezone setting (Asia/Kathmandu).
$date_part = $data['payment_date'] ?? date('Y-m-d');
$time_part = (new DateTime())->format('H:i:s');
$datetime = $date_part . ' ' . $time_part;
$method = $data['payment_method'] ?? 'cash';
$notes = $data['notes'] ?? null;

if ($sale_id <= 0 || $amount <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid sale ID or amount.']);
    exit;
}

$paymentRepo = new PaymentRepository($conn);

try {
    if ($paymentRepo->receivePayment($sale_id, $amount, $datetime, $method, $_SESSION['user_id'], $notes)) {
        echo json_encode(['success' => true, 'message' => 'Payment recorded successfully!']);
    } else {
        // This case might not be hit if exceptions are used, but it's good for safety.
        echo json_encode(['success' => false, 'message' => 'Failed to record payment.']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>