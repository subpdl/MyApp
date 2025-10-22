<?php
require_once 'includes/db.php';
require_once 'includes/logger.php';
require_once 'includes/permissions.php';
require_once 'includes/ExpenseRepository.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit();
}

if (!has_permission('manage_expenses')) {
    echo json_encode(['success' => false, 'message' => 'You do not have permission to perform this action.']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);

$expense_id = isset($data['expense_id']) ? (int)$data['expense_id'] : 0;
$remarks = isset($data['remarks']) ? trim($data['remarks']) : '';
$type = $data['type'] ?? '';

if ($expense_id <= 0 || empty($remarks) || !in_array($type, ['edit', 'delete'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid data provided.']);
    exit();
}

$expenseRepo = new ExpenseRepository($conn);

if ($type === 'delete') {
    if ($expenseRepo->requestDelete($expense_id, $remarks)) {
        log_action('Expense Deletion Requested', "Expense ID: {$expense_id} with reason: {$remarks}");
        echo json_encode(['success' => true, 'message' => 'Deletion request submitted successfully.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to request deletion.']);
    }
}

$conn->close();