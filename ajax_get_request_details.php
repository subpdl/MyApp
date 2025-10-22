<?php
ob_start(); // Start output buffering
require_once 'includes/db.php';
require_once 'includes/permissions.php';
require_once 'includes/ExpenseRepository.php';
require_once 'includes/ProductRepository.php';
require_once 'includes/CategoryRepository.php';
require_once 'includes/BrandRepository.php';

header('Content-Type: application/json');

if (!has_permission('manage_returns')) { // Use the same permission as requests.php
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Permission denied.']);
    exit();
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$category = $_GET['category'] ?? '';

if ($id <= 0 || empty($category)) {
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid request parameters.']);
    exit();
}

function format_diff($old, $new) {
    if ($old == $new) {
        return htmlspecialchars($new);
    }
    return "<span class='diff-old'>" . htmlspecialchars($old) . "</span> → <span class='diff-new'>" . htmlspecialchars($new) . "</span>";
}

$response = [];
try {
    $details = []; // Initialize details array
    switch ($category) {
        case 'expense':
            $expenseRepo = new ExpenseRepository($conn);
            $expense = $expenseRepo->find($id);
            if (!$expense) throw new Exception("Expense #{$id} not found.");

            $details['Request Type'] = $expense['status'] === 'edit_pending' ? 'Expense Edit' : 'Expense Deletion';
            $details['Expense ID'] = '#' . $expense['id'];
            $details['Reason'] = htmlspecialchars($expense['request_remarks']);
            $details['Current Amount'] = 'Rs. ' . number_format($expense['amount'], 2);
            $details['Current Category'] = htmlspecialchars($expense['category']);

            if ($expense['status'] === 'deleted' || $expense['status'] === 'rejected') {
                $details['---'] = '---'; // Separator
                $details['Final Status'] = '<span class="status-badge status-'.strtolower($expense['status']).'">' . ucfirst($expense['status']) . '</span>';
                $details['Reason'] = htmlspecialchars($expense['request_remarks']);
            }

            if ($expense['status'] === 'edit_pending' && !empty($expense['edit_data'])) {
                $new_data = json_decode($expense['edit_data'], true);
                $details['---'] = '---'; // Separator
                $details['Proposed Date'] = format_diff($expense['expense_date'], $new_data['expense_date']);
                $details['Proposed Category'] = format_diff($expense['category'], $new_data['category']);
                $details['Proposed Amount'] = format_diff('Rs. ' . number_format($expense['amount'], 2), 'Rs. ' . number_format($new_data['amount'], 2));
                $details['Proposed Description'] = format_diff($expense['description'] ?? '', $new_data['description'] ?? '');
            }
            break;

        case 'inventory':
            $req_stmt = $conn->prepare("SELECT cr.*, u_req.full_name as requester_name, u_app.full_name as approver_name FROM change_requests cr JOIN users u_req ON cr.requested_by_id = u_req.id LEFT JOIN users u_app ON cr.approved_by_id = u_app.id WHERE cr.id = ?");
            $req_stmt->bind_param("i", $id);
            $req_stmt->execute();
            $request = $req_stmt->get_result()->fetch_assoc();
            if (!$request) throw new Exception("Inventory request #{$id} not found.");

            $type = ucwords(str_replace('_', ' ', $request['request_type']));
            $data = json_decode($request['request_data'], true);

            $details['Request Type'] = 'Inventory: ' . $type;
            $details['Requested By'] = htmlspecialchars($request['requester_name']);
            $details['Reason'] = htmlspecialchars($request['remarks']);
            $details['---'] = '---'; // Separator

            if ($request['status'] !== 'pending') {
                $details['Final Status'] = '<span class="status-badge status-'.strtolower($request['status']).'">' . ucfirst($request['status']) . '</span>';
                $details['Processed By'] = htmlspecialchars($request['approver_name']);
                $details['Processed At'] = date("Y-m-d H:i", strtotime($request['approved_at']));
                if ($request['status'] === 'rejected') $details['Rejection Reason'] = htmlspecialchars($request['rejection_reason']);
            }

            switch ($request['request_type']) {
                case 'add_product':
                case 'add_category':
                case 'add_brand':
                    // Instead of sending raw JSON, iterate through the data to make it readable.
                    foreach ($data as $key => $value) {
                        $field_name = 'New ' . ucwords(str_replace('_', ' ', $key));
                        // If the value is JSON (like specifications), pretty-print it. Otherwise, just display it.
                        $details[$field_name] = (is_string($value) && (str_starts_with($value, '{') || str_starts_with($value, '['))) ? "<pre>" . htmlspecialchars(json_encode(json_decode($value), JSON_PRETTY_PRINT)) . "</pre>" : htmlspecialchars($value);
                    }
                    break;

                case 'edit_product':
                case 'edit_category':
                case 'edit_brand': {
                    // The 'original' data is now stored inside the request itself.
                    $original_data = $data['original'] ?? [];
                    $new_data = $data['new'] ?? $data; // Fallback for older requests

                    $details['Target ID'] = '#' . $request['target_id'];

                    if (empty($original_data)) {
                        $details['Note'] = 'Could not retrieve original data for comparison.';
                        $details['Proposed Changes'] = json_encode($new_data, JSON_PRETTY_PRINT); // Send raw JSON string
                        break;
                    }

                    // Generate a diff
                    foreach ($new_data as $key => $new_value) {
                        $old_value = $original_data[$key] ?? 'N/A';
                        if ($old_value != $new_value) { // Use non-strict comparison as types might differ (e.g., "1" vs 1)
                            $field_name = 'Proposed ' . ucwords(str_replace('_', ' ', $key));
                            $details[$field_name] = format_diff((string)$old_value, (string)$new_value);
                        }
                    }
                    break;
                }

                case 'delete_product':
                case 'delete_category':
                case 'delete_brand':
                    $details['Target ID'] = '#' . $request['target_id'];
                    $details['Action'] = 'Deletion';
                    break;
            }
            break;
        
        case 'cancellation':
            $sale_stmt = $conn->prepare("SELECT s.*, u.full_name as requester_name FROM sales s JOIN users u ON s.user_id = u.id WHERE s.id = ?");
            $sale_stmt->bind_param("i", $id);
            $sale_stmt->execute();
            $sale = $sale_stmt->get_result()->fetch_assoc();
            if (!$sale) throw new Exception("Sale #{$id} not found.");

            $details['Request Type'] = 'Invoice Cancellation';
            $details['Invoice ID'] = '#' . $sale['id'];
            $details['Requested By'] = htmlspecialchars($sale['requester_name']);
            $details['Reason'] = htmlspecialchars($sale['cancellation_remarks']);
            break;

        case 'credit_note':
            $cn_stmt = $conn->prepare("SELECT cn.*, u.full_name as requester_name FROM credit_notes cn JOIN users u ON cn.user_id = u.id WHERE cn.id = ?");
            $cn_stmt->bind_param("i", $id);
            $cn_stmt->execute();
            $cn = $cn_stmt->get_result()->fetch_assoc();
            if (!$cn) throw new Exception("Credit Note #{$id} not found.");

            $details['Request Type'] = 'Credit Note';
            $details['Credit Note ID'] = '#' . $cn['id'];
            $details['Original Invoice ID'] = '#' . $cn['original_sale_id'];
            $details['Refund Amount'] = 'Rs. ' . number_format($cn['total_refund_amount'], 2);
            $details['Reason'] = htmlspecialchars($cn['reason']);
            $details['Remarks'] = htmlspecialchars($cn['remarks']);
            break;

        default:
            throw new Exception("Unknown request category: {$category}");
    }

    $response = ['success' => true, 'details' => $details];

} catch (Exception $e) {
    // Log the error for debugging if you have a logger
    // error_log($e->getMessage());
    $response = ['success' => false, 'message' => $e->getMessage()];
} finally {
    $conn->close();
}

// Clean any output that might have been buffered (e.g., warnings, notices)
ob_end_clean();
echo json_encode($response);
exit(); // Ensure nothing else is outputted