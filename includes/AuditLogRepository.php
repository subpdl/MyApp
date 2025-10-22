<?php

class AuditLogRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Find all audit log entries with pagination and filtering.
     * @param array $filters
     * @param int $page
     * @param int $limit
     * @return array ['logs' => [], 'total_pages' => 0]
     */
    public function findAllPaginated(array $filters, int $page, int $limit): array
    {
        $offset = ($page - 1) * $limit;
        $base_sql = "FROM audit_log";
        $where_clause = " WHERE 1=1";
        $params = [];
        $types = '';

        if (!empty($filters['user'])) {
            $where_clause .= ' AND username LIKE ?';
            $params[] = "%{$filters['user']}%";
            $types .= 's';
        }
        if (!empty($filters['action'])) {
            $where_clause .= ' AND action = ?';
            $params[] = $filters['action'];
            $types .= 's';
        }
        if (!empty($filters['start_date'])) {
            $where_clause .= ' AND timestamp >= ?';
            $params[] = $filters['start_date'];
            $types .= 's';
        }
        if (!empty($filters['end_date'])) {
            $where_clause .= ' AND timestamp <= ?';
            $params[] = $filters['end_date'] . ' 23:59:59';
            $types .= 's';
        }

        // Get total count for pagination
        $count_sql = "SELECT COUNT(*) as total " . $base_sql . $where_clause;
        $count_stmt = $this->conn->prepare($count_sql);
        if (!empty($params)) $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
        $total_pages = ceil($total_records / $limit);

        // Fetch the data for the current page
        $data_sql = "SELECT * " . $base_sql . $where_clause . " ORDER BY timestamp DESC LIMIT ? OFFSET ?";
        $params[] = $limit; $params[] = $offset; $types .= 'ii';
        $data_stmt = $this->conn->prepare($data_sql);
        if (!empty($params)) $data_stmt->bind_param($types, ...$params);
        $data_stmt->execute();
        
        return ['logs' => $data_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'total_pages' => $total_pages];
    }
}
?>