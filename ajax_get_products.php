<?php
require_once 'includes/db.php';
require_once 'includes/ProductRepository.php';

header('Content-Type: application/json');

// --- Fetch Application Settings ---
$settings_result = $conn->query("SELECT setting_key, setting_value FROM settings");
$APP_SETTINGS = [];
while ($row = $settings_result->fetch_assoc()) {
    $APP_SETTINGS[$row['setting_key']] = $row['setting_value'];
}

$productRepo = new ProductRepository($conn);

// --- Get parameters from the request ---
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = $APP_SETTINGS['pagination_limit'] ?? 16; // A good number for a grid layout
$search_term = $_GET['search'] ?? '';
$category_id = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
$brand_id = isset($_GET['brand_id']) ? (int)$_GET['brand_id'] : 0;

$filters = [
    'search' => $search_term,
    'category_id' => $category_id,
    'brand_id' => $brand_id // Add this line to include the brand filter
];

// --- Fetch product data ---
$result = $productRepo->findAllForSalePaginated($filters, $page, $limit);
$products = $result['products'];
$total_pages = $result['total_pages'];

// --- Generate Pagination HTML ---
$pagination_html = '';
if ($total_pages > 1) {
    for ($i = 1; $i <= $total_pages; $i++) {
        // Build query params to preserve filters in pagination links
        $query_params = http_build_query([
            'page' => $i,
            'category_id' => $category_id,
            'brand_id' => $brand_id
        ]);
        $active_class = ($i == $page) ? 'active' : '';
        $pagination_html .= "<a href='?{$query_params}' class='pagination-link {$active_class}'>{$i}</a>";
    }
}

// --- Prepare the final JSON response ---
$response = [
    'products' => $products,
    'pagination_html' => $pagination_html
];

// --- Include categories only on the first page load ---
// This is an optimization to prevent sending the category list with every search/pagination request.
if ($page == 1 && empty($search_term) && $category_id == 0) {
    $categories_result = $conn->query("SELECT id, name FROM categories ORDER BY name ASC");
    $categories = [];
    while ($cat = $categories_result->fetch_assoc()) {
        $categories[] = $cat;
    }
    $response['categories'] = $categories;
}

echo json_encode($response);

$conn->close();
?>