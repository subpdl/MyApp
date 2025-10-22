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

$view = $_GET['view'] ?? 'general'; // 'general' or 'balances'

$ledgerRepo = new LedgerRepository($conn);
$customerRepo = new CustomerRepository($conn);
$converter = new DateConverter();

?>

<div class="card">
    <h2>Financial Ledgers</h2>
    <div class="tab-nav">
        <a href="ledger.php?view=general" class="tab-link <?php echo ($view === 'general') ? 'active' : ''; ?>">General Ledger</a>
        <a href="ledger.php?view=balances" class="tab-link <?php echo ($view === 'balances') ? 'active' : ''; ?>">Customer Balances</a>
    </div>
</div>

<?php if ($view === 'general'): ?>
    <?php
        // --- Date Filtering for Ledger ---
        $start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
        $end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');
        $search_query = isset($_GET['search']) ? $_GET['search'] : '';
        $customer_id = 0; // Always general, not customer-specific

        // --- Pagination ---
        $limit = $APP_SETTINGS['pagination_limit'] ?? 25;
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;

        $filters = [
            'search' => $search_query,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'customer_id' => $customer_id
        ];

        // --- Fetch Summary & Ledger Data ---
        $summary_result = $ledgerRepo->getSummary($start_date, $end_date, null); // Pass null for customer_id
        $ledger_data = $ledgerRepo->findAllTransactionsAndExpensesPaginated($filters, $page, $limit);
        $ledger_items = $ledger_data['items'];
        $total_pages = $ledger_data['total_pages'];

        // Calculate outstanding balance
        $balance_summary = $ledgerRepo->getSummary('1970-01-01', date('Y-m-d'), null); // Pass null for customer_id
        $outstanding_balance = $balance_summary['total_debits'] - $balance_summary['total_credits'];

        // --- Running Balance Calculation ---
        $opening_balance_summary = $ledgerRepo->getSummary('1970-01-01', date('Y-m-d', strtotime($start_date . ' -1 day')), null); // Pass null for customer_id
        $opening_balance = $opening_balance_summary['total_debits'] - $opening_balance_summary['total_credits'];
        $running_balance = $opening_balance; // Initialize running balance
    ?>
    <div class="card">
        <div class="form-actions" style="justify-content: flex-end;">
            <button onclick="window.print()" class="btn"><i class="fa-solid fa-print"></i> Print Ledger</button>
        </div>
        <form action="ledger.php" method="get" class="form-grid" style="align-items: end; gap: 15px;">
            <input type="hidden" name="view" value="general">
            <div class="form-group">
                <label for="search">Search Details</label>
                <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search_query); ?>" placeholder="e.g., Invoice #123, Expense for rent">
            </div>
            <div class="form-group">
                <label for="start_date">Start Date</label>
                <input type="hidden" name="start_date" id="start_date_ad" value="<?php echo htmlspecialchars($start_date); ?>"><input type="text" id="start_date_bs" class="nepali-datepicker-input" data-hidden-input="start_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
            </div>
            <div class="form-group">
                <label for="end_date">End Date</label>
                <input type="hidden" name="end_date" id="end_date_ad" value="<?php echo htmlspecialchars($end_date); ?>"><input type="text" id="end_date_bs" class="nepali-datepicker-input" data-hidden-input="end_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
            </div>
            <div class="form-actions" style="margin-top: 0;">
                <button type="submit" class="btn">Filter</button>
                <a href="ledger.php?view=general" class="btn btn-secondary">Clear</a>
            </div>
        </form>

        <div class="stats-container" style="margin-top: 20px;">
            <div class="stat-card" style="border-color: var(--success-color);">
                <h3>Net Revenue</h3>
                <p>Rs. <?php echo format_nepali_currency($summary_result['net_revenue']); ?></p>
            </div>
            <div class="stat-card" style="border-color: var(--danger-color);">
                <h3>Total Expenses</h3>
                <p>Rs. <?php echo format_nepali_currency($summary_result['total_expenses']); ?></p>
            </div>
            <div class="stat-card" style="border-color: #2980b9;">
                <h3>Net Profit / Loss</h3>
                <p class="balance-value <?php echo ($summary_result['net_profit'] < 0) ? 'negative-balance' : ''; ?>">Rs. <?php echo format_nepali_currency($summary_result['net_profit']); ?></p>
            </div>
        </div>

        <table class="styled-table" style="margin-top: 20px;">
            <thead>
                <tr>
                    <th style="width: 150px;">Date</th>
                    <th>Type</th>
                    <th>Details</th>
                    <th style="text-align: right;">Credit</th>
                    <th style="text-align: right;">Debit</th>
                    <th style="text-align: right;">Balance</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($ledger_items) > 0): ?>
                    <tr style="font-weight: bold; background-color: var(--content-bg);">
                        <td colspan="5" style="text-align: right;">Opening Balance:</td>
                        <td style="text-align: right;"><?php echo format_nepali_currency($running_balance); ?></td>
                    </tr>
                    <?php
                        $page_total_credit = 0;
                        $page_total_debit = 0;
                    ?>
                    <?php foreach($ledger_items as $item): ?>
                        <?php
                            $credit = (float)($item['credit'] ?? 0);
                            $debit = (float)($item['debit'] ?? 0);
                            $page_total_credit += $credit;
                            $page_total_debit += $debit;
                            $running_balance += ($debit - $credit);
                            $row_style = '';
                            if ($item['entry_type'] === 'sale') {
                                $row_style = 'color: var(--text-primary);';
                            } elseif ($item['entry_type'] === 'expense') {
                                $row_style = 'color: var(--danger-color);';
                            } elseif ($item['entry_type'] === 'payment' || $item['entry_type'] === 'credit_note') {
                                $row_style = 'color: var(--success-color);';
                            }
                        ?>
                        <tr style="<?php echo $row_style; ?>" data-label="Details">
                            <td>
                                <?php 
                                    echo date("Y-m-d H:i", strtotime($item['entry_date'])); 
                                    $entry_timestamp = strtotime($item['entry_date']);
                                    $nepali_date_str = $converter->getFormattedBsDate(date('Y', $entry_timestamp), date('m', $entry_timestamp), date('d', $entry_timestamp));
                                ?>
                                <br>
                                <small style="color: #555;">(<?php echo $nepali_date_str; ?>)</small>
                            </td>
                            <td data-label="Type"><span class="status-badge status-<?php echo strtolower($item['entry_type']); ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $item['entry_type']))); ?></span></td>
                            <td data-label="Details"><?php echo htmlspecialchars($item['details']); ?></td>
                            <td data-label="Credit" style="text-align: right;"><?php echo ($credit > 0) ? 'Rs. ' . format_nepali_currency($credit) : '-'; ?></td>
                            <td data-label="Debit" style="text-align: right;"><?php echo ($debit > 0) ? 'Rs. ' . format_nepali_currency($debit) : '-'; ?></td>
                            <td data-label="Balance" style="text-align: right; font-weight: 500;">Rs. <?php echo format_nepali_currency($running_balance); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="6">No transactions found for the selected period.</td></tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <?php if (count($ledger_items) > 0): ?>
                <tr style="font-weight: bold; background-color: var(--sidebar-hover-bg);">
                    <td colspan="3" style="text-align: right;">Page Totals:</td>
                    <td style="text-align: right;">Rs. <?php echo format_nepali_currency($page_total_credit); ?></td>
                    <td style="text-align: right;">Rs. <?php echo format_nepali_currency($page_total_debit); ?></td>
                    <td style="text-align: right;">Rs. <?php echo format_nepali_currency($running_balance); ?></td>
                </tr>
                <?php endif; ?>
            </tfoot>
        </table>

        <!-- Pagination Controls -->
        <div id="product-pagination">
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <?php
                    $query_params = http_build_query(array_merge($_GET, ['page' => $i]));
                ?>
                <a href="?<?php echo $query_params; ?>" class="pagination-link <?php echo $i == $page ? 'active' : ''; ?>">
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>
        </div>
    </div>

