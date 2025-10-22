<?php
require_once 'includes/db.php';
require_once 'includes/permissions.php';

// --- Security Check ---
if (!has_permission('process_returns')) { // Using this permission for now
    // We can't show a pretty error message because the header isn't included yet.
    die('You do not have permission to access this page.');
}

include 'includes/header.php';

$sale_id = isset($_GET['sale_id']) ? (int)$_GET['sale_id'] : 0;
$sale_details = null;
$sale_items = [];

if ($sale_id > 0) {
    // Fetch sale details
    $stmt = $conn->prepare("
        SELECT s.id, s.sale_date, s.total_amount, COALESCE(c.name, s.walkin_customer_name, 'Walk-in') as customer_name
        FROM sales s
        LEFT JOIN customers c ON s.customer_id = c.id
        WHERE s.id = ? AND s.status = 'completed'
    ");
    $stmt->bind_param("i", $sale_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $sale_details = $result->fetch_assoc();

        // Fetch sale items
        $items_stmt = $conn->prepare("
            SELECT si.product_id, p.name, si.quantity, si.price_per_unit
            FROM sale_items si
            JOIN products p ON si.product_id = p.id
            WHERE si.sale_id = ?
        ");
        $items_stmt->bind_param("i", $sale_id);
        $items_stmt->execute();
        $sale_items = $items_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        echo "<div class='card error-message'>Invoice #{$sale_id} not found or is not a completed sale.</div>";
    }
}
?>

<div class="card">
    <h2><i class="fa-solid fa-undo"></i> Process Return / Adjustment</h2>
    <p>Use this tool to issue a credit for a returned item or a partial refund (goodwill credit) on a completed invoice. This does **not** automatically restock the item.</p>
    <form action="adjust_invoice.php" method="get" class="form-grid" style="grid-template-columns: 1fr auto; align-items: end; max-width: 500px;">
        <div class="form-group">
            <label for="sale_id">Enter Invoice Number</label>
            <input type="number" name="sale_id" id="sale_id" value="<?php echo $sale_id > 0 ? $sale_id : ''; ?>" required>
        </div>
        <div class="form-actions" style="margin-top: 0;">
            <button type="submit" class="btn">Find Invoice</button>
        </div>
    </form>
</div>

<?php if ($sale_details): ?>
<div class="card">
    <h2>Items from Invoice #<?php echo $sale_details['id']; ?></h2>
    <p><strong>Customer:</strong> <?php echo htmlspecialchars($sale_details['customer_name']); ?> | <strong>Sale Date:</strong> <?php echo date("Y-m-d", strtotime($sale_details['sale_date'])); ?></p>

    <table class="styled-table">
        <thead>
            <tr>
                <th>Product</th>
                <th style="text-align: center;">Qty</th>
                <th style="text-align: right;">Original Price (Unit)</th>
                <th style="text-align: center;">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($sale_items as $item): ?>
            <tr>
                <td><?php echo htmlspecialchars($item['name']); ?></td>
                <td style="text-align: center;"><?php echo $item['quantity']; ?></td>
                <td style="text-align: right;">Rs. <?php echo format_nepali_currency($item['price_per_unit']); ?></td>
                <td class="action-links" style="justify-content: center;">
                    <button class="btn btn-small btn-warning adjustment-btn" 
                            data-sale-id="<?php echo $sale_details['id']; ?>" 
                            data-product-id="<?php echo $item['product_id']; ?>"
                            data-product-name="<?php echo htmlspecialchars($item['name']); ?>"
                            data-max-refund="<?php echo $item['price_per_unit'] * $item['quantity']; ?>">
                        Process Credit/Return
                    </button>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<!-- Adjustment Modal -->
<div class="modal-overlay" id="adjustment-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="adjustment-modal-title">Process Credit/Return</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <form id="adjustment-form">
            <input type="hidden" name="sale_id" id="adjustment-sale-id">
            <input type="hidden" name="product_id" id="adjustment-product-id">
            <div class="modal-body">
                <div class="form-grid" style="grid-template-columns: 1fr;">
                    <div class="form-group">
                        <label for="adjustment_amount">Credit/Refund Amount (Rs.)</label>
                        <input type="number" id="adjustment_amount" name="adjustment_amount" step="0.01" min="0.01" required>
                        <small id="max-refund-note" style="color: var(--text-secondary); margin-top: 5px;">The maximum credit for this item is the original price paid.</small>
                    </div>
                    <div class="form-group">
                        <label for="adjustment_reason">Reason for Credit/Return</label>
                        <textarea id="adjustment_reason" name="reason" rows="3" required placeholder="e.g., Customer returned item, goodwill credit for scratch, etc."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary close-modal-btn">Cancel</button>
                <button type="submit" class="btn btn-danger">Confirm Credit</button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const adjustmentModal = document.getElementById('adjustment-modal');
    const adjustmentForm = document.getElementById('adjustment-form');

    document.querySelectorAll('.adjustment-btn').forEach(button => {
        button.addEventListener('click', function() {
            const saleId = this.dataset.saleId;
            const productId = this.dataset.productId;
            const productName = this.dataset.productName;
            const maxRefund = parseFloat(this.dataset.maxRefund);

            document.getElementById('adjustment-modal-title').textContent = `Credit for: ${productName}`;
            document.getElementById('adjustment-sale-id').value = saleId;
            document.getElementById('adjustment-product-id').value = productId;
            
            const amountInput = document.getElementById('adjustment_amount');
            amountInput.max = maxRefund.toFixed(2);
            document.getElementById('max-refund-note').textContent = `Max refund for this item is Rs. ${maxRefund.toFixed(2)}.`;
            
            adjustmentModal.classList.add('active');
        });
    });

    adjustmentForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(adjustmentForm);
        const data = Object.fromEntries(formData.entries());

        // Client-side validation
        const amount = parseFloat(data.adjustment_amount);
        const max = parseFloat(document.getElementById('adjustment_amount').max);
        if (amount > max) { // This validation is still useful
            showToast('Refund amount cannot exceed the maximum allowed.', true);
            return;
        }

        fetch('ajax_process_adjustment.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                showToast(result.message);
                adjustmentModal.classList.remove('active');
            } else {
                showToast(result.message, true);
            }
        })
        .catch(() => showToast('An error occurred.', true));
    });
});
</script>
