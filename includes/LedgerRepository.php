<?php
// /path/to/your/project/computer_shop/includes/LedgerRepository.php
class LedgerRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Get summary statistics for the ledger within a date range.
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function getSummary(string $start_date, string $end_date, ?int $customer_id = null): array
    {
        $end_date_for_query = $end_date . ' 23:59:59';
        $customer_filter_sql = '';
        $customer_params = [];
        $customer_types = '';

        if ($customer_id) {
            $customer_filter_sql = " AND customer_id = ?";
            $customer_params[] = $customer_id;
            $customer_types .= 'i';
        }

        // Correctly calculate total debits (from sales) and credits (from payments)
        $summary_sql = "
            SELECT
                COALESCE(SUM(CASE WHEN entry_type = 'sale' THEN amount ELSE 0 END), 0) as total_debits,
                COALESCE(SUM(CASE WHEN entry_type = 'payment' THEN amount ELSE 0 END), 0) as total_credits
            FROM (
                -- Sales are DEBITS to the customer account
                SELECT 
                    s.customer_id, 
                    s.total_amount as amount, 
                    'sale' as entry_type,
                    s.sale_date as entry_date
                FROM sales s
                WHERE s.status NOT IN ('cancelled', 'cancellation_pending', 'returned', 'exchanged') AND s.sale_date BETWEEN ? AND ?
                
                UNION ALL
                
                -- Payments are CREDITS to the customer account
                SELECT 
                    s.customer_id, 
                    ip.amount as amount, 
                    'payment' as entry_type,
                    ip.payment_date as entry_date
                FROM invoice_payments ip
                JOIN sales s ON ip.sale_id = s.id WHERE s.status NOT IN ('cancelled') AND ip.payment_date BETWEEN ? AND ?
            ) as transactions
            WHERE 1=1
        " . str_replace('customer_id', 'transactions.customer_id', $customer_filter_sql);

        $summary_stmt = $this->conn->prepare($summary_sql);
        $summary_params = array_merge([$start_date, $end_date_for_query, $start_date, $end_date_for_query], $customer_params);
        $summary_stmt->bind_param("ssss" . $customer_types, ...$summary_params);
        $summary_stmt->execute();
        $debit_credit_summary = $summary_stmt->get_result()->fetch_assoc();

        // Get gross profit by calculating from actual costs
        $profit_sql = "
            SELECT COALESCE(SUM((si.price_per_unit * si.quantity) - (p.buy_price * si.quantity)), 0) as gross_profit
            FROM sale_items si
            JOIN sales s ON si.sale_id = s.id
            JOIN products p ON si.product_id = p.id
            WHERE s.sale_date BETWEEN ? AND ? AND s.status = 'completed' -- Profit should respect the date filter and status
            " . str_replace('customer_id', 's.customer_id', $customer_filter_sql) . "
        ";
        $profit_stmt = $this->conn->prepare($profit_sql);
        $profit_params = array_merge([$start_date, $end_date_for_query], $customer_params);
        $profit_stmt->bind_param("ss" . $customer_types, ...$profit_params);
        $profit_stmt->execute();
        $profit_summary = $profit_stmt->get_result()->fetch_assoc();

        // Get expenses summary
        $expenses_stmt = $this->conn->prepare("SELECT COALESCE(SUM(amount), 0) as total_expenses FROM expenses WHERE expense_date BETWEEN ? AND ?");
        $expenses_stmt->bind_param("ss", $start_date, $end_date_for_query);
        $expenses_stmt->execute();
        $expenses_summary = $expenses_stmt->get_result()->fetch_assoc();

        $total_credits = $debit_credit_summary['total_credits'];
        $total_debits = $debit_credit_summary['total_debits'];
        $net_revenue = $total_debits; // For a customer, net revenue is what they've been billed.

        // When viewing the general ledger (no customer), debits should also include expenses.
        if (!$customer_id) {
            $total_debits += $expenses_summary['total_expenses'];
        }

        // Net profit should account for refunds and expenses
        $net_profit = $profit_summary['gross_profit'] - $expenses_summary['total_expenses'];

        return [
            'gross_revenue' => $net_revenue, // Kept for consistency, but total_debits is more accurate here
            'total_refunds' => 0, // No longer tracking refunds this way
            'total_credits' => $total_credits,
            'total_debits' => $total_debits,
            'net_revenue' => $net_revenue,
            'total_expenses' => $expenses_summary['total_expenses'],
            'net_profit' => $net_profit
        ];
    }

    /**
     * Find all transactions and expenses with pagination and filtering.
     * @param array $filters
     * @param int $page
     * @param int $limit
     * @return array
     */
    public function findAllTransactionsAndExpensesPaginated(array $filters, int $page, int $limit): array
    {
        $offset = ($page - 1) * $limit;
        $start_date = $filters['start_date'] . ' 00:00:00';
        $end_date = $filters['end_date'] . ' 23:59:59';
        $customer_id = $filters['customer_id'] ?? null;
        $search_query = $filters['search'] ?? '';

        $search_params = [];
        $search_types = '';
        if (!empty($search_query)) {
            $search_term = "%{$search_query}%";
        }

        $union_sql = "
            (SELECT
                s.sale_date AS entry_date,
                s.customer_id,
                'sale_item' AS entry_type,
                CONCAT(p.name, ' (', si.quantity, ' @ Rs. ', FORMAT(si.price_per_unit, 2), ') from Invoice #', s.id) COLLATE utf8mb4_general_ci AS details,
                0 as credit,
                (si.quantity * si.price_per_unit) AS debit
            FROM
                sale_items si
            JOIN sales s ON si.sale_id = s.id
            JOIN products p ON si.product_id = p.id
            WHERE s.sale_date BETWEEN ? AND ? AND s.status NOT IN('cancelled', 'cancellation_pending', 'returned', 'exchanged')
            )
            UNION ALL
            (SELECT
                ip.payment_date as entry_date,
                s.customer_id, 
                'payment' as entry_type,
                CONCAT('Payment for Invoice #', s.id) COLLATE utf8mb4_general_ci as details,
                ip.amount as credit,
                0 as debit
            FROM invoice_payments ip
            JOIN sales s ON ip.sale_id = s.id 
            WHERE s.status NOT IN ('cancelled') AND ip.payment_date BETWEEN ? AND ?
            )
        ";
        
        // Only include general expenses if we are not filtering by customer
        if (!$customer_id) {
            $union_sql .= "
                UNION ALL 
                (SELECT
                    CONCAT(e.expense_date, ' 00:00:00') as entry_date,
                    NULL as customer_id,
                    'expense' as entry_type,
                    e.description COLLATE utf8mb4_general_ci as details,
                    0 as credit, 
                    e.amount as debit
                FROM expenses e
                WHERE e.expense_date BETWEEN ? AND ?
                )
            ";

        }

        $final_sql = "SELECT * FROM ({$union_sql}) as combined_data"; // Base query

        // Build WHERE clauses for filtering
        $where_clauses = " WHERE 1=1";
        
        if ($customer_id) {
            $where_clauses .= " AND customer_id = ?";
        }

        // The main query now has a surrounding SELECT
        $final_sql = "SELECT * FROM ({$union_sql}) as combined_data {$where_clauses}";

        // Get the parameters for the UNION part
        $union_params = $this->getParamsForUnion($start_date, $end_date, !$customer_id, $customer_id);
        $union_types = str_repeat('s', count($union_params));

        $all_params = $union_params;
        $types = $union_types;
        if ($customer_id) {
            $all_params[] = $customer_id;
            $types .= 'i';
        }

        if (!empty($search_query)) {
            $lower_search_query = strtolower($search_query);
            if (in_array($lower_search_query, ['sale', 'payment', 'expense', 'credit_note'])) {
                $where_clauses .= " AND entry_type = ?";
                $search_params[] = $lower_search_query;
            } else {
                $where_clauses .= " AND details LIKE ?";
                $search_params[] = $search_term;
            }
            $search_types .= 's';
        }
        $all_params = array_merge($all_params, $search_params);

        // Get total count for pagination
        $count_sql = "SELECT COUNT(*) as total FROM ({$union_sql}) as combined_data {$where_clauses}";
        $count_stmt = $this->conn->prepare($count_sql);
        
        $count_stmt->bind_param($types . $search_types, ...$all_params);
        $count_stmt->execute();
        $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
        $total_pages = ceil($total_records / $limit);

        // Fetch the data for the current page
        $data_sql = "SELECT * FROM ({$union_sql}) as combined_data {$where_clauses} ORDER BY entry_date ASC LIMIT ? OFFSET ?";
        $data_params = $all_params; // Use the same params as the count query
        $data_params[] = $limit;
        $data_params[] = $offset;
        $data_stmt = $this->conn->prepare($data_sql);
        $data_stmt->bind_param($types . $search_types . "ii", ...$data_params);
        $data_stmt->execute();
        $items = $data_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        return [
            'items' => $items,
            'total_pages' => $total_pages
        ];
    }

    private function getParamsForUnion($start_date, $end_date, $include_expenses, ?int $customer_id): array
    {
        // Parameters for: sales, payments
        $params = [$start_date, $end_date, $start_date, $end_date];

        if ($include_expenses) {
            $params = array_merge($params, [$start_date, $end_date]);
        }
        return $params;
    }

    /**
     * Get a summary of balances for all customers.
     * @return array
     */
    public function getCustomerBalances(): array
    {
        $sql = "
            SELECT
                c.id,
                c.name,
                c.email,
                c.phone,
                COALESCE(SUM(CASE WHEN t.entry_type = 'sale' THEN t.debit ELSE 0 END), 0) as total_billed,
                COALESCE(SUM(CASE WHEN t.entry_type = 'payment' THEN t.credit ELSE 0 END), 0) as total_paid,
                (COALESCE(SUM(CASE WHEN t.entry_type = 'sale' THEN t.debit ELSE 0 END), 0) - COALESCE(SUM(CASE WHEN t.entry_type = 'payment' THEN t.credit ELSE 0 END), 0)) as balance
            FROM
                customers c
            LEFT JOIN (
                SELECT customer_id, total_amount as debit, 0 as credit, 'sale' as entry_type FROM sales WHERE status != 'cancelled' AND customer_id IS NOT NULL
                UNION ALL
                SELECT s.customer_id, 0 as debit, ip.amount as credit, 'payment' as entry_type FROM invoice_payments ip JOIN sales s ON ip.sale_id = s.id WHERE s.status != 'cancelled' AND s.customer_id IS NOT NULL
            ) as t ON c.id = t.customer_id
            GROUP BY
                c.id, c.name, c.email, c.phone
            ORDER BY
                balance DESC, c.name ASC
        ";
        $result = $this->conn->query($sql);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

}

?>