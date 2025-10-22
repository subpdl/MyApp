<?php
include 'includes/header.php';
require_once 'includes/SaleRepository.php';

// --- Pagination and Searching ---
$limit = $APP_SETTINGS['pagination_limit'] ?? 15; // Number of records per page
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;

$filters = [
    'start_date' => $_GET['start_date'] ?? date('Y-m-01'),
    'end_date' => $_GET['end_date'] ?? date('Y-m-t')
];

$saleRepo = new SaleRepository($conn);
$result = $saleRepo->findAllPaginated($filters, $page, $limit);

// Filter sales into 'completed' (active) and 'other' (inactive) lists.
// An invoice is considered 'active' only if its status is 'completed' AND it is not an amended/exchange invoice.
// Amended invoices, even if 'completed', are shown in the inactive list for clarity.
$sales_result = $result['sales'];
$completed_sales = [];
$other_sales = [];

foreach ($sales_result as $sale) {
    // An invoice is active if its status is 'completed' or 'cancellation_pending'.
    if ($sale['status'] === 'completed' || $sale['status'] === 'cancellation_pending') {
        $completed_sales[] = $sale;
    } else {
        $other_sales[] = $sale;
    }
}


$total_pages = $result['total_pages'];

?>

<div class="card">
    <h2>Filter by Date</h2>
    <form action="invoices.php" method="get">
        <div class="form-grid" style="align-items: end; gap: 15px;">
            <div class="form-group">
                <label for="start_date">Start Date</label>
                <input type="hidden" name="start_date" id="start_date_ad" value="<?php echo htmlspecialchars($filters['start_date']); ?>"><input type="text" id="start_date_bs" class="nepali-datepicker-input" data-hidden-input="start_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
            </div>
            <div class="form-group">
                <label for="end_date">End Date</label>
                <input type="hidden" name="end_date" id="end_date_ad" value="<?php echo htmlspecialchars($filters['end_date']); ?>"><input type="text" id="end_date_bs" class="nepali-datepicker-input" data-hidden-input="end_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
            </div>
            <div class="form-actions" style="margin-top: 0;">
                <button type="submit" class="btn">Apply Filters</button>
                <a href="invoices.php" class="btn btn-secondary">Clear</a>
            </div>
        </div>
    </form>
</div>

<div class="card">
    <h2>Active / Completed Invoices</h2>
    <table class="styled-table">
        <thead>
            <tr>
                <th>S.N.</th>
                <th>Invoice #</th>
                <th>Date</th>
                <th>Customer</th>
                <th>Sold By</th>
                <th>Total</th>
                <th>Status</th>
                <th>Payment</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php 
        if (count($completed_sales) > 0):
            $sn = ($page - 1) * $limit + 1;
            $page_total_net_amount = 0;
        ?>
            <?php foreach($completed_sales as $sale): ?>
                <tr> 
                    <?php
                        $page_total_net_amount += $sale['total_amount'];
                    ?> 
                    <td data-label="S.N."><?php echo $sn++; ?>.</td>
                    <td data-label="Invoice #"><?php echo htmlspecialchars($sale['invoice_number'] ?? $sale['id']); ?></td>
                    <td data-label="Date"><?php echo date("Y-m-d H:i", strtotime($sale['sale_date'])); ?></td>
                    <td data-label="Customer"><?php echo htmlspecialchars($sale['customer_name']); ?></td>
                    <td data-label="Sold By"><?php echo htmlspecialchars($sale['user_name']); ?></td>
                    <td data-label="Total">
                        Rs. <?php echo number_format($sale['total_amount'], 2); ?>
                    </td>
                    <td data-label="Status">
                        <span class="status-badge status-<?php echo strtolower($sale['status']); ?>"><?php echo htmlspecialchars(ucfirst($sale['status'])); ?></span>
                    </td>
                    <td data-label="Payment">
                        <?php 
                            $payment_status = $sale['payment_status'] ?? 'unpaid'; // Default to 'unpaid' if not set
                        ?>
                        <span class="status-badge status-payment-<?php echo strtolower($payment_status); ?>"><?php echo htmlspecialchars(strtoupper($payment_status)); ?></span>
                    </td>
                    <td data-label="Actions" class="action-links">
                        <?php if ($sale['status'] === 'completed'): ?>
                            <a href="transaction_details.php?id=<?php echo $sale['id']; ?>" class="btn btn-small">View Transaction</a>
                            <button 
                                class="btn btn-small btn-danger cancel-invoice-btn" 
                                data-id="<?php echo $sale['id']; ?>">
                                Cancel
                            </button>
                        <?php else: ?>
                            <span>-</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="9" style="text-align: center;">No completed sales found matching your criteria.</td>
            </tr>
        <?php endif; ?>
        </tbody>
        <tfoot>
            <?php if (count($completed_sales) > 0): ?>
            <tr style="font-weight: bold; background-color: var(--sidebar-hover-bg);">
                <td colspan="5" style="text-align: right;">Page Total:</td>
                <td>Rs. <?php echo number_format($page_total_net_amount, 2); ?></td>
                <td colspan="3"></td>
            </tr>
            <?php endif; ?>
        </tfoot>
    </table>
</div>

