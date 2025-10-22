<?php
include 'includes/header.php';

// --- Security Check ---
if (!has_permission('view_financial_reports')) {
    echo "<div class='card error-message'>You do not have permission to view this page.</div>";
    include 'includes/footer.php';
    exit();
}

// --- Fetch Sales Data Grouped by Category ---
$category_sql = "
    SELECT
        c.id,
        c.name,
        COUNT(DISTINCT s.id) as total_sales,
        SUM(si.quantity) as total_quantity_sold,
        SUM(si.quantity * si.price_per_unit) as gross_revenue,
        SUM(si.quantity * (si.price_per_unit - p.buy_price)) as estimated_profit
    FROM sale_items si
    JOIN sales s ON si.sale_id = s.id
    JOIN products p ON si.product_id = p.id
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE s.status = 'completed'
    GROUP BY c.id, c.name
    ORDER BY estimated_profit DESC
";
$category_report = $conn->query($category_sql);
$category_chart_data = ['labels' => [], 'revenue' => [], 'rows' => []];
if ($category_report->num_rows > 0) {
    while($row = $category_report->fetch_assoc()) {
        $category_chart_data['rows'][] = $row;
        $category_chart_data['labels'][] = $row['name'];
        $category_chart_data['revenue'][] = $row['gross_revenue'];
    }
    mysqli_data_seek($category_report, 0); // Reset pointer for table loop
}

// --- Fetch Sales Data Grouped by Brand ---
$brand_sql = "
    SELECT
        b.id,
        b.name,
        COUNT(DISTINCT s.id) as total_sales,
        SUM(si.quantity) as total_quantity_sold,
        SUM(si.quantity * si.price_per_unit) as gross_revenue,
        SUM(si.quantity * (si.price_per_unit - p.buy_price)) as estimated_profit
    FROM sale_items si
    JOIN sales s ON si.sale_id = s.id
    JOIN products p ON si.product_id = p.id
    LEFT JOIN brands b ON p.brand_id = b.id
    WHERE s.status = 'completed'
    GROUP BY b.id, b.name
    ORDER BY estimated_profit DESC
";
$brand_report = $conn->query($brand_sql);
$brand_chart_data = ['labels' => [], 'profit' => [], 'rows' => []];
if ($brand_report->num_rows > 0) {
    while($row = $brand_report->fetch_assoc()) {
        $brand_chart_data['rows'][] = $row;
        $brand_chart_data['labels'][] = $row['name'];
        $brand_chart_data['profit'][] = $row['estimated_profit'];
    }
    mysqli_data_seek($brand_report, 0); // Reset pointer for table loop
}

?>

<div class="card">
    <h2>Report & Analytics</h2>
    <?php include 'includes/analytics_nav.php'; ?>
</div>

<!-- Visualizations Section -->
<div class="card">
    <h2>Reports Overview</h2>
    <div class="analytics-grid">
        <div class="chart-container">
            <h3>Gross Revenue by Category</h3>
            <canvas id="categoryRevenueChart"></canvas>
        </div>
        <div class="chart-container">
            <h3>Estimated Profit by Brand</h3>
            <canvas id="brandProfitChart"></canvas>
        </div>
    </div>
</div>

<style>
.analytics-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px; }
.chart-container { padding: 20px; border: 1px solid var(--border-color); border-radius: 8px; background-color: #fdfdfd; height: 400px; position: relative; }
.chart-container h3 { text-align: center; margin-top: 0; margin-bottom: 15px; font-size: 1.1em; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Category Revenue Chart (Doughnut)
    const categoryCtx = document.getElementById('categoryRevenueChart').getContext('2d');
    new Chart(categoryCtx, { type: 'doughnut', data: { labels: <?php echo json_encode($category_chart_data['labels']); ?>, datasets: [{ label: 'Revenue', data: <?php echo json_encode($category_chart_data['revenue']); ?>, backgroundColor: ['#FF6384', '#36A2EB', '#FFCE56', '#4BC0C0', '#9966FF', '#FF9F40'] }] }, options: { responsive: true, maintainAspectRatio: false } });

    // Brand Profit Chart (Bar)
    const brandCtx = document.getElementById('brandProfitChart').getContext('2d');
    new Chart(brandCtx, { type: 'bar', data: { labels: <?php echo json_encode($brand_chart_data['labels']); ?>, datasets: [{ label: 'Estimated Profit', data: <?php echo json_encode($brand_chart_data['profit']); ?>, backgroundColor: 'rgba(75, 192, 192, 0.7)' }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } } });
});
</script>

<div class="card">
    <h2><i class="fa-solid fa-tags"></i> Sales Report by Category</h2>
    <p>This report shows sales performance for each product category.</p>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Category</th>
                <th>Total Items Sold</th>
                <th>Gross Revenue</th>
                <th>Estimated Profit</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($category_report->num_rows > 0): ?>
                <?php while($row = $category_report->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                        <td><?php echo $row['total_quantity_sold']; ?></td>
                        <td>Rs. <?php echo number_format($row['gross_revenue'], 2); ?></td>
                        <td>Rs. <?php echo number_format($row['estimated_profit'], 2); ?></td>
                        <td class="action-links">
                            <a href="inventory.php?category_id=<?php echo $row['id']; ?>" class="btn btn-small btn-secondary">View Products</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr><td colspan="5" style="text-align: center;">No sales data available for categories.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="card">
    <h2><i class="fa-solid fa-copyright"></i> Sales Report by Brand</h2>
    <p>This report shows sales performance for each brand.</p>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Brand</th>
                <th>Total Items Sold</th>
                <th>Gross Revenue</th>
                <th>Estimated Profit</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($brand_report->num_rows > 0): ?>
                <?php while($row = $brand_report->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                        <td><?php echo $row['total_quantity_sold']; ?></td>
                        <td>Rs. <?php echo number_format($row['gross_revenue'], 2); ?></td>
                        <td>Rs. <?php echo number_format($row['estimated_profit'], 2); ?></td>
                        <td class="action-links">
                            <a href="inventory.php?brand_id=<?php echo $row['id']; ?>" class="btn btn-small btn-secondary">View Products</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr><td colspan="5" style="text-align: center;">No sales data available for brands.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>