<?php
// This file needs to handle POST logic before any HTML is sent.
require_once 'includes/db.php'; // Establishes session
require_once 'includes/ProductRepository.php';
require_once 'includes/CategoryRepository.php';
require_once 'includes/BrandRepository.php';
require_once 'includes/ExpenseRepository.php'; // For expense actions
require_once 'includes/logger.php'; // For log_action()
require_once 'includes/permissions.php'; // For has_permission()

// --- Handle Approve/Reject Actions ---
// This block must run BEFORE any HTML is outputted.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['sale_id']) || isset($_POST['expense_id']) || isset($_POST['change_request_id']))) {
    
    // Handle Cancellation Requests
    if (isset($_POST['sale_id'])) {
    $sale_id = (int)$_POST['sale_id'];
    $action = $_POST['action'];
    try {
        if ($action === 'approve') {
            $conn->begin_transaction();
            
            // Find the original Sale ID and customer details
            $check_stmt = $conn->prepare("SELECT id, customer_id, amended_from_sale_id FROM sales WHERE id = ?");
            $check_stmt->bind_param("i", $sale_id);
            $check_stmt->execute();
            $sale_info = $check_stmt->get_result()->fetch_assoc();
            $original_sale_id = $sale_info['amended_from_sale_id'] ?? $sale_info['id'];
            $customer_id = $sale_info['customer_id'];
            
            // Get all items from the ORIGINAL sale to restock them.
            $items_stmt = $conn->prepare("SELECT product_id, quantity FROM sale_items WHERE sale_id = ?");
            $items_stmt->bind_param("i", $original_sale_id);
            $items_stmt->execute();
            $items_result = $items_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            
            // Restock all original items.
            $stock_update_stmt = $conn->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
            foreach ($items_result as $item) {
                $stock_update_stmt->bind_param("ii", $item['quantity'], $item['product_id']);
                $stock_update_stmt->execute();
            }
            
            // Get all IDs in the chain by traversing forward from the original invoice.
            $all_ids_in_chain = [];
            $current_id_in_chain = $original_sale_id;
            $find_child_stmt = $conn->prepare("SELECT amended_to_sale_id FROM sales WHERE id = ?");
            $find_child_stmt->bind_param("i", $current_id_in_chain);

            while ($current_id_in_chain !== null) {
                $all_ids_in_chain[] = $current_id_in_chain;
                $find_child_stmt->execute();
                $result = $find_child_stmt->get_result();
                $child_id = $result->fetch_assoc()['amended_to_sale_id'] ?? null;
                $result->free(); // Free the result set to allow re-execution in the loop
                $current_id_in_chain = $child_id;
            }

            // Mark all related invoices in the transaction chain as 'cancelled'.
            $sale_update_stmt = $conn->prepare("UPDATE sales SET status = 'cancelled', payment_status = 'cancelled' WHERE id = ?");
            foreach ($all_ids_in_chain as $id_to_cancel) {
                $sale_update_stmt->bind_param("i", $id_to_cancel); // 'cancelled' status removes it from due payments list.
                $sale_update_stmt->execute();
            }
            
            $conn->commit();
            log_action('Invoice Cancellation Approved', "Cancellation request for Invoice #{$sale_id} was approved. Stock was restocked.");
            $_SESSION['toast_message'] = ['message' => "Invoice #{$sale_id} has been successfully cancelled."];

        } elseif ($action === 'reject') {
            // NEW LOGIC: If a cancellation is rejected, the invoice becomes active again by setting its status back to 'completed'.
            $sale_update_stmt = $conn->prepare("UPDATE sales SET status = 'completed' WHERE id = ? AND status = 'cancellation_pending'");
            $sale_update_stmt->bind_param("s", $sale_id);
            $sale_update_stmt->execute();

            log_action('Cancellation Rejected', "Cancellation request for Invoice #{$sale_id} was rejected.");
            $_SESSION['toast_message'] = ['message' => "Cancellation request for invoice #{$sale_id} has been rejected."];
        }
        header("Location: requests.php");
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['toast_message'] = ['message' => 'Error: ' . $e->getMessage(), 'error' => true];
        header("Location: requests.php");
        exit();
    }
    }
    // Handle Expense Change Requests
    elseif (isset($_POST['expense_id'])) {
        $expense_id = (int)$_POST['expense_id'];
        $action = $_POST['action'];
        $expenseRepo = new ExpenseRepository($conn);
        $expense = $expenseRepo->find($expense_id);

        try {
            if ($action === 'approve' && $expense) {
                if ($expense['status'] === 'delete_pending') {
                    $expenseRepo->delete($expense_id);
                    log_action('Expense Deletion Approved', "Expense ID: {$expense_id} was permanently deleted.");
                    $_SESSION['toast_message'] = ['message' => "Expense #{$expense_id} has been deleted."];
                } elseif ($expense['status'] === 'edit_pending' && !empty($expense['edit_data'])) {
                    $new_data = json_decode($expense['edit_data'], true);
                    $expenseRepo->update($expense_id, $new_data['expense_date'], $new_data['category'], $new_data['amount'], $new_data['description']);
                    // Clear the pending data but keep remarks for the log
                    $conn->query("UPDATE expenses SET status = 'approved', edit_data = NULL WHERE id = $expense_id");
                    log_action('Expense Edit Approved', "Expense ID: {$expense_id} was updated.");
                    $_SESSION['toast_message'] = ['message' => "Expense #{$expense_id} has been updated."];
                }
            } elseif ($action === 'reject' && $expense) {
                // Revert status and clear pending data, but keep remarks for the log
                $conn->query("UPDATE expenses SET status = 'rejected', edit_data = NULL WHERE id = $expense_id");
                log_action('Expense Change Rejected', "Request for expense #{$expense_id} was rejected.");
                $_SESSION['toast_message'] = ['message' => "Request for expense #{$expense_id} has been rejected."];
            }
        } catch (Exception $e) {
            $_SESSION['toast_message'] = ['message' => 'Error processing expense request: ' . $e->getMessage(), 'error' => true];
        }
        header("Location: requests.php");
        exit();
    }
    // Handle Inventory Change Requests
    elseif (isset($_POST['change_request_id'])) {
        $request_id = (int)$_POST['change_request_id'];
        $action = $_POST['action'];
        $rejection_reason = $_POST['rejection_reason'] ?? null;
        $admin_id = $_SESSION['user_id'];

        $req_stmt = $conn->prepare("SELECT * FROM change_requests WHERE id = ? AND status = 'pending'");
        $req_stmt->bind_param("i", $request_id);
        $req_stmt->execute();
        $request = $req_stmt->get_result()->fetch_assoc();

        if (!$request) {
            $_SESSION['toast_message'] = ['message' => 'Request not found or already processed.', 'error' => true];
            header("Location: requests.php");
            exit();
        }

        try {
            $conn->begin_transaction();

            if ($action === 'approve') {
                $productRepo = new ProductRepository($conn);
                $categoryRepo = new CategoryRepository($conn);
                $brandRepo = new BrandRepository($conn);
                $request_data_decoded = json_decode($request['request_data'], true);
                $data = $request_data_decoded['new'] ?? $request_data_decoded; // Use 'new' data, with fallback for old format

                switch ($request['request_type']) {
                    case 'add_product':
                        $product = new Product();
                        // Populate product from $data, ensuring all fields are set
                        foreach ($data as $key => $value) if (property_exists($product, $key)) $product->$key = $value;
                        $product->id = null; // Ensure it's a new product
                        $productRepo->save($product);
                        break;
                    case 'edit_product':
                        $product = $productRepo->find($request['target_id']);
                        if (!$product) throw new Exception("Product to edit not found.");
                        // Populate product from $data
                        foreach ($data as $key => $value) if (property_exists($product, $key)) $product->$key = $value;
                        $productRepo->save($product);
                        break;
                    case 'delete_product':
                        $productRepo->delete($request['target_id']);
                        break;
                    case 'add_category':
                        $categoryRepo->save($data['name'], $data['default_margin_percent'] ?? null);
                        break;
                    case 'edit_category':
                        $categoryRepo->save($data['name'], $data['default_margin_percent'] ?? null, $request['target_id']);
                        break;
                    case 'delete_category':
                        $categoryRepo->delete($request['target_id']);
                        break;
                    case 'add_brand':
                        $brandRepo->save($data['name']);
                        break;
                    case 'edit_brand':
                        $brandRepo->save($data['name'], $request['target_id']);
                        break;
                    case 'delete_brand':
                        $brandRepo->delete($request['target_id']);
                        break;
                }

                $update_stmt = $conn->prepare("UPDATE change_requests SET status = 'approved', approved_by_id = ?, approved_at = NOW() WHERE id = ?");
                $update_stmt->bind_param("ii", $admin_id, $request_id);
                $update_stmt->execute();
                
                log_action('Inventory Change Approved', "Request #{$request_id} ({$request['request_type']}) approved.");
                $_SESSION['toast_message'] = ['message' => "Request #{$request_id} has been approved."];

            } elseif ($action === 'reject') {
                if (empty($rejection_reason)) {
                    throw new Exception("Rejection reason is required.");
                }
                $update_stmt = $conn->prepare("UPDATE change_requests SET status = 'rejected', approved_by_id = ?, approved_at = NOW(), rejection_reason = ? WHERE id = ?");
                $update_stmt->bind_param("isi", $admin_id, $rejection_reason, $request_id);
                $update_stmt->execute();

                log_action('Inventory Change Rejected', "Request #{$request_id} ({$request['request_type']}) rejected.");
                $_SESSION['toast_message'] = ['message' => "Request #{$request_id} has been rejected."];
            }

            $conn->commit();

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['toast_message'] = ['message' => 'Error processing request: ' . $e->getMessage(), 'error' => true];
        }

        header("Location: requests.php");
        exit();
    }


}