<div class="card">
    <h2>Inactive Invoices</h2>
    <p>These invoices have been exchanged, returned, cancelled, or are pending cancellation.</p>
    <table class="styled-table">
        <thead>
            <tr>
                <th>S.N.</th>
                <th>Original Invoice #</th>
                <th>Date</th>
                <th>Customer</th>
                <th style="text-align: right;">Original Amount</th>
                <th>Remarks</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
        <?php if (count($other_sales) > 0): ?>
            <?php $sn_other = 1; ?>
            <?php foreach($other_sales as $sale): ?>
                <tr> 
                    <td data-label="S.N."><?php echo $sn_other++; ?>.</td>
                    <td data-label="Original Invoice #"><a href="transaction_details.php?id=<?php echo $sale['id']; ?>" title="View Transaction History">#<?php echo htmlspecialchars($sale['invoice_number'] ?? $sale['id']); ?></a></td>
                    <td data-label="Date"><?php echo date("Y-m-d H:i", strtotime($sale['sale_date'])); ?></td>
                    <td data-label="Customer"><?php echo htmlspecialchars($sale['customer_name']); ?></td>
                    <td data-label="Original Amount" style="text-align: right;"><span style="text-decoration: line-through; color: var(--text-secondary);">Rs. <?php echo number_format($sale['total_amount'], 2); ?></span></td>
                    <td data-label="Remarks" title="<?php echo htmlspecialchars($sale['cancellation_remarks'] ?? ''); ?>">
                        <?php echo !empty($sale['cancellation_remarks']) ? substr(htmlspecialchars($sale['cancellation_remarks']), 0, 40) . '...' : '<span style="color: var(--text-secondary);">N/A</span>'; ?>
                    </td>
                    <td data-label="Status"><span class="status-badge status-<?php echo strtolower($sale['status']); ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $sale['status']))); ?></span></td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="7" style="text-align: center;">No inactive invoices found matching your criteria.</td></tr>
        <?php endif; ?>
        </tfoot>
    </table>

    <!-- Pagination Controls -->
    <div style="margin-top: 20px; text-align: center;">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <?php
                // Preserve all filter parameters in pagination links
                $query_params = http_build_query(array_merge($filters, ['page' => $i]));
            ?>
            <a href="?<?php echo $query_params; ?>" style="padding: 5px 10px; margin: 2px; background-color: <?php echo $i == $page ? '#3498db' : '#ddd'; ?>; color: <?php echo $i == $page ? '#fff' : '#333'; ?>; text-decoration: none; border-radius: 3px;">
                <?php echo $i; ?>
            </a>
        <?php endfor; ?>
    </div>
</div>

<!-- Cancellation Modal -->
<div class="modal-overlay" id="cancellation-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="cancellation-modal-title">Request Cancellation</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <form id="cancellation-form">
            <input type="hidden" id="cancellation-sale-id" name="sale_id">
            <div class="modal-body">
                <p id="cancellation-modal-text">Are you sure you want to request cancellation for this invoice? Please provide a reason.</p>
                <div class="form-group">
                    <label for="cancellation_remarks">Reason for Cancellation <span style="color:red;">*</span></label>
                    <textarea id="cancellation_remarks" name="remarks" rows="3" required placeholder="e.g., Customer changed mind, duplicate entry, etc."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary close-modal-btn">Cancel</button>
                <button type="submit" class="btn btn-danger">Confirm Cancellation Request</button>
            </div>
        </form>
    </div>
</div>

<div class="modal-overlay" id="cancellation-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="cancellation-modal-title">Request Cancellation</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <form id="cancellation-form">
            <input type="hidden" id="cancellation-sale-id" name="sale_id">
            <div class="modal-body">
                <p id="cancellation-modal-text">Are you sure you want to request cancellation for this invoice? Please provide a reason.</p>
                <div class="form-group">
                    <label for="cancellation_remarks">Reason for Cancellation <span style="color:red;">*</span></label>
                    <textarea id="cancellation_remarks" name="remarks" rows="3" required placeholder="e.g., Customer changed mind, duplicate entry, etc."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary close-modal-btn">Cancel</button>
                <button type="submit" class="btn btn-danger">Confirm Cancellation Request</button>
            </div>
        </form>
    </div>
</div>

<?php
$conn->close();
include 'includes/footer.php';

if (isset($_SESSION['toast_message'])) {
    $toast_message = $_SESSION['toast_message'];
    unset($_SESSION['toast_message']);
    $is_error = isset($toast_message['error']) && $toast_message['error'];
    echo "<script>showToast('" . addslashes($toast_message['message']) . "', " . ($is_error ? 'true' : 'false') . ");</script>";
}
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.cancel-invoice-btn').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const saleId = this.dataset.id;
            const modal = document.getElementById('cancellation-modal');
            document.getElementById('cancellation-modal-title').textContent = `Request Cancellation for Invoice #${saleId}`;
            document.getElementById('cancellation-sale-id').value = saleId;
            document.getElementById('cancellation_remarks').value = ''; // Clear previous remarks
            modal.classList.add('active');
        });
    });

    // Handle form submission
    document.getElementById('cancellation-form').addEventListener('submit', function(e) {
        e.preventDefault();
        const form = this;
        const submitBtn = form.querySelector('button[type="submit"]');
        const formData = new FormData(form);
        const data = Object.fromEntries(formData.entries());

        submitBtn.disabled = true;
        submitBtn.textContent = 'Processing...';

        fetch('ajax_request_cancellation.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                showToast(result.message);
                document.getElementById('cancellation-modal').classList.remove('active');
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast(result.message, true);
                submitBtn.disabled = false;
                submitBtn.textContent = 'Confirm Cancellation Request';
            }
        }).catch(() => { showToast('An error occurred.', true); submitBtn.disabled = false; submitBtn.textContent = 'Confirm Cancellation Request'; });
    });
});
</script>