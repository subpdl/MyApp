<?php
include 'includes/header.php';

// --- Security Check ---
// Optional: Restrict this page to admins if needed
if ($_SESSION['role'] !== 'admin') {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

// --- Date Filtering ---
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';

$date_filter_sql = '';
$params = [];
$types = '';
$status_filter_sql = " AND s.status = 'completed' ";
if (!empty($start_date) && !empty($end_date)) {
    $date_filter_sql = " WHERE s.sale_date BETWEEN ? AND ?";
    $start_date_param = $start_date;
    $end_date_param = $end_date . ' 23:59:59';
    $params[] = $start_date_param;
    $params[] = $end_date_param;
    $types = "ss";
}

// --- 0. Category Performance (Revenue, Cost, Profit, Margin) ---
$category_performance_sql = "
    SELECT
        c.name as category_name,
        SUM(si.quantity * si.price_per_unit) as net_revenue,
        SUM(si.quantity * p.buy_price) as net_cost,
        SUM(si.quantity * (si.price_per_unit - p.buy_price)) as net_profit
    FROM sale_items si
    JOIN sales s ON si.sale_id = s.id
    JOIN products p ON si.product_id = p.id
    LEFT JOIN categories c ON p.category_id = c.id " . ($date_filter_sql ? $date_filter_sql . $status_filter_sql : " WHERE s.status = 'completed' ") . "
    " . $date_filter_sql . "
    GROUP BY c.id
    ORDER BY net_profit DESC
";
$category_performance_stmt = $conn->prepare($category_performance_sql);
if (!empty($start_date) && !empty($end_date)) {
    $category_performance_stmt->bind_param("ss", $start_date_param, $end_date_param);
}
$category_performance_stmt->execute();
$category_performance_result = $category_performance_stmt->get_result();

$category_performance_data = ['labels' => [], 'revenue' => [], 'cost' => [], 'profit' => [], 'rows' => []];
while($row = $category_performance_result->fetch_assoc()) {
    $category_performance_data['rows'][] = $row; // Store rows for table
    $category_performance_data['labels'][] = $row['category_name'];
    $category_performance_data['revenue'][] = $row['net_revenue'];
    $category_performance_data['cost'][] = $row['net_cost'];
    $category_performance_data['profit'][] = $row['net_profit'];
}

// --- 1. Best-Selling Products (by quantity) ---
$best_selling_sql = "
    SELECT p.name, p.sku, SUM(si.quantity) as total_sold
    FROM sale_items si
    JOIN sales s ON si.sale_id = s.id
    JOIN products p ON si.product_id = p.id
    " . str_replace('s.sale_date', 's.sale_date', $date_filter_sql) . $status_filter_sql . "
    GROUP BY p.id, p.name, p.sku
    HAVING total_sold > 0.000001 -- Add a small tolerance for floating point comparison
    ORDER BY total_sold DESC
    LIMIT 10
";
$best_selling_stmt = $conn->prepare($best_selling_sql);
if (!empty($params)) {
    $best_selling_stmt->bind_param($types, ...$params);
}
$best_selling_stmt->execute();
$best_selling_result = $best_selling_stmt->get_result();

$best_selling_data = ['labels' => [], 'data' => [], 'rows' => []];
while($row = $best_selling_result->fetch_assoc()) {
    $best_selling_data['rows'][] = $row; // Store rows for table
    $best_selling_data['labels'][] = $row['name'];
    $best_selling_data['data'][] = $row['total_sold'];
}

// --- 2. Top-Grossing Products (by revenue) ---
$top_grossing_sql = "
    SELECT p.name, p.sku, SUM(si.quantity * si.price_per_unit) as net_revenue
    FROM sale_items si
    JOIN sales s ON si.sale_id = s.id
    JOIN products p ON si.product_id = p.id
    " . str_replace('s.sale_date', 's.sale_date', $date_filter_sql) . $status_filter_sql . "
    GROUP BY p.id, p.name, p.sku
    HAVING net_revenue > 0.000001 -- Add a small tolerance for floating point comparison
    ORDER BY net_revenue DESC
    LIMIT 10
";
$top_grossing_stmt = $conn->prepare($top_grossing_sql);
if (!empty($params)) {
    $top_grossing_stmt->bind_param($types, ...$params);
}
$top_grossing_stmt->execute();
$top_grossing_result = $top_grossing_stmt->get_result();

$top_grossing_data = ['labels' => [], 'data' => [], 'rows' => []];
while($row = $top_grossing_result->fetch_assoc()) {
    $top_grossing_data['rows'][] = $row; // Store rows for table
    $top_grossing_data['labels'][] = $row['name'];
    $top_grossing_data['data'][] = $row['net_revenue'];
}

// --- 3. Low Stock Items ---
$low_stock_threshold = 5; // Set your low stock warning level here
$low_stock_sql = "
    SELECT name, sku, quantity
    FROM products
    WHERE quantity <= ?
    ORDER BY quantity ASC
";
$low_stock_stmt = $conn->prepare($low_stock_sql);
$low_stock_stmt->bind_param("i", $low_stock_threshold);
$low_stock_stmt->execute();
$low_stock_result = $low_stock_stmt->get_result();

// --- 4. Stock Aging (products that haven't sold recently) ---
$stock_aging_sql = "
    SELECT p.name, p.sku, p.quantity, p.created_at, MAX(s.sale_date) as last_sold_date
    FROM products p
    LEFT JOIN sale_items si ON p.id = si.product_id
    LEFT JOIN sales s ON (si.sale_id = s.id AND s.status = 'completed')
    WHERE p.quantity > 0
    GROUP BY p.id, p.name, p.sku, p.quantity, p.created_at
    ORDER BY last_sold_date ASC, p.created_at ASC
    LIMIT 15
";
$stock_aging_result = $conn->query($stock_aging_sql);

?>

<div class="card">
    <h2>Report & Analytics</h2>
    <?php include 'includes/analytics_nav.php'; ?>
</div>

<div class="card">
    <h2>Filter Performance Analytics by Date</h2>
    <form action="analytics.php" method="get">
        <div class="form-grid" style="grid-template-columns: 1fr 1fr auto; align-items: end; gap: 15px;">
            <div class="form-group">
                <label for="start_date">Start Date</label>
                <input type="hidden" name="start_date" id="start_date_ad" value="<?php echo htmlspecialchars($start_date); ?>"><input type="text" id="start_date_bs" class="nepali-datepicker-input" data-hidden-input="start_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
            </div>
            <div class="form-group">
                <label for="end_date">End Date</label>
                <input type="hidden" name="end_date" id="end_date_ad" value="<?php echo htmlspecialchars($end_date); ?>"><input type="text" id="end_date_bs" class="nepali-datepicker-input" data-hidden-input="end_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="submit" class="btn">Apply Filter</button>
                <a href="analytics.php" class="btn" style="background-color: #7f8c8d;">Clear</a>
            </div>
        </div>
    </form>
    <p style="margin-top: 15px; font-size: 0.9em; color: #555;">Note: If no dates are selected, reports will show all-time data.</p>
</div>

<!-- Visualizations Section -->
<div class="card">
    <h2>Performance Overview</h2>
    <div class="analytics-grid">
        <div class="chart-container full-width">
            <h3>Category Performance (Revenue vs Cost vs Profit)</h3>
            <canvas id="categoryPerformanceChart"></canvas>
        </div>
        <div class="chart-container">
            <h3>Best-Selling Products (Units)</h3>
            <canvas id="bestSellingChart"></canvas>
        </div>
        <div class="chart-container">
            <h3>Top-Grossing Products (Revenue)</h3>
            <canvas id="topGrossingChart"></canvas>
        </div>
    </div>
</div>

<style>
.analytics-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-top: 20px;
}
.chart-container {
    padding: 20px;
    border: 1px solid var(--border-color);
    border-radius: 8px;
    background-color: #fdfdfd;
    height: 400px; /* Give charts a fixed height */
    position: relative;
}
.chart-container h3 {
    text-align: center;
    margin-top: 0;
    margin-bottom: 15px;
    font-size: 1.1em;
}
.full-width {
    grid-column: 1 / -1;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const currencySymbol = '<?php echo $APP_SETTINGS['currency_symbol'] ?? 'Rs.'; ?>';

    // 1. Category Performance Chart (Grouped Bar)
    const categoryCtx = document.getElementById('categoryPerformanceChart').getContext('2d');
    new Chart(categoryCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($category_performance_data['labels']); ?>,
            datasets: [
                {
                    label: 'Net Revenue',
                    data: <?php echo json_encode($category_performance_data['revenue']); ?>,
                    backgroundColor: 'rgba(54, 162, 235, 0.7)',
                },
                {
                    label: 'Net Cost',
                    data: <?php echo json_encode($category_performance_data['cost']); ?>,
                    backgroundColor: 'rgba(255, 99, 132, 0.7)',
                },
                {
                    label: 'Net Profit',
                    data: <?php echo json_encode($category_performance_data['profit']); ?>,
                    backgroundColor: 'rgba(75, 192, 192, 0.7)',
                }
            ]
        },
        options: { responsive: true, maintainAspectRatio: false }
    });

    // 2. Best Selling Chart (Horizontal Bar)
    const bestSellingCtx = document.getElementById('bestSellingChart').getContext('2d');
    new Chart(bestSellingCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($best_selling_data['labels']); ?>,
            datasets: [{
                label: 'Units Sold',
                data: <?php echo json_encode($best_selling_data['data']); ?>,
                backgroundColor: 'rgba(153, 102, 255, 0.7)',
            }]
        },
        options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
    });

    // 3. Top Grossing Chart (Doughnut)
    const topGrossingCtx = document.getElementById('topGrossingChart').getContext('2d');
    new Chart(topGrossingCtx, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode($top_grossing_data['labels']); ?>,
            datasets: [{
                label: 'Revenue',
                data: <?php echo json_encode($top_grossing_data['data']); ?>,
                backgroundColor: ['#FF6384', '#36A2EB', '#FFCE56', '#4BC0C0', '#9966FF', '#FF9F40', '#E7E9ED', '#8395a7', '#c8d6e5', '#576574'],
            }]
        },
        options: { responsive: true, maintainAspectRatio: false }
    });
});
</script>

