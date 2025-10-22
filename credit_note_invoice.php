<?php
// This file needs to handle POST logic before any HTML is sent.
// So we include the necessary files manually first.
require_once 'includes/db.php';
require_once 'includes/logger.php';
require_once 'includes/permissions.php';
require_once 'includes/CreditNoteRepository.php';

// Check if the user is logged in, otherwise redirect to login page
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$credit_note_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// --- Handle Status Change ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_status']) && has_permission('manage_returns')) {
    $new_status = $_POST['new_status'];
    if (in_array($new_status, ['approved', 'rejected'])) {
        $conn->begin_transaction();
        try {
            if ($new_status === 'rejected') {
                $items_to_reverse_stmt = $conn->prepare("SELECT product_id, quantity, return_type, reason, exchange_product_id FROM credit_note_items WHERE credit_note_id = ?");
                $items_to_reverse_stmt->bind_param("i", $credit_note_id);
                $items_to_reverse_stmt->execute();
                $items_to_reverse = $items_to_reverse_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stock_restock_stmt = $conn->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
                $stock_exchange_out_stmt = $conn->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                $stock_faulty_in_stmt = $conn->prepare("UPDATE products SET faulty_quantity = faulty_quantity - ? WHERE id = ?");
                foreach ($items_to_reverse as $item) {
                    if ($item['reason'] === 'Personal Reason') {
                        $stock_restock_stmt->bind_param("ii", $item['quantity'], $item['product_id']);
                        $stock_restock_stmt->execute();
                    } else {
                        $stock_faulty_in_stmt->bind_param("ii", $item['quantity'], $item['product_id']);
                        $stock_faulty_in_stmt->execute();
                    }
                    if ($item['return_type'] === 'exchange' && $item['exchange_product_id']) {
                        $stock_exchange_out_stmt->bind_param("ii", $item['quantity'], $item['exchange_product_id']);
                        $stock_exchange_out_stmt->execute();
                    }
                }
            } elseif ($new_status === 'approved') {
                // When approving, mark the original sale as 'returned' or 'exchanged'
                $cn_details_stmt = $conn->prepare("SELECT original_sale_id FROM credit_notes WHERE id = ?");
                $cn_details_stmt->bind_param("i", $credit_note_id);
                $cn_details_stmt->execute();
                $original_sale_id = $cn_details_stmt->get_result()->fetch_assoc()['original_sale_id'];
                $update_original_sale_stmt = $conn->prepare("UPDATE sales SET status = 'returned' WHERE id = ?");
                $update_original_sale_stmt->bind_param("i", $original_sale_id);
                $update_original_sale_stmt->execute();
            }
            $update_stmt = $conn->prepare("UPDATE credit_notes SET status = ? WHERE id = ?");
            $update_stmt->bind_param("si", $new_status, $credit_note_id);
            $update_stmt->execute();
            $conn->commit();
            $log_message = ($new_status === 'rejected') ? "and stock reversed" : "";
            log_action('Credit Note Status Changed', "Credit Note #{$credit_note_id} status changed to {$new_status} {$log_message}");
            $_SESSION['toast_message'] = ['message' => "Credit Note status updated to {$new_status}."];
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['toast_message'] = ['message' => "An error occurred: " . $e->getMessage(), 'error' => true];
        }
        header("Location: credit_note_invoice.php?id=" . $credit_note_id);
        exit();
    }
}

// Now that all PHP logic is done, we can include the header which outputs HTML.
include 'includes/header.php';

if ($credit_note_id <= 0) {
    echo "<h1>Invalid Credit Note ID</h1>";
    include 'includes/footer.php';
    exit();
}

$creditNoteRepo = new CreditNoteRepository($conn);

if (isset($_SESSION['toast_message'])) {
    $toast_message = $_SESSION['toast_message'];
    unset($_SESSION['toast_message']);
}

// Fetch credit note details
$cn = $creditNoteRepo->find($credit_note_id);

if (!$cn) {
    echo "<h1>Credit Note Not Found</h1>";
    include 'includes/footer.php';
    exit();
}

