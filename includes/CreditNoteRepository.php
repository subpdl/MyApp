<?php

require_once 'includes/DateConverter.php';
class CreditNoteRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Find a single credit note by its ID.
     * @param int $id
     * @return array|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->conn->prepare("
            SELECT
                cn.id, cn.created_at, cn.total_refund_amount, cn.reason, cn.remarks, cn.original_sale_id, cn.status,
                COALESCE(c.name, 'Walk-in Customer') as customer_name, c.email, c.phone,
                u.full_name as user_name
            FROM credit_notes cn
            LEFT JOIN customers c ON cn.customer_id = c.id
            JOIN users u ON cn.user_id = u.id
            WHERE cn.id = ?
        ");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }

    /**
     * Find all items associated with a credit note.
     * @param int $credit_note_id
     * @return array
     */
    public function findItemsForCreditNote(int $credit_note_id): array
    {
        $stmt = $this->conn->prepare("
            SELECT p.name, cni.quantity, cni.price_per_unit, cni.return_type
            FROM credit_note_items cni
            JOIN products p ON cni.product_id = p.id
            WHERE cni.credit_note_id = ?
        ");
        $stmt->bind_param("i", $credit_note_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Find all credit notes with a specific status, without pagination.
     * @param string $status
     * @return array
     */
    public function findAllWithStatus(string $status): array
    {
        $sql = "
            SELECT 
                cn.id, cn.original_sale_id, cn.created_at, cn.total_refund_amount, cn.status,
                COALESCE(c.name, 'Walk-in Customer') as customer_name
            FROM credit_notes cn
            LEFT JOIN customers c ON cn.customer_id = c.id
            WHERE cn.status = ?
            ORDER BY cn.created_at DESC
        ";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("s", $status);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Find all credit notes with pagination and filtering.
     * @param array $filters
     * @param int $page
     * @param int $limit
     * @return array ['credit_notes' => [], 'total_pages' => 0]
     */
    public function findAllPaginated(array $filters, int $page, int $limit): array
    {
        $offset = ($page - 1) * $limit;
        $base_sql = "FROM credit_notes cn LEFT JOIN customers c ON cn.customer_id = c.id JOIN users u ON cn.user_id = u.id";
        $where_clause = " WHERE 1=1";
        $params = [];
        $types = '';

        if (!empty($filters['start_date'])) {
            $where_clause .= " AND cn.created_at >= ?";
            $params[] = $filters['start_date'];
            $types .= "s";
        }
        if (!empty($filters['end_date'])) {
            $where_clause .= " AND cn.created_at <= ?";
            $params[] = $filters['end_date'] . ' 23:59:59';
            $types .= "s";
        }
        if (!empty($filters['status']) && in_array($filters['status'], ['pending', 'approved', 'rejected'])) {
            $where_clause .= " AND cn.status = ?";
            $params[] = $filters['status'];
            $types .= "s";
        }

        // Get total count for pagination
        $count_sql = "SELECT COUNT(cn.id) as total " . $base_sql . $where_clause;
        $count_stmt = $this->conn->prepare($count_sql);
        if (!empty($params)) $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
        $total_pages = ceil($total_records / $limit);

        // Fetch the data for the current page
        $data_sql = "SELECT cn.id, cn.original_sale_id, cn.created_at, cn.total_refund_amount, cn.reason, cn.remarks, cn.status, COALESCE(c.name, 'Walk-in Customer') as customer_name, u.full_name as user_name " . $base_sql . $where_clause . " ORDER BY cn.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit; $params[] = $offset; $types .= 'ii';
        $data_stmt = $this->conn->prepare($data_sql);
        if (!empty($params)) $data_stmt->bind_param($types, ...$params);
        $data_stmt->execute();
        
        return ['credit_notes' => $data_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'total_pages' => $total_pages];
    }
}
?>