<div class="form-grid">
    <!-- Best Selling Products -->
    <div class="card">
        <h2>Best-Selling Products (By Units Sold)</h2>
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Units Sold</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($best_selling_data['rows'] as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                    <td><?php echo $row['total_sold']; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Top Grossing Products -->
    <div class="card">
        <h2>Top-Grossing Products (By Revenue)</h2>
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Total Revenue</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($top_grossing_data['rows'] as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                    <td>Rs. <?php echo number_format($row['net_revenue'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2>Category Performance</h2>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Category</th>
                <th>Net Revenue</th>
                <th>Net Cost</th>
                <th>Net Profit</th>
                <th>Gross Margin %</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($category_performance_data['rows']) > 0): ?>
                <?php foreach($category_performance_data['rows'] as $row): ?>
                    <?php
                        // Calculate margin, avoiding division by zero
                        $margin = ($row['net_revenue'] > 0) ? ($row['net_profit'] / $row['net_revenue']) * 100 : 0;
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['category_name']); ?></td>
                        <td>Rs. <?php echo number_format($row['net_revenue'], 2); ?></td>
                        <td>Rs. <?php echo number_format($row['net_cost'], 2); ?></td>
                        <td>Rs. <?php echo number_format($row['net_profit'], 2); ?></td>
                        <td style="font-weight: bold;"><?php echo number_format($margin, 2); ?>%</td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="5">No sales data available to calculate category performance.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="form-grid">
    <!-- Low Stock Items -->
    <div class="card">
        <h2>Low Stock Alert (<= <?php echo $low_stock_threshold; ?> units)</h2>
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Remaining Stock</th>
                </tr>
            </thead>
            <tbody>
                <?php while($row = $low_stock_result->fetch_assoc()): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                    <td><?php echo $row['quantity']; ?></td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <!-- Stock Aging -->
    <div class="card">
        <h2>Stock Aging (Oldest Items)</h2>
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Last Sold</th>
                </tr>
            </thead>
            <tbody>
                <?php while($row = $stock_aging_result->fetch_assoc()): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['name']); ?> (Qty: <?php echo $row['quantity']; ?>)</td>
                    <td><?php echo $row['last_sold_date'] ? date("M j, Y", strtotime($row['last_sold_date'])) : 'Never Sold'; ?></td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>