<?php elseif ($view === 'balances'): ?>
    <?php
        $customer_balances = $ledgerRepo->getCustomerBalances();
    ?>
    <div class="card">
        <p>This page provides a summary of outstanding balances for all customers.</p>
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Customer Name</th>
                    <th>Contact</th>
                    <th style="text-align: right;">Total Billed</th>
                    <th style="text-align: right;">Total Paid</th>
                    <th style="text-align: right;">Outstanding Balance</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($customer_balances) > 0): ?>
                    <?php foreach($customer_balances as $customer): ?>
                        <tr>
                            <td data-label="Customer Name"><?php echo htmlspecialchars($customer['name']); ?></td>
                            <td data-label="Contact">
                                <?php echo htmlspecialchars($customer['email']); ?>
                                <?php if($customer['email'] && $customer['phone']) echo '<br>'; ?>
                                <?php echo htmlspecialchars($customer['phone']); ?>
                            </td>
                            <td data-label="Total Billed" style="text-align: right;">Rs. <?php echo format_nepali_currency($customer['total_billed']); ?></td>
                            <td data-label="Total Paid" style="text-align: right;">Rs. <?php echo format_nepali_currency($customer['total_paid']); ?></td>
                            <td data-label="Balance" style="text-align: right; font-weight: bold; <?php echo ($customer['balance'] > 0) ? 'color: var(--danger-color);' : ''; ?>">
                                Rs. <?php echo format_nepali_currency($customer['balance']); ?>
                            </td>
                            <td data-label="Actions" class="action-links">
                                <a href="customer_profile.php?id=<?php echo $customer['id']; ?>" class="btn btn-small btn-secondary">View Ledger</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="6" style="text-align: center;">No customers found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php
    $conn->close();
    include 'includes/footer.php';
?>