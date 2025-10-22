<?php
include 'includes/header.php';
require_once 'includes/DashboardRepository.php';

// --- Date Filtering ---
$current_range = $_GET['range'] ?? 'last_7_days'; // Default to 'last_7_days'
$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-6 days'));
$end_date = $_GET['end_date'] ?? date('Y-m-d');

$dashboardRepo = new DashboardRepository($conn);

// 1. Fetch Summary Stats
$summary_stats = $dashboardRepo->getSummaryStats($start_date, $end_date);
$net_revenue = $summary_stats['net_revenue'];
$net_profit = $summary_stats['net_profit'];
$total_sales_count = $summary_stats['total_sales_count'];

// --- Previous Period Comparison ---
$current_start = new DateTime($start_date);
$current_end = new DateTime($end_date);
$days_diff = $current_start->diff($current_end)->days + 1;

$previous_end = clone $current_start;
$previous_end->modify('-1 day');
$previous_start = clone $previous_end;
$previous_start->modify('-' . ($days_diff - 1) . ' days');

$previous_start_date = $previous_start->format('Y-m-d');
$previous_end_date = $previous_end->format('Y-m-d');
$previous_period_revenue = $dashboardRepo->getRevenueForPeriod($previous_start_date, $previous_end_date);

// 2. Fetch Data for Chart
$is_single_day = ($start_date === $end_date);
$chart_data = $dashboardRepo->getChartData($start_date, $end_date, $is_single_day);
$chart_labels = $chart_data['labels'];
$chart_values = $chart_data['revenue'];
$chart_profit_values = $chart_data['profit'];

// 3. Fetch Low Stock Items
$low_stock_threshold = $APP_SETTINGS['low_stock_threshold'] ?? 5;
$low_stock_result = $dashboardRepo->getLowStockItems($low_stock_threshold);

// 4. Fetch Recent Sales
$recent_sales = $dashboardRepo->getRecentSales(5);

// 5. Fetch Top Selling Products
$top_products = $dashboardRepo->getTopSellingProducts($start_date, $end_date, 5);

// 6. Fetch Top Customers
$top_customers = $dashboardRepo->getTopCustomers($start_date, $end_date, 5);

// 7. Fetch Sales by Category for Pie Chart
$sales_by_category = $dashboardRepo->getSalesByCategory($start_date, $end_date);
?>

<div class="card">
    <h2>Details from 
        <?php echo !empty($start_date) ? date("M j, Y", strtotime($start_date)) : 'the beginning'; ?> 
        to 
        <?php echo !empty($end_date) ? date("M j, Y", strtotime($end_date)) : 'today'; ?>
    </h2>
    <div class="quick-date-filters">
        <a href="#" class="btn btn-small date-range-btn <?php echo ($current_range === 'today') ? 'active' : 'btn-secondary'; ?>" data-range="today">Today</a>
        <a href="#" class="btn btn-small date-range-btn <?php echo ($current_range === 'yesterday') ? 'active' : 'btn-secondary'; ?>" data-range="yesterday">Yesterday</a>
        <a href="#" class="btn btn-small date-range-btn <?php echo ($current_range === 'this_week') ? 'active' : 'btn-secondary'; ?>" data-range="this_week">This Week</a>
        <a href="#" class="btn btn-small date-range-btn <?php echo ($current_range === 'last_7_days') ? 'active' : 'btn-secondary'; ?>" data-range="last_7_days">Last 7 Days</a>
        <a href="#" class="btn btn-small date-range-btn <?php echo ($current_range === 'this_month') ? 'active' : 'btn-secondary'; ?>" data-range="this_month">This Month</a>
        <a href="#" class="btn btn-small date-range-btn <?php echo ($current_range === 'last_month') ? 'active' : 'btn-secondary'; ?>" data-range="last_month">Last Month</a>
        <a href="#" class="btn btn-small date-range-btn <?php echo ($current_range === 'all_time') ? 'active' : 'btn-secondary'; ?>" data-range="all_time">All Time</a>
    </div>

    <form action="dashboard.php" method="get" id="dashboard-filter-form" style="margin-bottom: 20px;">
        <input type="hidden" name="range" id="range_filter" value="<?php echo htmlspecialchars($current_range); ?>">
        <div class="form-grid" style="grid-template-columns: 1fr 1fr auto; align-items: end; gap: 10px;">
            <div class="form-group">
                <label for="start_date">Start Date</label>
                <input type="hidden" name="start_date" id="start_date_ad" value="<?php echo htmlspecialchars($start_date); ?>"><input type="text" id="start_date_bs" class="nepali-datepicker-input" data-hidden-input="start_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
            </div>
            <div class="form-group">
                <label for="end_date">End Date</label>
                <input type="hidden" name="end_date" id="end_date_ad" value="<?php echo htmlspecialchars($end_date); ?>"><input type="text" id="end_date_bs" class="nepali-datepicker-input" data-hidden-input="end_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
            </div>
            <button type="submit" class="btn">Filter</button>
        </div>
    </form>

    <div class="stats-container">
        <div class="stat-card">
            <h3>Net Revenue</h3>
            <p>Rs. <?php echo format_nepali_currency($net_revenue); ?></p>
            <?php
                $percentage_change = null;
                if ($previous_period_revenue > 0) {
                    $percentage_change = (($net_revenue - $previous_period_revenue) / $previous_period_revenue) * 100;
                }
            ?>
            <?php if ($previous_period_revenue == 0 && $net_revenue > 0): ?>
                <div class="stat-comparison positive">
                    <i class="fa-solid fa-star"></i> New Activity
                    <span class="comparison-text">vs. previous period</span>
                </div>
            <?php elseif ($percentage_change !== null): 
                $change_class = $percentage_change >= 0 ? 'positive' : 'negative';
                $change_icon = $percentage_change >= 0 ? 'fa-arrow-up' : 'fa-arrow-down';
            ?>
                <div class="stat-comparison <?php echo $change_class; ?>">
                    <i class="fa-solid <?php echo $change_icon; ?>"></i>
                    <?php echo number_format(abs($percentage_change), 2); ?>%
                    <span class="comparison-text">vs. previous period</span>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($_SESSION['role'] === 'admin'): ?>
            <div class="stat-card" style="border-color: #27ae60;">
                <h3>Estimated Profit</h3>
                <p>Rs. <?php echo format_nepali_currency($net_profit); ?></p>
            </div>
        <?php endif; ?>
        <div class="stat-card" style="border-color: #f39c12;">
            <h3>Total Sales</h3>
            <p><?php echo $total_sales_count; ?></p>
        </div>
    </div>
