<?php

class PaymentRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    public function findUnpaidInvoices(array $filters, int $page, int $limit): array
    {
        $offset = ($page - 1) * $limit;
        // MODIFIED: Include invoices that are unpaid/partial, but exclude those that are fully cancelled or pending cancellation.
        // This allows receiving payments for invoices that might be part of an exchange chain but still have a balance.
        $where_clauses = ["s.payment_status IN ('unpaid', 'partial')", "s.status NOT IN ('cancelled', 'cancellation_pending')"];

        $params = [];
        $types = '';

        if (!empty($filters['search'])) {
            $where_clauses[] = "(s.invoice_number LIKE ? OR COALESCE(c.name, s.walkin_customer_name) LIKE ?)";
            $search_term = "%{$filters['search']}%";
            $params[] = $search_term;
            $params[] = $search_term;
            $types .= 'ss';
        }
        if ($filters['customer_id'] > 0) {
            $where_clauses[] = "s.customer_id = ?";
            $params[] = $filters['customer_id'];
            $types .= 'i';
        }

        $where_sql = "WHERE " . implode(' AND ', $where_clauses);

        // Get total count
        $count_sql = "SELECT COUNT(s.id) as total FROM sales s LEFT JOIN customers c ON s.customer_id = c.id $where_sql";
        $count_stmt = $this->conn->prepare($count_sql);
        if (!empty($params)) {
            $count_stmt->bind_param($types, ...$params);
        }
        $count_stmt->execute();
        $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
        $total_pages = ceil($total_records / $limit);

        // Get invoice data
        $sql = "
            SELECT 
                s.id, s.invoice_number, s.sale_date, s.total_amount, s.payment_status,
                COALESCE(c.name, s.walkin_customer_name) as customer_name,
                COALESCE((SELECT SUM(amount) FROM invoice_payments WHERE sale_id = s.id), 0) as amount_paid,
                (s.total_amount - COALESCE((SELECT SUM(amount) FROM invoice_payments WHERE sale_id = s.id), 0.00)) as amount_due
            FROM sales s
            LEFT JOIN customers c ON s.customer_id = c.id
            $where_sql
            ORDER BY s.sale_date DESC
            LIMIT ? OFFSET ?
        ";
        $params[] = $limit;
        $params[] = $offset;
        $types .= 'ii';

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        return ['invoices' => $invoices, 'total_pages' => $total_pages];
    }

    public function receivePayment(int $sale_id, float $amount, string $datetime, string $method, int $user_id, ?string $notes): bool
    {
        $this->conn->begin_transaction();
        try {
            // 1. Record the payment
            $stmt = $this->conn->prepare("INSERT INTO invoice_payments (sale_id, payment_date, amount, payment_method, user_id, notes) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isdsis", $sale_id, $datetime, $amount, $method, $user_id, $notes);
            $stmt->execute();

            // 2. Update the payment status on the main sale record
            $status_stmt = $this->conn->prepare("
                UPDATE sales SET payment_status = 
                    CASE 
                        WHEN (total_amount - (SELECT SUM(amount) FROM invoice_payments WHERE sale_id = ?)) <= 0.01 THEN 'paid'
                        ELSE 'partial'
                    END
                WHERE id = ?
            ");
            $status_stmt->bind_param("ii", $sale_id, $sale_id);
            $status_stmt->execute();

            // 3. Log the action
            log_action('Payment Received', "Received Rs.{$amount} for Invoice #{$sale_id}");

            $this->conn->commit();
            return true;
        } catch (Exception $e) {
            $this->conn->rollback();
            // Optionally log the detailed error: error_log($e->getMessage());
            throw new Exception("Failed to record payment.");
        }
    }
}