// Now that POST logic is done, we can start outputting the page.
include 'includes/header.php';

// --- Security Check ---
if (!has_permission('manage_settings')) { // Only admins should see this page
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$all_pending_requests = [];

// 1. Fetch Pending Cancellation Requests
$cancellation_sql = "SELECT s.id, s.invoice_number, s.sale_date, s.total_amount, COALESCE(c.name, s.walkin_customer_name, 'Walk-in') as customer_name, u.full_name as requester_name FROM sales s LEFT JOIN customers c ON s.customer_id = c.id JOIN users u ON s.user_id = u.id WHERE s.status = 'cancellation_pending'";
$cancellations = $conn->query($cancellation_sql)->fetch_all(MYSQLI_ASSOC);
foreach ($cancellations as $req) {
    $all_pending_requests[] = [
        'request_id' => $req['id'],
        'request_timestamp' => $req['sale_date'],
        'request_type' => 'Invoice Cancellation',
        'request_category' => 'cancellation',
        'requester_name' => $req['requester_name'],
        'summary' => "Cancel Invoice #" . ($req['invoice_number'] ?? $req['id']) . " for " . $req['customer_name'],
        'details_json' => json_encode([
            "Invoice #" => htmlspecialchars($req['invoice_number'] ?? $req['id']),
            "Date" => date("Y-m-d H:i", strtotime($req['sale_date'])),
            "Customer" => htmlspecialchars($req['customer_name']),
            "Amount" => "Rs. " . format_nepali_currency($req['total_amount'])
        ])
    ];
}

// 3. Fetch Pending Expense Requests
$expense_sql = "SELECT e.*, u.full_name as requester_name FROM expenses e JOIN users u ON e.user_id = u.id WHERE e.status IN ('edit_pending', 'delete_pending')";
$expenses = $conn->query($expense_sql)->fetch_all(MYSQLI_ASSOC);
foreach ($expenses as $req) {
    $type = $req['status'] === 'edit_pending' ? 'Expense Edit' : 'Expense Deletion';
    $all_pending_requests[] = [
        'request_id' => $req['id'],
        'request_timestamp' => $req['expense_date'], // Using expense_date as the primary time ref
        'request_type' => $type,
        'request_category' => 'expense',
        'requester_name' => $req['requester_name'],
        'summary' => $type . " for '" . htmlspecialchars($req['category']) . "' (Rs. " . format_nepali_currency($req['amount']) . ")",
        'details_json' => json_encode(['details' => 'See review for full details.']) // Details are complex, handled by JS
    ];
}

// 4. Fetch Pending Inventory Change Requests
$inventory_sql = "SELECT cr.*, u.full_name as requester_name FROM change_requests cr JOIN users u ON cr.requested_by_id = u.id WHERE cr.status = 'pending'";
$inventory_requests = $conn->query($inventory_sql)->fetch_all(MYSQLI_ASSOC);
foreach ($inventory_requests as $req) {
    $type = ucwords(str_replace('_', ' ', $req['request_type']));
    $all_pending_requests[] = [
        'request_id' => $req['id'],
        'request_timestamp' => $req['requested_at'],
        'request_type' => 'Inventory: ' . $type,
        'request_category' => 'inventory',
        'requester_name' => $req['requester_name'],
        'summary' => $type . " for " . ($req['target_id'] ? "ID #" . $req['target_id'] : "New Item"),
        'details_json' => json_encode(['details' => 'See review for full details.']) // Details are complex, handled by JS
    ];
}

// Sort all requests by date, descending
usort($all_pending_requests, function($a, $b) {
    return strtotime($b['request_timestamp']) - strtotime($a['request_timestamp']);
});

// --- Processed Requests Filtering and Pagination ---
$processed_filters = [
    'start_date' => $_GET['start_date'] ?? '',
    'end_date' => $_GET['end_date'] ?? '',
    'type' => $_GET['type'] ?? '',
    'status' => $_GET['status'] ?? ''
];

$view = $_GET['view'] ?? 'pending'; // 'pending' or 'activity'
$limit = $APP_SETTINGS['pagination_limit'] ?? 15;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$count_queries = [];

$date_filter = '';
if (!empty($processed_filters['start_date'])) $date_filter .= " AND request_date >= '{$conn->real_escape_string($processed_filters['start_date'])}' ";
if (!empty($processed_filters['end_date'])) $date_filter .= " AND request_date <= '{$conn->real_escape_string($processed_filters['end_date'])} 23:59:59' ";

$status_filter = '';
if (!empty($processed_filters['status'])) $status_filter = " AND status = '{$conn->real_escape_string($processed_filters['status'])}' ";

$request_types = [
    'cancellation' => "SELECT id, sale_date as request_date, 'Invoice Cancellation' as type, 'cancellation' as category, status COLLATE utf8mb4_general_ci as status, cancellation_remarks COLLATE utf8mb4_general_ci as remarks FROM sales WHERE status IN ('cancelled', 'returned') AND cancellation_remarks IS NOT NULL",
    'inventory' => "SELECT id, requested_at as request_date, 'Inventory Change' as type, 'inventory' as category, status COLLATE utf8mb4_general_ci as status, remarks COLLATE utf8mb4_general_ci as remarks FROM change_requests WHERE status IN ('approved', 'rejected')",
    'expense' => "SELECT id, expense_date as request_date, 'Expense Change' as type, 'expense' as category, status COLLATE utf8mb4_general_ci as status, request_remarks COLLATE utf8mb4_general_ci as remarks FROM expenses WHERE status IN ('deleted', 'rejected') OR (status='approved' AND request_remarks IS NOT NULL)"
];

if (!empty($processed_filters['type']) && isset($request_types[$processed_filters['type']])) {
    $base_queries = [$request_types[$processed_filters['type']]];
} else {
    $base_queries = $request_types;
}

$full_query = "";
$count_query = "";

$counter = 0;
foreach ($base_queries as $i => $query) {
    if ($counter > 0) {
        $full_query .= " UNION ALL ";
        $count_query .= " UNION ALL ";
    }
    // The original query is wrapped to be used in the final query
    $full_query .= "($query)";
    // For the count query, we replace the SELECT list with COUNT(*)
    $from_position = stripos($query, ' FROM ');
    $count_query .= "(SELECT COUNT(*) as c " . substr($query, $from_position) . ")";
    $counter++;
}

$final_query = "SELECT * FROM ({$full_query}) as all_requests WHERE 1=1 {$date_filter} {$status_filter} ORDER BY request_date DESC LIMIT {$limit} OFFSET {$offset}";
$processed_requests_result = $conn->query($final_query);
if (!$processed_requests_result) {
    // This will show the error instead of crashing.
    die("Error in processed requests query: " . $conn->error);
}
$processed_requests = $processed_requests_result->fetch_all(MYSQLI_ASSOC);

$total_records_query = "SELECT SUM(c) as total FROM ({$count_query}) as counts WHERE 1=1 {$date_filter} {$status_filter}";
$total_result = $conn->query($total_records_query);

if ($total_result) {
    $total_records = $total_result->fetch_assoc()['total'] ?? 0;
} else {
    // Fallback if the count query fails (less efficient)
    $total_records_query_fallback = "SELECT COUNT(*) as total FROM ({$full_query}) as all_requests WHERE 1=1 {$date_filter} {$status_filter}";
    $total_records = $conn->query($total_records_query_fallback)->fetch_assoc()['total'] ?? 0;
}

$total_pages = ceil($total_records / $limit);
?>

<div class="card">
    <h2>Admin Requests</h2>
    <div class="tab-nav">
        <a href="requests.php?view=pending" class="tab-link <?php echo ($view === 'pending') ? 'active' : ''; ?>">
            <i class="fa-solid fa-inbox"></i> Pending Requests
            <?php if (count($all_pending_requests) > 0): ?>
                <span class="notification-badge" style="margin-left: 8px;"><?php echo count($all_pending_requests); ?></span>
            <?php endif; ?>
        </a>
        <a href="requests.php?view=activity" class="tab-link <?php echo ($view === 'activity') ? 'active' : ''; ?>"><i class="fa-solid fa-clock-rotate-left"></i> Recent Activity</a>
    </div>
</div>

<?php if ($view === 'pending'): ?>
<div class="card">
    <p>Review the following requests. Approving or rejecting an item will process it and move it to the activity log.</p>
    <div class="table-container">
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Summary</th>
                    <th>Requested By</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (count($all_pending_requests) > 0): ?>
                <?php foreach($all_pending_requests as $req): ?>
                    <tr 
                        data-request-id="<?php echo $req['request_id']; ?>"
                        data-request-type="<?php echo htmlspecialchars($req['request_type']); ?>"
                        data-request-category="<?php echo $req['request_category']; ?>"
                        data-details='<?php echo $req['details_json']; ?>'
                    >
                        <td data-label="Date"><?php echo date("Y-m-d H:i", strtotime($req['request_timestamp'])); ?></td>
                        <td data-label="Type">
                            <?php 
                                $badge_class = 'status-edit_pending'; // Default
                                if (str_contains(strtolower($req['request_type']), 'cancellation') || str_contains(strtolower($req['request_type']), 'deletion')) {
                                    $badge_class = 'status-delete_pending';
                                } elseif (str_contains(strtolower($req['request_type']), 'credit note')) {
                                    $badge_class = 'status-returned';
                                }
                            ?>
                            <span class="status-badge <?php echo $badge_class; ?>"><?php echo htmlspecialchars($req['request_type']); ?></span>
                        </td>
                        <td data-label="Summary"><?php echo htmlspecialchars($req['summary']); ?></td>
                        <td data-label="Requested By"><?php echo htmlspecialchars($req['requester_name']); ?></td>
                        <td data-label="Actions" class="action-links">
                            <button type="button" class="btn btn-small review-btn">Review</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="5" style="text-align: center;">No pending requests found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if ($view === 'activity'): ?>
<div class="card">
    <p>A log of all approved or rejected requests.</p>

    <form action="requests.php" method="get" class="form-grid" style="align-items: end; gap: 15px; margin-bottom: 20px;">
        <input type="hidden" name="view" value="activity">
        <div class="form-group">
            <label for="start_date">Start Date</label>
            <input type="hidden" name="start_date" id="start_date_ad" value="<?php echo htmlspecialchars($processed_filters['start_date']); ?>"><input type="text" id="start_date_bs" class="nepali-datepicker-input" data-hidden-input="start_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
        </div>
        <div class="form-group">
            <label for="end_date">End Date</label>
            <input type="hidden" name="end_date" id="end_date_ad" value="<?php echo htmlspecialchars($processed_filters['end_date']); ?>"><input type="text" id="end_date_bs" class="nepali-datepicker-input" data-hidden-input="end_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
        </div>
        <div class="form-group">
            <label for="filter_type">Request Type</label>
            <select name="type" id="filter_type">
                <option value="">All Types</option>
                <option value="cancellation" <?php echo ($processed_filters['type'] == 'cancellation') ? 'selected' : ''; ?>>Invoice Cancellation</option>
                <option value="inventory" <?php echo ($processed_filters['type'] == 'inventory') ? 'selected' : ''; ?>>Inventory Change</option>
                <option value="expense" <?php echo ($processed_filters['type'] == 'expense') ? 'selected' : ''; ?>>Expense Change</option>
            </select>
        </div>
        <div class="form-group">
            <label for="filter_status">Status</label>
            <select name="status" id="filter_status">
                <option value="">All Statuses</option>
                <option value="approved" <?php echo ($processed_filters['status'] == 'approved') ? 'selected' : ''; ?>>Approved</option>
                <option value="rejected" <?php echo ($processed_filters['status'] == 'rejected') ? 'selected' : ''; ?>>Rejected</option>
                <option value="cancelled" <?php echo ($processed_filters['status'] == 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                <option value="deleted" <?php echo ($processed_filters['status'] == 'deleted') ? 'selected' : ''; ?>>Deleted</option>
            </select>
        </div>
        <div class="form-actions" style="margin-top: 0;">
            <button type="submit" class="btn">Filter</button>
            <a href="requests.php?view=activity" class="btn btn-secondary">Clear</a>
        </div>
    </form>

    <div class="table-container">
        <table class="styled-table">
            <thead><tr><th>Request ID</th><th>Date</th><th>Type</th><th>Status</th><th>Remarks</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (count($processed_requests) > 0): foreach($processed_requests as $req): ?>
                <tr
                    data-request-id="<?php echo $req['id']; ?>"
                    data-request-type="<?php echo htmlspecialchars($req['type']); ?>"
                    data-request-category="<?php echo $req['category']; ?>"
                    data-details='{}'
                    data-is-processed="true"
                >
                    <td data-label="Request ID">#<?php echo htmlspecialchars($req['id']); ?></td>
                    <td data-label="Date"><?php echo date("Y-m-d H:i", strtotime($req['request_date'])); ?></td>
                    <td data-label="Type"><?php echo htmlspecialchars($req['type']); ?></td>
                    <td data-label="Status"><span class="status-badge status-<?php echo strtolower($req['status']); ?>"><?php echo htmlspecialchars(ucfirst($req['status'])); ?></span></td>
                    <td data-label="Remarks" title="<?php echo htmlspecialchars($req['remarks'] ?? ''); ?>"><?php echo !empty($req['remarks']) ? substr(htmlspecialchars($req['remarks']), 0, 50) . '...' : 'N/A'; ?></td>
                    <td data-label="Actions" class="action-links">
                        <button type="button" class="btn btn-small btn-secondary review-btn">Details</button>
                    </td>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="6" style="text-align: center;">No activity found for the selected criteria.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination Controls -->
    <div style="margin-top: 20px; text-align: center;">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <?php
                $query_params = http_build_query(array_merge($processed_filters, ['page' => $i, 'view' => 'activity']));
            ?>
            <a href="?<?php echo $query_params; ?>" style="padding: 5px 10px; margin: 2px; background-color: <?php echo $i == $page ? 'var(--primary-color)' : '#ddd'; ?>; color: <?php echo $i == $page ? '#fff' : '#333'; ?>; text-decoration: none; border-radius: 3px;">
                <?php echo $i; ?>
            </a>
        <?php endfor; ?>
    </div>
</div>
<?php endif; ?>

<!-- Rejection Reason Modal -->
<div class="modal-overlay" id="rejection-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Reason for Rejection</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <form id="rejection-form" action="requests.php" method="post">
            <input type="hidden" name="change_request_id" id="rejection-request-id">
            <input type="hidden" name="action" value="reject">
            <div class="modal-body">
                <div class="form-group">
                    <label for="rejection_reason">Rejection Reason <span style="color:red;">*</span></label>
                    <textarea id="rejection_reason" name="rejection_reason" rows="3" required placeholder="e.g., Incorrect price, duplicate item, etc."></textarea>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary close-modal-btn">Cancel</button><button type="submit" class="btn btn-danger">Confirm Rejection</button></div>
        </form>
    </div>
</div>
<?php include 'includes/footer.php'; ?>

<!-- Universal Review Modal -->
<div class="modal-overlay" id="review-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="review-modal-title">Review Request</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <div class="modal-body">
            <div id="review-modal-details" class="details-grid"></div>
            <div id="review-modal-rejection-reason-container" style="display: none; margin-top: 20px;">
                <div class="form-group">
                    <label for="review-modal-rejection-reason">Reason for Rejection <span style="color:red;">*</span></label>
                    <textarea id="review-modal-rejection-reason" name="rejection_reason" rows="3" required placeholder="e.g., Incorrect price, duplicate item, etc."></textarea>
                </div>
            </div>
        </div>
        <div class="modal-footer" id="review-modal-footer">
            <!-- Buttons will be injected here by JS -->
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const reviewModal = document.getElementById('review-modal');
    const reviewModalTitle = document.getElementById('review-modal-title');
    const reviewModalDetails = document.getElementById('review-modal-details');
    const reviewModalFooter = document.getElementById('review-modal-footer');
    const rejectionContainer = document.getElementById('review-modal-rejection-reason-container');
    const rejectionTextarea = document.getElementById('review-modal-rejection-reason');

    document.querySelectorAll('.review-btn').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const row = this.closest('tr');
            const requestType = row.dataset.requestType;
            const requestId = row.dataset.requestId;
            const requestCategory = row.dataset.requestCategory;
            const isProcessed = row.dataset.isProcessed === 'true';

            reviewModalTitle.textContent = `Review: ${requestType}`;
            reviewModalDetails.innerHTML = '<div class="detail-item"><strong>Loading details...</strong></div>';

            // --- Fetch details ---
            let detailsPromise;
            if (requestCategory === 'expense' || requestCategory === 'inventory') {
                // For complex requests, fetch details via AJAX
                detailsPromise = fetch(`ajax_get_request_details.php?id=${requestId}&category=${requestCategory}`)
                    .then(response => response.json())
                    .then(data => {
                        if (!data.success) throw new Error(data.message);
                        return data.details;
                    });
            } else {
                // For simple requests, use the data attribute
                detailsPromise = Promise.resolve(JSON.parse(row.dataset.details));
            }

            detailsPromise.then(details => {
                let detailsHtml = '';
                for (const [key, value] of Object.entries(details)) {
                    let displayValue = value;
                    // Check if the value looks like a JSON string that should be pretty-printed
                    if ((key === 'New Data' || key === 'Proposed Changes') && typeof value === 'string' && (value.startsWith('{') || value.startsWith('['))) {
                        try {
                            // Attempt to parse and re-stringify for pretty printing, then wrap in <pre>
                            displayValue = `<pre>${JSON.stringify(JSON.parse(value), null, 2)}</pre>`;
                        } catch (e) {
                            // If it's not valid JSON, just display it as is, escaped
                            displayValue = htmlspecialchars(value);
                        }
                    } else if (typeof value === 'string' && value.includes('<span class=')) {
                        // If it already contains HTML (like from format_diff), use it directly
                        displayValue = value;
                    } else {
                        // Otherwise, escape it to prevent XSS
                        displayValue = htmlspecialchars(value);
                    }
                    detailsHtml += `<div class="detail-item"><strong>${key}:</strong> <span>${displayValue}</span></div>`;
                }
                reviewModalDetails.innerHTML = `<div class="details-grid">${detailsHtml}</div>`;
            }).catch(error => {
                reviewModalDetails.innerHTML = `<div class="detail-item error-message"><strong>Error:</strong> ${error.message}</div>`;
            });

            // --- Configure Footer and Rejection Field ---
            rejectionContainer.style.display = 'none';
            rejectionTextarea.required = false;
            reviewModalFooter.innerHTML = ''; // Clear footer

            // Create a close button for processed items
            const closeButton = document.createElement('button');
            closeButton.type = 'button';
            closeButton.className = 'btn btn-secondary close-modal-btn';
            closeButton.textContent = 'Close';
            if (isProcessed) {
                reviewModalFooter.appendChild(closeButton);
                reviewModal.classList.add('active');
                return; // Stop here for processed items
            }
            // Create the form for submission
            const form = document.createElement('form');
            form.action = 'requests.php';
            form.method = 'post';
            form.style.display = 'contents'; // To not interfere with footer layout

            // Add hidden input for the request ID
            let idInputName = '';
            if (requestCategory === 'inventory') idInputName = 'change_request_id';
            if (requestCategory === 'cancellation') idInputName = 'sale_id';
            if (requestCategory === 'credit_note') idInputName = 'credit_note_id';
            if (requestCategory === 'expense') idInputName = 'expense_id';
            form.innerHTML = `<input type="hidden" name="${idInputName}" value="${requestId}">`;

            // Create buttons
            const cancelButton = document.createElement('button');
            cancelButton.type = 'button';
            cancelButton.className = 'btn btn-secondary close-modal-btn';
            cancelButton.textContent = 'Cancel';

            const approveButton = document.createElement('button');
            approveButton.type = 'submit';
            approveButton.name = 'action';
            approveButton.value = 'approve';
            approveButton.className = 'btn btn-success';
            approveButton.textContent = 'Approve';

            // Add hidden inputs to the form
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            form.appendChild(actionInput);

            // Append elements to the footer
            reviewModalFooter.appendChild(cancelButton);
            reviewModalFooter.appendChild(approveButton);

            // Create Reject button and add it to the form
            const rejectButton = document.createElement('button');
            rejectButton.type = 'button'; // IMPORTANT: Change type to 'button' to prevent auto-submit
            rejectButton.className = 'btn btn-danger';
            rejectButton.textContent = 'Reject';
            form.appendChild(rejectButton);
            reviewModalFooter.appendChild(form);
            
            
            // Handle form submission logic
            const submitForm = (action) => {
                actionInput.value = action;
                if (action === 'reject' && rejectionTextarea.required) {
                    const hiddenReason = document.createElement('input');
                    hiddenReason.type = 'hidden';
                    hiddenReason.name = 'rejection_reason';
                    hiddenReason.value = rejectionTextarea.value;
                    form.appendChild(hiddenReason);
                }
                form.submit();
            };
            
            approveButton.addEventListener('click', () => submitForm('approve'));

            rejectButton.addEventListener('click', function(e) {
                // For inventory/expense, first show the reason field if it's not visible
                if ((requestCategory === 'inventory' || requestCategory === 'expense') && rejectionContainer.style.display !== 'block') {
                    rejectionTextarea.value = '';
                    rejectionContainer.style.display = 'block';
                    rejectionTextarea.required = true;
                    rejectionTextarea.focus();
                } else {
                    // If the field is already visible, validate and submit
                    if (rejectionTextarea.required && !rejectionTextarea.value.trim()) {
                        showToast('Rejection reason is required.', true);
                        rejectionTextarea.focus();
                        return;
                    }
                    submitForm('reject');
                }
            });

            reviewModal.classList.add('active');
        });
    });

});

// Simple HTML escape function for JS
function htmlspecialchars(str) {
    if (typeof str !== 'string') {
        return str; // Return non-strings as is
    }
    var map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return str.replace(/[&<>"']/g, function(m) { return map[m]; });
}
</script>
