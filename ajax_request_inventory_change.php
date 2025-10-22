<?php
header('Content-Type: application/json');

require_once 'includes/db.php';
require_once 'includes/ProductRepository.php';
require_once 'includes/CategoryRepository.php';
require_once 'includes/BrandRepository.php';
require_once 'includes/logger.php';

$response = ['success' => false, 'message' => 'An unknown error occurred.'];

if (!isset($_SESSION['user_id'])) {
    $response['message'] = 'Authentication required.';
    echo json_encode($response);
    exit;
}

$action = $_GET['action'] ?? '';
$user_id = $_SESSION['user_id'];

try {
    switch ($action) {
        case 'delete_product':
            $productRepo = new ProductRepository($conn);
            $product_id = (int)($_POST['product_id'] ?? 0);
            $remarks = trim($_POST['remarks'] ?? '');

            if ($product_id > 0 && !empty($remarks)) {
                $productRepo->requestChange('delete_product', $product_id, null, $user_id, $remarks);
                log_action('Product Deletion Requested', "Product ID: {$product_id}");
                $response = ['success' => true, 'message' => 'Product deletion request submitted successfully.'];
            } else {
                $response['message'] = 'Invalid product ID or missing reason for deletion.';
            }
            break;

        case 'delete_category':
            $categoryRepo = new CategoryRepository($conn);
            $category_id = (int)($_POST['category_id'] ?? 0);
            $remarks = trim($_POST['remarks'] ?? '');

            if ($category_id > 0 && !empty($remarks)) {
                $categoryRepo->requestChange('delete_category', $category_id, null, $user_id, $remarks);
                log_action('Category Deletion Requested', "Category ID: {$category_id}");
                $response = ['success' => true, 'message' => 'Category deletion request submitted successfully.'];
            } else {
                $response['message'] = 'Invalid category ID or missing reason for deletion.';
            }
            break;

        case 'delete_brand':
            $brandRepo = new BrandRepository($conn);
            $brand_id = (int)($_POST['brand_id'] ?? 0);
            $remarks = trim($_POST['remarks'] ?? '');

            if ($brand_id > 0 && !empty($remarks)) {
                $brandRepo->requestChange('delete_brand', $brand_id, null, $user_id, $remarks);
                log_action('Brand Deletion Requested', "Brand ID: {$brand_id}");
                $response = ['success' => true, 'message' => 'Brand deletion request submitted successfully.'];
            } else {
                $response['message'] = 'Invalid brand ID or missing reason for deletion.';
            }
            break;

        default:
            $response['message'] = 'Invalid action specified.';
            break;
    }
} catch (Exception $e) {
    $response['message'] = 'Error submitting request: ' . $e->getMessage();
}

echo json_encode($response);