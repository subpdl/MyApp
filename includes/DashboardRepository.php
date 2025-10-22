<?php

class DashboardRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Get summary statistics for a given date range.
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function getSummaryStats(string $start_date, string $end_date): array
    {
        $end_date_for_query = $end_date . ' 23:59:59';

        $stmt = $this->conn->prepare("
            SELECT
                COALESCE(SUM(s.total_amount), 0) as net_revenue,
                COALESCE(SUM((si.price_per_unit * si.quantity) - (p.buy_price * si.quantity)), 0) - COALESCE(SUM(s.discount_amount), 0) as net_profit,
                COUNT(DISTINCT s.id) as total_sales_count
            FROM sales s
            JOIN sale_items si ON s.id = si.sale_id
            LEFT JOIN products p ON si.product_id = p.id
            WHERE s.sale_date BETWEEN ? AND ?
            AND s.status = 'completed'
        ");
        $stmt->bind_param("ss", $start_date, $end_date_for_query);
        $stmt->execute();
        $summary = $stmt->get_result()->fetch_assoc();

        // The profit calculation needs to be adjusted for discounts.
        // A simple approach is to subtract the total discount from the calculated gross profit.
        // This is an estimation but is much more accurate than before.

        return $summary;
    }

    /**
     * Get just the net revenue for a given date range.
     * This is more efficient than getSummaryStats if only revenue is needed.
     * @param string $start_date
     * @param string $end_date
     * @return float
     */
    public function getRevenueForPeriod(string $start_date, string $end_date): float
    {
        $end_date_for_query = $end_date . ' 23:59:59';

        $stmt = $this->conn->prepare("
            SELECT COALESCE(SUM(total_amount), 0) as net_revenue
            FROM sales
            WHERE sale_date BETWEEN ? AND ? AND status = 'completed'
        ");
        $stmt->bind_param("ss", $start_date, $end_date_for_query);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        return (float)($result['net_revenue'] ?? 0);
    }

    /**
     * Get data for the sales trend chart.
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function getChartData(string $start_date, string $end_date, bool $is_single_day = false): array
    {
        $end_date_for_query = $end_date . ' 23:59:59';
        $chart_labels = [];
        $chart_values = [];
        $chart_profit_values = [];

        if ($is_single_day) {
            // --- HOURLY DATA FOR A SINGLE DAY ---
            $stmt = $this->conn->prepare("
                SELECT
                    HOUR(s.sale_date) as sale_hour,
                    SUM(s.total_amount) as hourly_gross_sales,
                    SUM((si.price_per_unit * si.quantity) - (p.buy_price * si.quantity)) - SUM(s.discount_amount) as hourly_profit
                FROM sales s
                JOIN sale_items si ON s.id = si.sale_id
                LEFT JOIN products p ON si.product_id = p.id
                WHERE s.sale_date BETWEEN ? AND ? AND s.status = 'completed'
                GROUP BY HOUR(s.sale_date)
                ORDER BY sale_hour ASC
            ");
            $stmt->bind_param("ss", $start_date, $end_date_for_query);
            $stmt->execute();
            $result = $stmt->get_result();
            $hourly_data = [];
            while ($row = $result->fetch_assoc()) {
                $hourly_data[(int)$row['sale_hour']] = $row;
            }
            // Initialize 24 hours with 0 value
            for ($i = 0; $i < 24; $i++) {
                $chart_labels[] = date("g A", strtotime("$i:00"));
                $chart_values[] = $hourly_data[$i]['hourly_gross_sales'] ?? 0;
                $chart_profit_values[] = $hourly_data[$i]['hourly_profit'] ?? 0;
            }
        } else {
            // --- DAILY DATA FOR A DATE RANGE ---
            $stmt = $this->conn->prepare("
                SELECT
                    DATE(s.sale_date) as sale_day,
                    SUM(s.total_amount) as daily_gross_sales,
                    SUM((si.price_per_unit * si.quantity) - (p.buy_price * si.quantity)) - SUM(s.discount_amount) as daily_profit
                FROM sales s
                JOIN sale_items si ON s.id = si.sale_id
                LEFT JOIN products p ON si.product_id = p.id
                WHERE s.sale_date BETWEEN ? AND ? AND s.status = 'completed'
                GROUP BY DATE(s.sale_date)
                ORDER BY sale_day ASC
            ");
        $stmt->bind_param("ss", $start_date, $end_date_for_query);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $chart_labels[] = date("M d", strtotime($row['sale_day']));
            $chart_values[] = $row['daily_gross_sales'];
            $chart_profit_values[] = $row['daily_profit'];
        }
        }

        return ['labels' => $chart_labels, 'revenue' => $chart_values, 'profit' => $chart_profit_values];
    }

    /**
     * Get low stock items based on a threshold.
     * @param int $threshold
     * @return mysqli_result
     */
    public function getLowStockItems(int $threshold): mysqli_result
    {
        $stmt = $this->conn->prepare("
            SELECT id, name, sku, quantity
            FROM products
            WHERE quantity <= ?
            ORDER BY quantity ASC
            LIMIT 5
        ");
        $stmt->bind_param("i", $threshold);
        $stmt->execute();
        return $stmt->get_result();
    }

    /**
     * Get the most recent sales.
     * @param int $limit
     * @return array
     */
    public function getRecentSales(int $limit = 5): array
    {
        $stmt = $this->conn->prepare("
            SELECT 
                s.id, 
                s.sale_date, 
                s.total_amount, 
                COALESCE(c.name, s.walkin_customer_name, 'Walk-in Customer') as customer_name 
            FROM sales s 
            LEFT JOIN customers c ON s.customer_id = c.id 
            WHERE s.status = 'completed'
            ORDER BY s.sale_date DESC
            LIMIT ?
        ");
        $stmt->bind_param("i", $limit);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Get top selling products by quantity in a date range.
     * @param string $start_date
     * @param string $end_date
     * @param int $limit
     * @return array
     */
    public function getTopSellingProducts(string $start_date, string $end_date, int $limit = 5): array
    {
        $end_date_for_query = $end_date . ' 23:59:59';
        $stmt = $this->conn->prepare("
            SELECT 
                p.name, 
                SUM(si.quantity) as total_quantity_sold
            FROM sale_items si
            JOIN sales s ON si.sale_id = s.id
            LEFT JOIN products p ON si.product_id = p.id
            WHERE s.sale_date BETWEEN ? AND ? AND s.status = 'completed'
            GROUP BY si.product_id, p.name
            ORDER BY total_quantity_sold DESC
            LIMIT ?
        ");
        $stmt->bind_param("ssi", $start_date, $end_date_for_query, $limit);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Get top customers by revenue in a date range.
     * @param string $start_date
     * @param string $end_date
     * @param int $limit
     * @return array
     */
    public function getTopCustomers(string $start_date, string $end_date, int $limit = 5): array
    {
        $end_date_for_query = $end_date . ' 23:59:59';
        $stmt = $this->conn->prepare("
            SELECT 
                c.id, 
                c.name, 
                SUM(s.total_amount) as total_spent
            FROM sales s
            LEFT JOIN customers c ON s.customer_id = c.id
            WHERE s.sale_date BETWEEN ? AND ?
            AND s.status = 'completed'
            GROUP BY c.id, c.name
            ORDER BY total_spent DESC
            LIMIT ?
        ");
        $stmt->bind_param("ssi", $start_date, $end_date_for_query, $limit);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Get sales data grouped by category.
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function getSalesByCategory(string $start_date, string $end_date): array
    {
        $end_date_for_query = $end_date . ' 23:59:59';
        $stmt = $this->conn->prepare("
            SELECT 
                cat.name as category_name,
                SUM(si.quantity * si.price_per_unit) as total_revenue
            FROM sale_items si
            JOIN sales s ON si.sale_id = s.id
            LEFT JOIN products p ON si.product_id = p.id
            LEFT JOIN categories cat ON p.category_id = cat.id
            WHERE s.sale_date BETWEEN ? AND ?
            GROUP BY cat.name
            ORDER BY total_revenue DESC
        ");
        $stmt->bind_param("ss", $start_date, $end_date_for_query);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}
?>