<?php
include 'includes/header.php';
require_once 'includes/PaymentRepository.php';

// --- Security Check ---
if (!has_permission('manage_payments')) {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$paymentRepo = new PaymentRepository($conn);

// --- Filtering and Pagination ---
$filters = [
    'search' => $_GET['search'] ?? '',
    'customer_id' => isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : 0
];
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = $APP_SETTINGS['pagination_limit'] ?? 15;

$result = $paymentRepo->findUnpaidInvoices($filters, $page, $limit);
$unpaid_invoices = $result['invoices'];
$total_pages = $result['total_pages'];

// Fetch customers for the filter dropdown
$customers_result = $conn->query("SELECT id, name FROM customers ORDER BY name ASC");

?>

<div class="card">
    <h2><i class="fa-solid fa-hand-holding-dollar"></i> Manage Invoice Payments</h2>
    <p>This section lists all invoices that are either unpaid or partially paid. Use the "Receive Payment" button to record payments against an invoice.</p>

    <form action="payments.php" method="get" class="form-grid" style="grid-template-columns: 1fr 1fr auto; align-items: end; gap: 15px;">
        <div class="form-group">
            <label for="search">Search by Invoice # or Customer Name</label>
            <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>">
        </div>
        <div class="form-group">
            <label for="customer_id">Filter by Customer</label>
            <select id="customer_id" name="customer_id">
                <option value="">All Customers</option>
                <?php while($customer = $customers_result->fetch_assoc()): ?>
                    <option value="<?php echo $customer['id']; ?>" <?php echo ($filters['customer_id'] == $customer['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($customer['name']); ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="form-actions" style="margin-top: 0;">
            <button type="submit" class="btn">Filter</button>
            <a href="payments.php" class="btn btn-secondary">Clear</a>
        </div>
    </form>
</div>

<div class="card">
    <h2>Due Invoices</h2>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Invoice #</th>
                <th>Date</th>
                <th>Customer</th>
                <th style="text-align: right;">Total Amount</th>
                <th style="text-align: right;">Amount Paid</th>
                <th style="text-align: right;">Amount Due</th>
                <th>Payment Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($unpaid_invoices) > 0): ?>
                <?php foreach($unpaid_invoices as $invoice): ?>
                    <tr>
                        <td><a href="invoice.php?id=<?php echo $invoice['id']; ?>" target="_blank">#<?php echo htmlspecialchars($invoice['invoice_number']); ?></a></td>
                        <td><?php echo date("Y-m-d", strtotime($invoice['sale_date'])); ?></td>
                        <td><?php echo htmlspecialchars($invoice['customer_name']); ?></td>
                        <td style="text-align: right;">Rs. <?php echo format_nepali_currency($invoice['total_amount']); ?></td>
                        <td style="text-align: right;">Rs. <?php echo format_nepali_currency($invoice['amount_paid']); ?></td>
                        <td style="text-align: right; font-weight: bold; color: var(--danger-color);">Rs. <?php echo format_nepali_currency($invoice['amount_due']); ?></td>
                        <td><span class="status-badge status-payment-<?php echo strtolower($invoice['payment_status']); ?>"><?php echo htmlspecialchars(ucfirst($invoice['payment_status'])); ?></span></td>
                        <td class="action-links">
                            <button class="btn btn-small btn-success receive-payment-btn" data-sale-id="<?php echo $invoice['id']; ?>" data-amount-due="<?php echo $invoice['amount_due']; ?>" data-customer-name="<?php echo htmlspecialchars($invoice['customer_name']); ?>">Receive Payment</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="8" style="text-align: center;">No due invoices found.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
    <!-- Pagination would go here -->
</div>

<!-- Receive Payment Modal -->
<div class="modal-overlay" id="payment-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="payment-modal-title">Receive Payment</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <form id="payment-form">
            <input type="hidden" id="payment-sale-id" name="sale_id">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="payment_date">Payment Date</label>
                        <input type="date" id="payment_date" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="payment_amount">Amount Received</label>
                        <input type="number" id="payment_amount" name="amount" step="0.01" min="0.01" required>
                    </div>
                    <div class="form-group">
                        <label for="payment_method">Payment Method</label>
                        <select id="payment_method" name="payment_method" required>
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="cheque">Cheque</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="payment_notes">Notes (Optional)</label>
                        <input type="text" id="payment_notes" name="notes" placeholder="e.g., Cheque no. 12345">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary close-modal-btn">Cancel</button>
                <button type="submit" class="btn">Record Payment</button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const paymentModal = document.getElementById('payment-modal');
    const paymentForm = document.getElementById('payment-form');
    const paymentModalTitle = document.getElementById('payment-modal-title');
    const saleIdInput = document.getElementById('payment-sale-id');
    const amountInput = document.getElementById('payment_amount');

    function closePaymentModal() {
        paymentModal.classList.remove('active');
    }

    document.querySelectorAll('.receive-payment-btn').forEach(button => {
        button.addEventListener('click', function() {
            const saleId = this.dataset.saleId;
            const amountDue = this.dataset.amountDue;
            const customerName = this.dataset.customerName;

            paymentModalTitle.textContent = `Payment for Invoice #${saleId} (${customerName})`;
            saleIdInput.value = saleId;
            amountInput.value = parseFloat(amountDue).toFixed(2);
            amountInput.max = parseFloat(amountDue).toFixed(2);
            
            paymentModal.classList.add('active');
        });
    });

    paymentForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(paymentForm);
        const data = Object.fromEntries(formData.entries());

        fetch('ajax_receive_payment.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                showToast(result.message);
                closePaymentModal();
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast(result.message, true);
            }
        })
        .catch(() => showToast('An error occurred.', true));
    });

    paymentModal.querySelectorAll('.close-modal-btn').forEach(btn => {
        btn.addEventListener('click', closePaymentModal);
    });
});
</script>