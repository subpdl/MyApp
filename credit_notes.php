<?php
include 'includes/header.php';
require_once 'includes/CreditNoteRepository.php';

// --- Security Check ---
if (!has_permission('view_financial_reports')) {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$creditNoteRepo = new CreditNoteRepository($conn);

// --- Pagination and Filtering ---
$limit = $APP_SETTINGS['pagination_limit'] ?? 15; // Number of records per page
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;

$filters = [
    'start_date' => $_GET['start_date'] ?? '',
    'end_date' => $_GET['end_date'] ?? '',
    'status' => $_GET['status'] ?? ''
];


// --- Fetch credit notes data for the current page ---
$result = $creditNoteRepo->findAllPaginated($filters, $page, $limit);
$credit_notes_result = $result['credit_notes'];
$total_pages = $result['total_pages'];
?>

<div class="card">
    <h2>Filter by Date</h2>
    <form action="credit_notes.php" method="get" class="form-grid" style="align-items: end; gap: 15px;">
        <div class="form-group">
            <label for="start_date">Start Date</label>
            <input type="hidden" name="start_date" id="start_date_ad" value="<?php echo htmlspecialchars($filters['start_date']); ?>"><input type="text" id="start_date_bs" class="nepali-datepicker-input" data-hidden-input="start_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
        </div>
        <div class="form-group">
            <label for="end_date">End Date</label>
            <input type="hidden" name="end_date" id="end_date_ad" value="<?php echo htmlspecialchars($filters['end_date']); ?>"><input type="text" id="end_date_bs" class="nepali-datepicker-input" data-hidden-input="end_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
        </div>
        <div class="form-group">
            <label for="status">Status</label>
            <select name="status" id="status">
                <option value="">All Statuses</option>
                <option value="pending" <?php echo ($filters['status'] == 'pending') ? 'selected' : ''; ?>>Pending</option>
                <option value="approved" <?php echo ($filters['status'] == 'approved') ? 'selected' : ''; ?>>Approved</option>
                <option value="rejected" <?php echo ($filters['status'] == 'rejected') ? 'selected' : ''; ?>>Rejected</option>
            </select>
        </div>
        <div class="form-actions" style="margin-top: 0;">
            <button type="submit" class="btn">Apply Filters</button>
            <a href="credit_notes.php" class="btn btn-secondary">Clear</a>
        </div>
    </form>
</div>

<div class="card">
    <h2>All Credit Notes</h2>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Credit Note #</th>
                <th>Date</th>
                <th>Status</th>
                <th>Customer</th>
                <th>Original Invoice #</th>
                <th>Reason</th>
                <th>Remarks</th>
                <th>Processed By</th>
                <th>Refund Amount</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php if (count($credit_notes_result) > 0): ?>
            <?php foreach($credit_notes_result as $cn): ?>
                <tr>
                    <td data-label="Credit Note #"><?php echo $cn['id']; ?></td>
                    <td data-label="Date"><?php echo date("Y-m-d H:i", strtotime($cn['created_at'])); ?></td>
                    <td data-label="Status"><span class="status-badge status-<?php echo strtolower($cn['status']); ?>"><?php echo htmlspecialchars(ucfirst($cn['status'])); ?></span></td>
                    <td data-label="Customer"><?php echo htmlspecialchars($cn['customer_name']); ?></td>
                    <td data-label="Original Invoice #"><a href="transaction_details.php?id=<?php echo $cn['original_sale_id']; ?>" target="_blank" title="View Full Transaction History"><?php echo $cn['original_sale_id']; ?></a></td>
                    <td data-label="Reason"><?php echo htmlspecialchars($cn['reason']); ?></td>
                    <td data-label="Remarks" title="<?php echo htmlspecialchars($cn['remarks'] ?? ''); ?>"><?php echo !empty($cn['remarks']) ? substr(htmlspecialchars($cn['remarks']), 0, 40) . '...' : 'N/A'; ?></td>
                    <td data-label="Processed By"><?php echo htmlspecialchars($cn['user_name']); ?></td>
                    <td data-label="Refund Amount">Rs. <?php echo number_format($cn['total_refund_amount'], 2); ?></td>
                    <td data-label="Actions" class="action-links">
                        <a href="credit_note_invoice.php?id=<?php echo $cn['id']; ?>" class="btn btn-small" target="_blank">View Details</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="10" style="text-align: center;">No credit notes found.</td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>

    <!-- Pagination Controls -->
    <div style="margin-top: 20px; text-align: center;">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <?php
                $query_params = http_build_query(array_merge($filters, ['page' => $i]));
            ?>
            <a href="?<?php echo $query_params; ?>" style="padding: 5px 10px; margin: 2px; background-color: <?php echo $i == $page ? '#3498db' : '#ddd'; ?>; color: <?php echo $i == $page ? '#fff' : '#333'; ?>; text-decoration: none; border-radius: 3px;">
                <?php echo $i; ?>
            </a>
        <?php endfor; ?>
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