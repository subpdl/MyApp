<?php

class ExpenseRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Get a list of predefined expense categories.
     * In a real-world app, this might come from a database table.
     * @return array
     */
    public function getExpenseCategories(): array
    {
        return [
            'Rent',
            'Salary',
            'Utilities', // (Electricity, Water, Internet)
            'Travel',
            'Food & Refreshments',
            'Delivery & Shipping',
            'Marketing & Advertising',
            'Office Supplies',
            'Maintenance & Repairs',
            'Miscellaneous'
        ];
    }

    /**
     * Create a new expense record.
     * @param string $date
     * @param string $category
     * @param float $amount
     * @param string|null $description
     * @param int $user_id
     * @return bool
     */
    public function create(string $date, string $category, float $amount, ?string $description, int $user_id): bool
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO expenses (expense_date, category, amount, description, user_id) VALUES (?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("ssdsi", $date, $category, $amount, $description, $user_id);
        return $stmt->execute();
    }

    /**
     * Find a single expense by its ID.
     * @param int $id
     * @return array|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->conn->prepare("SELECT * FROM expenses WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }

    /**
     * Update an existing expense record.
     * @param int $id
     * @param string $date
     * @param string $category
     * @param float $amount
     * @param string|null $description
     * @return bool
     */
    public function update(int $id, string $date, string $category, float $amount, ?string $description): bool
    {
        $stmt = $this->conn->prepare("UPDATE expenses SET expense_date = ?, category = ?, amount = ?, description = ? WHERE id = ?");
        $stmt->bind_param("ssdsi", $date, $category, $amount, $description, $id);
        return $stmt->execute();
    }

    /**
     * Request an edit for an existing expense.
     * @param int $id
     * @param string $edit_data JSON string of new data
     * @param string $remarks
     * @return bool
     */
    public function requestEdit(int $id, string $edit_data, string $remarks): bool
    {
        $stmt = $this->conn->prepare("UPDATE expenses SET status = 'edit_pending', edit_data = ?, request_remarks = ? WHERE id = ? AND status = 'approved'");
        $stmt->bind_param("ssi", $edit_data, $remarks, $id);
        return $stmt->execute();
    }

    /**
     * Request deletion for an existing expense.
     * @param int $id
     * @param string $remarks
     * @return bool
     */
    public function requestDelete(int $id, string $remarks): bool
    {
        $stmt = $this->conn->prepare("UPDATE expenses SET status = 'delete_pending', request_remarks = ? WHERE id = ? AND status = 'approved'");
        $stmt->bind_param("si", $remarks, $id);
        return $stmt->execute();
    }

    /**
     * Delete an expense record by its ID.
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        // Soft delete by changing status to 'deleted'
        $status = 'deleted';
        $stmt = $this->conn->prepare("UPDATE expenses SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $id);
        return $stmt->execute();
    }

    /**
     * Find all expenses with pagination and filtering.
     * @param array $filters
     * @param int $page
     * @param int $limit
     * @return array
     */
    public function findAllPaginated(array $filters, int $page, int $limit): array
    {
        $offset = ($page - 1) * $limit;
        $base_sql = "FROM expenses e JOIN users u ON e.user_id = u.id";
        $where_clause = " WHERE 1=1";
        $params = [];
        $types = '';

        if (!empty($filters['start_date'])) {
            $where_clause .= " AND e.expense_date >= ?";
            $params[] = $filters['start_date'];
            $types .= 's';
        }
        if (!empty($filters['end_date'])) {
            $where_clause .= " AND e.expense_date <= ?";
            $params[] = $filters['end_date'];
            $types .= 's';
        }
        if (!empty($filters['category'])) {
            $where_clause .= " AND e.category = ?";
            $params[] = $filters['category'];
            $types .= 's';
        }
        if (!empty($filters['status'])) {
            $where_clause .= " AND e.status = ? ";
            $params[] = $filters['status'];
            $types .= 's';
        }

        // Get total count for pagination
        $count_sql = "SELECT COUNT(e.id) as total " . $base_sql . $where_clause;
        $count_stmt = $this->conn->prepare($count_sql);
        if (!empty($params)) {
            $count_stmt->bind_param($types, ...$params);
        }
        $count_stmt->execute();
        $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
        $total_pages = ceil($total_records / $limit);

        // Fetch the data for the current page
        $data_sql = "SELECT e.*, u.full_name as user_name " . $base_sql . $where_clause . " ORDER BY e.expense_date DESC, e.id DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        $types .= 'ii';

        $data_stmt = $this->conn->prepare($data_sql);
        if (!empty($params)) {
            $data_stmt->bind_param($types, ...$params);
        }
        $data_stmt->execute();
        $expenses = $data_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        return [
            'expenses' => $expenses,
            'total_pages' => $total_pages
        ];
    }
}
?>