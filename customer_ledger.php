<?php
include 'includes/header.php';
require_once 'includes/LedgerRepository.php';
require_once 'includes/CustomerRepository.php';

// --- Security Check ---
if ($_SESSION['role'] !== 'admin') {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$ledgerRepo = new LedgerRepository($conn);
$customerRepo = new CustomerRepository($conn);

// --- Get Customer ---
$customer_id = isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : 0;

if ($customer_id <= 0) {
    echo "<div class='card error-message'>No customer selected. <a href='customers.php'>Go back to customer list</a>.</div>";
    include 'includes/footer.php';
    exit();
}

$customer = $customerRepo->find($customer_id);
if (!$customer) {
    echo "<div class='card error-message'>Customer not found.</div>";
    include 'includes/footer.php';
    exit();
}

// --- Date Filtering ---
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');

// --- Pagination ---
$limit = $APP_SETTINGS['pagination_limit'] ?? 25;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;

$filters = [
    'start_date' => $start_date,
    'end_date' => $end_date,
    'customer_id' => $customer_id // Add customer_id to filters
];

// --- 1. Fetch Summary Stats for this customer ---
$summary_result = $ledgerRepo->getSummary($start_date, $end_date, $customer_id);
$total_credits = $summary_result['total_credits'];
$total_debits = $summary_result['total_debits'];
$net_revenue = $summary_result['net_revenue'];

// --- 2. Fetch Detailed Ledger Items for this customer ---
$ledger_data = $ledgerRepo->findAllTransactionsAndExpensesPaginated($filters, $page, $limit);
$ledger_items = $ledger_data['items'];
$total_pages = $ledger_data['total_pages'];

?>

<div class="card">
    <h2>Ledger for: <?php echo htmlspecialchars($customer->name); ?></h2>
    <form action="customer_ledger.php" method="get" class="form-grid" style="grid-template-columns: 1fr 1fr auto; align-items: end; gap: 15px;">
            <input type="hidden" name="customer_id" value="<?php echo $customer_id; ?>">
            <div class="form-group">
                <label for="start_date">Start Date</label>
                <input type="hidden" name="start_date" id="start_date_ad" value="<?php echo htmlspecialchars($start_date); ?>"><input type="text" id="start_date_bs" class="nepali-datepicker-input" data-hidden-input="start_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
            </div>
            <div class="form-group">
                <label for="end_date">End Date</label>
                <input type="hidden" name="end_date" id="end_date_ad" value="<?php echo htmlspecialchars($end_date); ?>"><input type="text" id="end_date_bs" class="nepali-datepicker-input" data-hidden-input="end_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
            </div>
            <div class="form-actions" style="margin-top: 0;">
                <button type="submit" class="btn">Apply Filter</button>
                <a href="customer_ledger.php?customer_id=<?php echo $customer_id; ?>" class="btn btn-secondary">Clear</a>
            </div>
    </form>
</div>

<div class="stats-container">
    <div class="stat-card" style="border-color: #27ae60;">
        <h3>Total Billed (Credits)</h3>
        <p>Rs. <?php echo number_format($total_credits, 2); ?></p>
    </div>
    <div class="stat-card" style="border-color: #c0392b;">
        <h3>Total Returns (Debits)</h3>
        <p>- Rs. <?php echo number_format($total_debits, 2); ?></p>
    </div>
    <div class="stat-card" style="border-color: #2980b9;">
        <h3>Net Business</h3>
        <p>Rs. <?php echo number_format($net_revenue, 2); ?></p>
    </div>
</div>

<div class="card">
    <h2>Detailed Transactions for <?php echo date("M j, Y", strtotime($start_date)); ?> to <?php echo date("M j, Y", strtotime($end_date)); ?></h2>
    <table class="styled-table">
        <thead>
            <tr>
                <th style="width: 150px;">Date</th>
                <th>Details</th>
                <th style="text-align: right;">Credit</th>
                <th style="text-align: right;">Debit</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($ledger_items) > 0): ?>
                <?php foreach($ledger_items as $item): ?>
                    <?php
                        $credit = (float)($item['credit'] ?? 0);
                        $debit = (float)($item['debit'] ?? 0);
                        $row_style = '';
                        if (str_contains($item['entry_type'], 'return') || str_contains($item['entry_type'], 'exchange')) {
                            $row_style = 'color: var(--danger-color);';
                        }
                    ?>
                    <tr style="<?php echo $row_style; ?>">
                        <td><?php echo date("Y-m-d H:i", strtotime($item['entry_date'])); ?></td>
                        <td><?php echo htmlspecialchars($item['details']); ?></td>
                        <td style="text-align: right;">
                            <?php echo ($credit > 0) ? 'Rs. ' . number_format($credit, 2) : '-'; ?>
                        </td>
                        <td style="text-align: right;">
                             <?php echo ($debit > 0) ? 'Rs. ' . number_format($debit, 2) : '-'; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4">No transactions found for this customer in the selected period.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Pagination Controls -->
    <div id="product-pagination">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <?php
                $query_params = http_build_query([
                    'page' => $i,
                    'start_date' => $start_date,
                    'end_date' => $end_date,
                    'customer_id' => $customer_id
                ]);
            ?>
            <a href="?<?php echo $query_params; ?>" class="pagination-link <?php echo $i == $page ? 'active' : ''; ?>">
                <?php echo $i; ?>
            </a>
        <?php endfor; ?>
    </div>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>