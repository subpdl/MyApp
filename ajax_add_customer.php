<?php
require_once 'includes/db.php';
require_once 'includes/CustomerRepository.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (empty($_POST['name'])) {
    echo json_encode(['success' => false, 'message' => 'Customer name is required.']);
    exit;
}

$customerRepo = new CustomerRepository($conn);

$customer = new Customer();
$customer->name = trim($_POST['name']);
$customer->email = !empty($_POST['email']) ? trim($_POST['email']) : null;
$customer->phone = !empty($_POST['phone']) ? trim($_POST['phone']) : null;
$customer->address = !empty($_POST['address']) ? trim($_POST['address']) : null;

try {
    if ($customerRepo->save($customer)) {
        echo json_encode([
            'success' => true,
            'message' => 'Customer added successfully!',
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name
            ]
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save customer.']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'An error occurred: ' . $e->getMessage()]);
}
?>