</div>

<div class="card">
    <div class="form-grid" style="grid-template-columns: 2fr 1fr; align-items: center; gap: 30px;">
        <div>
            <h2>Sales Trend</h2>
            <canvas id="salesChart"></canvas>
        </div>
        <div>
            <h2>Sales by Category</h2>
            <canvas id="categorySalesChart"></canvas>
        </div>
    </div>
</div>

<div class="form-grid" style="grid-template-columns: 1fr 1fr; align-items: start;">
    <div class="card" id="recent-sales-section">
        <h2><i class="fa-solid fa-clock-rotate-left" style="color: #3498db;"></i> Recent Sales</h2>
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Invoice #</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th style="text-align: right;">Amount</th>
                    <th style="text-align: center;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($recent_sales) > 0): ?>
                    <?php foreach($recent_sales as $sale): ?>
                    <tr>
                        <td>#<?php echo $sale['id']; ?></td>
                        <td><?php echo date("Y-m-d H:i", strtotime($sale['sale_date'])); ?></td>
                        <td><?php echo htmlspecialchars($sale['customer_name']); ?></td>
                        <td style="text-align: right;">Rs. <?php echo format_nepali_currency($sale['total_amount']); ?></td>
                        <td class="action-links" style="text-align: center;">
                            <a href="invoice.php?id=<?php echo $sale['id']; ?>" class="btn btn-small">View</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" style="text-align: center;">No recent sales found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card" id="top-products-section">
        <h2><i class="fa-solid fa-fire" style="color: #e74c3c;"></i> Top Selling Products</h2>
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th style="text-align: right;">Units Sold</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($top_products) > 0): ?>
                    <?php foreach($top_products as $product): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($product['name']); ?></td>
                        <td style="text-align: right; font-weight: bold;"><?php echo $product['total_quantity_sold']; ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="2" style="text-align: center;">No sales data for this period.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="form-grid" style="grid-template-columns: 1fr 1fr; align-items: start;">
    <div class="card" id="top-customers-section">
        <h2><i class="fa-solid fa-crown" style="color: #f1c40f;"></i> Top Customers</h2>
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th style="text-align: right;">Total Spent</th>
                    <th style="text-align: center;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($top_customers) > 0): ?>
                    <?php foreach($top_customers as $customer): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($customer['name']); ?></td>
                        <td style="text-align: right;">Rs. <?php echo format_nepali_currency($customer['total_spent']); ?></td>
                        <td class="action-links" style="text-align: center;">
                            <a href="customer_profile.php?id=<?php echo $customer['id']; ?>" class="btn btn-small">View</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="3" style="text-align: center;">No customer sales data for this period.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card" id="low-stock-section">
        <h2><i class="fa-solid fa-triangle-exclamation" style="color: #e67e22;"></i> Low Stock Alert (<= <?php echo $low_stock_threshold; ?> units)</h2>
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>SKU</th>
                    <th>Remaining Stock</th>
                    <th style="text-align: center;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($low_stock_result->num_rows > 0): ?>
                    <?php while($row = $low_stock_result->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                        <td><?php echo htmlspecialchars($row['sku']); ?></td>
                        <td class="low-stock-alert" style="text-align: center; font-weight: bold;" id="stock-qty-<?php echo $row['id']; ?>"><?php echo $row['quantity']; ?></td>
                        <td class="action-links" style="text-align: center;">
                            <button class="btn btn-small restock-btn" data-id="<?php echo $row['id']; ?>" data-name="<?php echo htmlspecialchars($row['name']); ?>">Re-stock</button>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Re-stock Modal -->
<div class="modal-overlay" id="restock-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="restock-modal-title">Re-stock Product</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <form id="restock-form">
            <input type="hidden" id="restock-product-id" name="product_id">
            <div class="form-group">
                <label for="restock-quantity">Quantity to Add</label>
                <input type="number" id="restock-quantity" name="quantity" required min="1">
            </div>
            <?php if ($_SESSION['role'] === 'admin'): ?>
            <div class="form-group">
                <label for="restock-buy-price">New Buy Price (Rs.)</label>
                <input type="number" id="restock-buy-price" name="buy_price" step="0.01" min="0" placeholder="Leave blank to keep current price">
            </div>
            <?php endif; ?>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger close-modal-btn" style="margin-right: 10px;">Cancel</button>
                <button type="submit" class="btn">Update Stock</button>
            </div>
        </form>
    </div>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // ... existing salesChart script ...

    // --- New Doughnut Chart for Sales by Category ---
    const categoryCtx = document.getElementById('categorySalesChart').getContext('2d');
    const categoryData = <?php echo json_encode($sales_by_category); ?>;
    
    const categoryLabels = categoryData.map(item => item.category_name);
    const categoryValues = categoryData.map(item => item.total_revenue);

    // Generate dynamic colors for the doughnut chart
    const dynamicColors = categoryValues.map((_, index) => {
        const hue = (index * 360 / categoryValues.length) % 360;
        return `hsla(${hue}, 70%, 60%, 0.8)`;
    });

    const categorySalesChart = new Chart(categoryCtx, {
        type: 'doughnut',
        data: {
            labels: categoryLabels,
            datasets: [{
                label: 'Sales by Category',
                data: categoryValues,
                backgroundColor: dynamicColors,
                borderColor: 'var(--card-bg)',
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'right' } }
        }
    });
});
</script>
?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const ctx = document.getElementById('salesChart').getContext('2d');
    const salesChart = new Chart(ctx, {
        type: 'line', // Reverted to line chart for trend analysis
        data: {
            labels: <?php echo json_encode($chart_labels); ?>,
            datasets: [
                {
                    label: 'Daily Gross Revenue',
                    data: <?php echo json_encode($chart_values); ?>,
                    backgroundColor: 'rgba(52, 152, 219, 0.2)',
                    borderColor: 'rgba(52, 152, 219, 1)',
                    borderWidth: 2,
                    tension: 0.1
                },
                <?php if ($_SESSION['role'] === 'admin'): ?>
                {
                    label: 'Daily Gross Profit',
                    data: <?php echo json_encode($chart_profit_values); ?>,
                    backgroundColor: 'rgba(46, 204, 113, 0.2)',
                    borderColor: 'rgba(46, 204, 113, 1)',
                    borderWidth: 2,
                    tension: 0.1
                },
                <?php endif; ?>
            ]
        },
        options: {
            responsive: true,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            scales: {
                x: {
                    display: true,
                    title: {
                        display: true
                    }
                },
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value, index, values) {
                            return 'Rs. ' + value;
                        }
                    },
                    title: {
                        display: true,
                        text: 'Amount (in Rs.)'
                    }
                }
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label) { label += ': '; }
                            return label + 'Rs. ' + context.parsed.y.toFixed(2);
                        }
                    }
                }
            }
        }
    });

    // --- Re-stock Logic ---
    const restockModal = document.getElementById('restock-modal');
    const restockForm = document.getElementById('restock-form');
    const restockModalTitle = document.getElementById('restock-modal-title');
    const restockProductIdInput = document.getElementById('restock-product-id');

    function closeRestockModal() {
        restockModal.classList.remove('active');
    }

    document.querySelectorAll('.restock-btn').forEach(button => {
        button.addEventListener('click', function() {
            const productId = this.dataset.id;
            const productName = this.dataset.name;

            // Populate and show the modal
            restockModalTitle.textContent = `Re-stock: ${productName}`;
            restockProductIdInput.value = productId;
            restockForm.reset(); // Clear previous values
            restockModal.classList.add('active');
        });
    });

    // Handle form submission
    restockForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(restockForm);

        fetch('ajax_restock_product.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast(data.message);
                closeRestockModal();
                // Refresh the page to show updated dashboard stats
                location.reload(); 
            } else {
                showToast(data.message, true);
            }
        });
    });

    // Close modal listeners
    restockModal.querySelectorAll('.close-modal-btn').forEach(btn => {
        btn.addEventListener('click', closeRestockModal);
    });
    restockModal.addEventListener('click', function(e) {
        if (e.target === restockModal) {
            closeRestockModal();
        }
    });

});
</script>
