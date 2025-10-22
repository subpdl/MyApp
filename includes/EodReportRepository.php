<?php

class EodReportRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Get all necessary data for the EOD report for a specific date.
     * @param string $report_date
     * @return array
     */
    public function getReportData(string $report_date): array
    {
        $start_datetime = $report_date . ' 00:00:00';
        $end_datetime = $report_date . ' 23:59:59';

        // 1. Financial Summary
        $summary_stmt = $this->conn->prepare("
            SELECT COALESCE(SUM(total_amount), 0) as gross_sales
            FROM sales
            WHERE sale_date BETWEEN ? AND ? AND status = 'completed'
        ");
        $summary_stmt->bind_param("ss", $start_datetime, $end_datetime);
        $summary_stmt->execute();
        $financial_summary = $summary_stmt->get_result()->fetch_assoc();

        // 2. Sales by User
        $sales_by_user_stmt = $this->conn->prepare("
            SELECT
                u.full_name,
                COUNT(s.id) as sale_count,
                SUM(s.total_amount) as total_revenue
            FROM sales s
            JOIN users u ON s.user_id = u.id
            WHERE s.sale_date BETWEEN ? AND ? AND s.status = 'completed'
            GROUP BY u.id, u.full_name
            ORDER BY total_revenue DESC
        ");
        $sales_by_user_stmt->bind_param("ss", $start_datetime, $end_datetime);
        $sales_by_user_stmt->execute();
        $sales_by_user = $sales_by_user_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        return [
            'gross_sales' => $financial_summary['gross_sales'],
            'total_refunds' => 0, // This concept is removed
            'net_revenue' => $financial_summary['gross_sales'],
            'sales_by_user' => $sales_by_user
        ];
    }
}
?>