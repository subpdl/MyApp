<?php

require_once 'Customer.php';

class CustomerRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Find a single customer by their ID.
     * @param int $id
     * @return Customer|null
     */
    public function find(int $id): ?Customer
    {
        $stmt = $this->conn->prepare("SELECT * FROM customers WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            return $this->hydrate($row);
        }
        return null;
    }

    /**
     * Save a customer (create new or update existing).
     * @param Customer $customer
     * @return bool
     */
    public function save(Customer &$customer): bool
    {
        if ($customer->id) {
            // Update
            $stmt = $this->conn->prepare("UPDATE customers SET name = ?, email = ?, phone = ?, address = ? WHERE id = ?");
            $stmt->bind_param("ssssi", $customer->name, $customer->email, $customer->phone, $customer->address, $customer->id);
        } else {
            // Create
            $stmt = $this->conn->prepare("INSERT INTO customers (name, email, phone, address) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $customer->name, $customer->email, $customer->phone, $customer->address);
        }

        $success = $stmt->execute();
        if ($success && !$customer->id) {
            $customer->id = $this->conn->insert_id;
        }
        return $success;
    }

    /**
     * Delete a customer by their ID.
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        $stmt = $this->conn->prepare("DELETE FROM customers WHERE id = ?");
        $stmt->bind_param("i", $id);
        return $stmt->execute();
    }

    /**
     * Helper method to create a Customer object from a database row.
     * @param array $row
     * @return Customer
     */
    private function hydrate(array $row): Customer
    {
        $customer = new Customer();
        $customer->id = $row['id'];
        $customer->name = $row['name'];
        $customer->email = $row['email'];
        $customer->phone = $row['phone'];
        $customer->address = $row['address'];
        return $customer;
    }
}

?>