<?php
require_once 'includes/db.php';
require_once 'includes/logger.php';
require_once 'includes/permissions.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit();
}

if (!has_permission('manage_sales')) {
    echo json_encode(['success' => false, 'message' => 'You do not have permission to perform this action.']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);

$sale_id = isset($data['sale_id']) ? (int)$data['sale_id'] : 0;
$remarks = isset($data['remarks']) ? trim($data['remarks']) : '';

if ($sale_id <= 0 || empty($remarks)) {
    echo json_encode(['success' => false, 'message' => 'Invalid data provided. Reason for cancellation is required.']);
    exit();
}

$stmt = $conn->prepare("UPDATE sales SET status = 'cancellation_pending', cancellation_remarks = ? WHERE id = ? AND status = 'completed'");
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error preparing statement.']);
    exit();
}

$stmt->bind_param("si", $remarks, $sale_id);

if ($stmt->execute()) {
    log_action('Cancellation Requested', "Invoice #{$sale_id} marked for cancellation with reason: {$remarks}");
    echo json_encode(['success' => true, 'message' => 'Cancellation request submitted successfully.']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to request cancellation. The invoice may not be in a cancellable state.']);
}

$stmt->close();
$conn->close();