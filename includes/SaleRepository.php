<?php

class SaleRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Find a single sale by its ID.
     * @param int $id
     * @return array|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->conn->prepare("
            SELECT s.id, s.sale_date, s.total_amount, s.discount_amount, s.discount_type, c.name as customer_name, c.email, c.phone, u.full_name as user_name, s.walkin_customer_name, s.walkin_customer_phone, s.walkin_customer_email
            FROM sales s
            LEFT JOIN customers c ON s.customer_id = c.id
            JOIN users u ON s.user_id = u.id
            WHERE s.id = ?
        ");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }

    /**
     * Find items for a given sale ID.
     * @param int $sale_id
     * @return array
     */
    public function findItemsForSale(int $sale_id): array
    {
        $items = [];
        $stmt = $this->conn->prepare("
            SELECT si.product_id, p.name, p.sku, p.is_vat_exempt, si.quantity, si.price_per_unit
            FROM sale_items si
            JOIN products p ON si.product_id = p.id
            WHERE si.sale_id = ?
        ");
        $stmt->bind_param("i", $sale_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $items[] = $row;
        }
        return $items;
    }

    /**
     * Find all sales with pagination and filtering.
     * @param array $filters
     * @param int $page
     * @param int $limit
     * @return array ['sales' => [], 'total_pages' => 0]
     */
    public function findAllPaginated(array $filters, int $page, int $limit): array
    {
        $offset = ($page - 1) * $limit;
        $base_sql = "FROM sales s LEFT JOIN customers c ON s.customer_id = c.id JOIN users u ON s.user_id = u.id";
        $where_clause = " WHERE 1=1";
        $params = [];
        $types = '';

        if (!empty($filters['start_date'])) {
            $where_clause .= " AND s.sale_date >= ?";
            $params[] = $filters['start_date'];
            $types .= "s";
        }
        if (!empty($filters['end_date'])) {
            $where_clause .= " AND s.sale_date <= ?";
            $params[] = $filters['end_date'] . ' 23:59:59';
            $types .= "s";
        }

        // Get total count for pagination
        $count_sql = "SELECT COUNT(s.id) as total " . $base_sql . $where_clause;
        $count_stmt = $this->conn->prepare($count_sql);
        if (!empty($params)) $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
        $total_pages = ceil($total_records / $limit);

        // Fetch the data for the current page
        $data_sql = "SELECT s.id, s.invoice_number, s.sale_date, s.total_amount, s.status, s.payment_status, s.cancellation_remarks, s.amended_from_sale_id, s.amended_to_sale_id, COALESCE(c.name, s.walkin_customer_name, 'Walk-in Customer') as customer_name, u.full_name as user_name " . $base_sql . $where_clause . " ORDER BY s.sale_date DESC LIMIT ? OFFSET ?";
        
        $data_params = $params; // Copy params from count query
        $data_types = $types;   // Copy types from count query
        $data_params[] = $limit; $data_params[] = $offset; $data_types .= 'ii';

        $data_stmt = $this->conn->prepare($data_sql);
        if (!empty($data_params)) $data_stmt->bind_param($data_types, ...$data_params);
        $data_stmt->execute();
        
        return ['sales' => $data_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'total_pages' => $total_pages];
    }
}

?>