// Fetch credit note items
$items_stmt = $conn->prepare("
    SELECT
        cni.quantity,
        cni.price_per_unit,
        cni.return_type,
        cni.reason,
        p_returned.name,
        p_exchange.name as exchange_product_name
    FROM credit_note_items cni
    JOIN products p_returned ON cni.product_id = p_returned.id
    LEFT JOIN products p_exchange ON cni.exchange_product_id = p_exchange.id
    WHERE cni.credit_note_id = ?
");
$items_stmt->bind_param("i", $credit_note_id);
$items_stmt->execute();
$items_result = $items_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

?>

<?php
// Display toast message if it exists
if (isset($toast_message)) {
    $is_error = isset($toast_message['error']) && $toast_message['error'];
    echo "<script>
        document.addEventListener('DOMContentLoaded', function() {
            showToast('" . addslashes($toast_message['message']) . "', " . ($is_error ? 'true' : 'false') . ");
        });
    </script>";
}
?>

<div class="card">
    <div style="display: flex; justify-content: space-between; align-items: flex-start;">
        <h2>Credit Note #<?php echo $cn['id']; ?></h2>
        <span class="status-badge status-<?php echo strtolower($cn['status']); ?>" style="margin-top: 5px;"><?php echo htmlspecialchars(ucfirst($cn['status'])); ?></span>
    </div>
    <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 20px;">
        <div>
            <h3 style="margin-top: 0;">Customer Details</h3>
            <p>
                <strong>Name:</strong> <?php echo htmlspecialchars($cn['customer_name']); ?><br>
                <?php if(!empty($cn['phone'])): ?><strong>Phone:</strong> <?php echo htmlspecialchars($cn['phone']); ?><br><?php endif; ?>
                <?php if(!empty($cn['email'])): ?><strong>Email:</strong> <?php echo htmlspecialchars($cn['email']); ?><?php endif; ?>
            </p>
        </div>
        <div>
            <h3 style="margin-top: 0;">Note Details</h3>
            <p>
                <strong>Date:</strong> <?php echo date("M j, Y, g:i A", strtotime($cn['created_at'])); ?><br>
                <strong>Original Invoice:</strong> <a href="invoice.php?id=<?php echo $cn['original_sale_id']; ?>" target="_blank">#<?php echo $cn['original_sale_id']; ?></a><br>
                <strong>Processed by:</strong> <?php echo htmlspecialchars($cn['user_name']); ?>
            </p>
        </div>
    </div>
</div>

<div class="card">
    <h2>Returned Items</h2>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Item Description</th>
                <th style="text-align: center;">Type</th>
                <th style="text-align: center;">Quantity</th>
                <th style="text-align: right;">Credited Price (Unit)</th>
                <th style="text-align: right;">Credited Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items_result as $item): ?>
                <tr>
                    <td>
                        <?php echo htmlspecialchars($item['name']); ?>
                        <?php if ($item['return_type'] === 'exchange' && !empty($item['exchange_product_name'])): ?>
                            <br>
                            <small style="color: #555;">&hookrightarrow; Exchanged for: <strong><?php echo htmlspecialchars($item['exchange_product_name']); ?></strong></small>
                        <?php endif; ?>
                    </td>
                    <td style="text-align: center;"><?php echo ucfirst($item['return_type']); ?></td>
                    <td style="text-align: center;"><?php echo $item['quantity']; ?></td>
                    <td style="text-align: right;">Rs. <?php echo number_format($item['price_per_unit'], 2); ?></td>
                    <td style="text-align: right; font-weight: bold;">Rs. <?php echo number_format($item['price_per_unit'] * $item['quantity'], 2); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if (!empty($cn['remarks'])): ?>
<div class="card">
    <h3>Remarks</h3>
    <p style="white-space: pre-wrap;"><?php echo htmlspecialchars($cn['remarks']); ?></p>
</div>
<?php endif; ?>

<div class="card">
    <div class="return-summary-container" style="max-width: 400px; margin-left: auto;">
        <h3 style="margin-top: 0;">Summary</h3>
        <div class="summary-total">
            <span>Net Refund Amount:</span>
            <span>Rs. <?php echo number_format($cn['total_refund_amount'], 2); ?></span>
        </div>
    </div>

    <?php if ($cn['status'] === 'pending' && has_permission('manage_returns')): ?>
    <div class="form-section" style="border-top: 1px solid var(--border-color); margin-top: 20px; padding-top: 20px;">
        <h3 style="text-align: center;">Admin Action Required</h3>
        <div class="form-actions" style="justify-content: center;">
            <form action="credit_note_invoice.php?id=<?php echo $credit_note_id; ?>" method="post" style="display: inline-block;">
                <input type="hidden" name="change_status" value="1">
                <input type="hidden" name="new_status" value="approved">
                <button type="submit" class="btn btn-success"><i class="fa-solid fa-check"></i> Approve</button>
            </form>
            <form action="credit_note_invoice.php?id=<?php echo $credit_note_id; ?>" method="post" style="display: inline-block;">
                <input type="hidden" name="change_status" value="1">
                <input type="hidden" name="new_status" value="rejected">
                <button type="submit" class="btn btn-danger"><i class="fa-solid fa-times"></i> Reject</button>
            </form>
        </div>
        <p style="text-align: center; font-size: 0.9em; color: #777; margin-top: 15px;">Note: Rejecting a credit note will automatically reverse all associated stock changes.</p>
    </div>
    <?php endif; ?>

    <div class="form-actions" style="justify-content: center; margin-top: 20px;" id="print-button-container">
        <div class="print-button-container">
            <button onclick="window.print()" class="btn">
                <i class="fa-solid fa-print"></i> Print Credit Note
            </button>
        </div>
    </div>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>