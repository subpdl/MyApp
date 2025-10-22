<?php
include 'includes/header.php';
require_once 'includes/CustomerRepository.php';
require_once 'includes/LedgerRepository.php';

// --- Security Check ---
if ($_SESSION['role'] !== 'admin') {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$customerRepo = new CustomerRepository($conn);
$ledgerRepo = new LedgerRepository($conn);
$converter = new DateConverter();

// --- Get Customer ---
$customer_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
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

// --- Date Filtering for Ledger ---
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');
$search_query = isset($_GET['search']) ? $_GET['search'] : '';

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
$summary_result = $ledgerRepo->getSummary($start_date, $end_date, $customer_id);
$ledger_data = $ledgerRepo->findAllTransactionsAndExpensesPaginated($filters, $page, $limit); // This now includes payments
$ledger_items = $ledger_data['items'];
$total_pages = $ledger_data['total_pages'];

// Calculate outstanding balance
$balance_summary = $ledgerRepo->getSummary('1970-01-01', date('Y-m-d'), $customer_id);
$outstanding_balance = $balance_summary['total_debits'] - $balance_summary['total_credits'];

// --- Running Balance Calculation ---
// Get the opening balance at the start of the filtered period.
$opening_balance_summary = $ledgerRepo->getSummary('1970-01-01', date('Y-m-d', strtotime($start_date . ' -1 day')), $customer_id);
$opening_balance = $opening_balance_summary['total_debits'] - $opening_balance_summary['total_credits'];
$running_balance = $opening_balance; // Initialize running balance with the opening balance.
?>

<div class="card">
    <h2 style="text-align: center; text-transform: uppercase;"><?php echo htmlspecialchars($customer->name); ?></h2>
    <div class="profile-details" style="text-align: center; margin-top: 10px;">
        <p><i class="fa-solid fa-envelope icon-prefix"></i> <?php echo htmlspecialchars($customer->email ?: 'N/A'); ?></p>
        <p><i class="fa-solid fa-phone icon-prefix"></i> <?php echo htmlspecialchars($customer->phone ?: 'N/A'); ?></p>
        <p><i class="fa-solid fa-location-dot icon-prefix"></i> <?php echo htmlspecialchars($customer->address ?: 'N/A'); ?></p>
    </div>
</div>

<div class="stats-container">
    <div class="stat-card" style="border-color: #27ae60;">
        <h3>Total Payments (Credit)</h3>
        <p>Rs. <?php echo format_nepali_currency($summary_result['total_credits']); ?></p>
    </div>
    <div class="stat-card" style="border-color: #c0392b;">
        <h3>Total Billed (Debit)</h3>
        <p>Rs. <?php echo format_nepali_currency($summary_result['total_debits']); ?></p>
    </div>
    <div class="stat-card" style="border-color: #2980b9;">
        <h3>Outstanding Balance</h3>
        <p>Rs. <?php echo format_nepali_currency($outstanding_balance); ?></p>
    </div>
</div>

<div class="card">
    <h2>Transaction Ledger</h2>
    <div class="form-actions" style="justify-content: flex-end;">
        <button onclick="window.print()" class="btn"><i class="fa-solid fa-print"></i> Print Profile & Ledger</button>
    </div>
    <form action="customer_profile.php" method="get" class="form-grid" style="grid-template-columns: 2fr 1fr 1fr auto; align-items: end; gap: 15px;">
        <div class="form-group">
            <label for="search">Search Details</label>
            <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search_query); ?>" placeholder="e.g., Dell XPS 15, Sale #123">
        </div>
        <input type="hidden" name="id" value="<?php echo $customer_id; ?>">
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
            <a href="customer_profile.php?id=<?php echo $customer_id; ?>" class="btn btn-secondary">Clear</a>
        </div>
    </form>

    <table class="styled-table" style="margin-top: 20px;">
        <thead>
            <tr>
                <th style="width: 150px;">Date</th>
                <th>Details</th>
                <th style="text-align: right;">Credit</th>
                <th style="text-align: right;">Debit</th>
                <th style="text-align: right;">Balance</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($ledger_items) > 0): ?>
                <tr style="font-weight: bold; background-color: var(--content-bg);">
                    <td colspan="4" style="text-align: right;">Opening Balance:</td>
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
                        // Calculate running balance for each row
                        $running_balance += ($debit - $credit);
                        $row_style = '';
                        if ($item['entry_type'] === 'sale') {
                            $row_style = 'color: var(--danger-color);'; // A sale is a debit to the customer
                        } elseif ($item['entry_type'] === 'payment') {
                            $row_style = 'color: var(--success-color);'; // A payment is a credit
                        }
                    ?>
                    <tr style="<?php echo $row_style; ?>">
                        <td>
                            <?php 
                                echo date("Y-m-d H:i", strtotime($item['entry_date'])); 
                                $entry_timestamp = strtotime($item['entry_date']);
                                $nepali_date_str = $converter->getFormattedBsDate(date('Y', $entry_timestamp), date('m', $entry_timestamp), date('d', $entry_timestamp));
                            ?>
                            <br>
                            <small style="color: #555;">(<?php echo $nepali_date_str; ?>)</small>
                        </td>
                        <td><?php echo htmlspecialchars($item['details']); ?></td>
                        <td style="text-align: right;"><?php echo ($credit > 0) ? 'Rs. ' . format_nepali_currency($credit) : '-'; ?></td>
                        <td style="text-align: right;"><?php echo ($debit > 0) ? 'Rs. ' . format_nepali_currency($debit) : '-'; ?></td>
                        <td style="text-align: right; font-weight: 500;">Rs. <?php echo format_nepali_currency($running_balance); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="5">No transactions found for this customer in the selected period.</td></tr>
            <?php endif; ?>
        </tbody>
        <tfoot>
            <?php if (count($ledger_items) > 0): ?>
            <tr style="font-weight: bold; background-color: var(--sidebar-hover-bg);">
                <td colspan="2" style="text-align: right;">Page Totals:</td>
                <td style="text-align: right;">Rs. <?php echo format_nepali_currency($page_total_credit); ?></td>
                <td style="text-align: right;">Rs. <?php echo format_nepali_currency($page_total_debit); ?></td>
                <td style="text-align: right;">Rs. <?php echo format_nepali_currency($running_balance); ?></td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Pagination Controls -->
    <div id="product-pagination">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <?php
                $query_params = http_build_query([
                    'id' => $customer_id,
                    'page' => $i,
                    'search' => $search_query,
                    'start_date' => $start_date,
                    'end_date' => $end_date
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