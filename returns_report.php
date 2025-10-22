<?php
include 'includes/header.php';

// --- Security Check ---
if (!has_permission('view_financial_reports')) { // Or a new permission like 'view_returns_report'
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

// --- Filtering ---
$filters = [
    'start_date' => $_GET['start_date'] ?? date('Y-m-01'),
    'end_date' => $_GET['end_date'] ?? date('Y-m-t')
];

$where_clauses = ["r.return_date BETWEEN ? AND ?"];
$params = ["{$filters['start_date']} 00:00:00", "{$filters['end_date']} 23:59:59"];

$stmt = $conn->prepare("
    SELECT
        r.id,
        r.return_date,
        r.status,
        r.original_sale_id,
        r.amended_sale_id,
        orig_s.invoice_number as original_invoice_number,
        amend_s.invoice_number as amended_invoice_number,
        COALESCE(u.full_name, 'Unknown User') as user_name,
        COALESCE(c.name, orig_s.walkin_customer_name, 'Walk-in') as customer_name
    FROM returns r
    LEFT JOIN users u ON r.user_id = u.id
    LEFT JOIN sales orig_s ON r.original_sale_id = orig_s.id
    LEFT JOIN sales amend_s ON r.amended_sale_id = amend_s.id
    LEFT JOIN customers c ON orig_s.customer_id = c.id
    WHERE " . implode(' AND ', $where_clauses) . "
    ORDER BY r.return_date DESC;
");
$stmt->bind_param("ss", ...$params);
$stmt->execute();
$returns_result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

?>

<div class="card">
    <h2>Report & Analytics</h2>
    <?php include 'includes/analytics_nav.php'; ?>
</div>

<div class="card">
    <h2>Filter Returns by Date</h2>
    <form action="returns_report.php" method="get">
        <div class="form-grid" style="grid-template-columns: 1fr 1fr auto; align-items: end; gap: 15px;">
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
                <a href="returns_report.php" class="btn btn-secondary">Clear</a>
            </div>
        </div>
    </form>
</div>

<div class="card">
    <h2><i class="fa-solid fa-history"></i> All Return & Exchange Transactions</h2>
    <p>This report shows a complete history of all return and exchange transactions processed in the system.</p>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Return ID</th>
                <th>Date</th>
                <th>Status</th>
                <th>Customer</th>
                <th>Original Invoice</th>
                <th>New/Amended Invoice</th>
                <th>Processed By</th>
            </tr>
        </thead>
        <tbody>
        <?php if (count($returns_result) > 0): ?>
            <?php foreach($returns_result as $return): ?>
                <tr>
                    <td>#<?php echo $return['id']; ?></td>
                    <td><?php echo date("Y-m-d H:i", strtotime($return['return_date'])); ?></td>
                    <td><span class="status-badge status-<?php echo strtolower($return['status']); ?>"><?php echo htmlspecialchars(ucfirst($return['status'])); ?></span></td>
                    <td><?php echo htmlspecialchars($return['customer_name'] ?? 'Walk-in'); ?></td>
                    <td><a href="invoice.php?id=<?php echo $return['original_sale_id']; ?>" target="_blank"><?php echo htmlspecialchars($return['original_invoice_number'] ?? '#'.$return['original_sale_id']); ?></a></td>
                    <td>
                        <?php if ($return['amended_sale_id']): ?>
                            <a href="invoice.php?id=<?php echo $return['amended_sale_id']; ?>" target="_blank"><?php echo htmlspecialchars($return['amended_invoice_number'] ?? '#'.$return['amended_sale_id']); ?></a>
                        <?php else: ?>
                            <span style="color: var(--text-secondary);">N/A (Rejected/Pending)</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars($return['user_name']); ?></td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="7" style="text-align: center;">No return transactions found for the selected date range.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>