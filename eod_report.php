<?php
include 'includes/header.php';

// --- Security Check ---
if (!has_permission('view_financial_reports')) {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

// --- Date Filtering ---
$report_date = isset($_GET['report_date']) ? $_GET['report_date'] : date('Y-m-d');

require_once 'includes/EodReportRepository.php';
$reportRepo = new EodReportRepository($conn);

// Fetch all data using the repository
$report_data = $reportRepo->getReportData($report_date);
$total_sales = $report_data['gross_sales'];
$total_refunds = $report_data['total_refunds'];
$net_revenue = $report_data['net_revenue'];
$sales_by_user_result = $report_data['sales_by_user'];

?>

<div class="card">
    <h2>Report & Analytics</h2>
    <?php include 'includes/analytics_nav.php'; ?>
</div>

<div class="card">
    <h2>End-of-Day (EOD) Report Filter</h2>
    <form action="eod_report.php" method="get" class="form-grid" style="grid-template-columns: 1fr auto; align-items: end; max-width: 400px;">
        <div class="form-group">
            <label for="report_date">Select Report Date</label>
            <input type="hidden" name="report_date" id="report_date_ad" value="<?php echo htmlspecialchars($report_date); ?>"><input type="text" id="report_date_bs" class="nepali-datepicker-input" data-hidden-input="report_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
        </div>
        <div class="form-actions" style="margin-top: 0;">
            <button type="submit" class="btn">Generate Report</button>
        </div>
    </form>
</div>

<div class="printable-area">
    <div class="card no-print" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
        <h2 style="margin: 0;">Report for <?php echo date("F j, Y", strtotime($report_date)); ?></h2>
        <button onclick="window.print()" class="btn"><i class="fa-solid fa-print"></i> Print Report</button>
    </div>

    <div class="stats-container" style="grid-template-columns: repeat(3, 1fr);">
        <div class="stat-card" style="border-color: #27ae60;">
            <h3>Total Sales Revenue</h3>
            <p>Rs. <?php echo format_nepali_currency($total_sales); ?></p>
        </div>
        <div class="stat-card" style="border-color: #e74c3c;">
            <h3>Total Refunds</h3>
            <p>- Rs. <?php echo format_nepali_currency($total_refunds); ?></p>
        </div>
        <div class="stat-card" style="border-color: var(--primary-color);">
            <h3>Net Revenue</h3>
            <p>Rs. <?php echo format_nepali_currency($net_revenue); ?></p>
        </div>
    </div>

    <div class="card">
        <h2>Sales by User</h2>
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Staff Member</th>
                    <th style="text-align: center;">Number of Sales</th>
                    <th style="text-align: right;">Total Revenue Generated</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($sales_by_user_result) > 0): ?>
                    <?php foreach($sales_by_user_result as $row): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                        <td style="text-align: center;"><?php echo $row['sale_count']; ?></td>
                        <td style="text-align: right;">Rs. <?php echo format_nepali_currency($row['total_revenue']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="3" style="text-align: center;">No sales recorded for this day.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>