<?php

class SaleManager
{
    private $conn;
    private $user_id;
    private $cart_items = [];
    private $customer_id = null;
    private $walkin_customer_name = null;
    private $walkin_customer_phone = null;
    private $walkin_customer_email = null;
    private $discount_amount = 0.0;
    private $discount_type = 'amount';
    private $tax_rate = 0.0;

    public function __construct(mysqli $db_connection, int $user_id)
    {
        $this->conn = $db_connection;
        $this->user_id = $user_id;
    }

    public function setCustomer(?int $customer_id, ?string $name, ?string $phone, ?string $email): void
    {
        if ($customer_id) {
            $this->customer_id = $customer_id;
        } else {
            $this->walkin_customer_name = $name;
            $this->walkin_customer_phone = $phone;
            $this->walkin_customer_email = $email;
        }
    }

    public function setCartItems(array $items): void
    {
        if (empty($items)) {
            throw new Exception("Cart cannot be empty.");
        }
        $this->cart_items = $items;
    }

    public function setDiscount(float $amount, string $type): void
    {
        $this->discount_amount = $amount;
        $this->discount_type = $type;
    }

    public function setTaxRate(float $rate): void
    {
        $this->tax_rate = $rate;
    }

    public function process(): int
    {
        // 1. Calculate totals
        $subtotal = 0;
        foreach ($this->cart_items as $item) {
            $subtotal += $item['price'] * $item['quantity'];
        }

        $final_discount_amount = ($this->discount_type === 'percentage')
            ? ($subtotal * $this->discount_amount) / 100
            : $this->discount_amount;

        $subtotal_after_discount = $subtotal - $final_discount_amount;
        $final_amount = $subtotal_after_discount * (1 + ($this->tax_rate / 100));

        // 2. Use a transaction
        $this->conn->begin_transaction();
        try {
            // 3. Insert into sales table
            $stmt = $this->conn->prepare("INSERT INTO sales (customer_id, user_id, total_amount, discount_amount, discount_type, walkin_customer_name, walkin_customer_phone, walkin_customer_email) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iiddssss", $this->customer_id, $this->user_id, $final_amount, $final_discount_amount, $this->discount_type, $this->walkin_customer_name, $this->walkin_customer_phone, $this->walkin_customer_email);
            $stmt->execute();
            $sale_id = $stmt->insert_id;

            // 4. Insert into sale_items and update product stock
            $stmt_item = $this->conn->prepare("INSERT INTO sale_items (sale_id, product_id, quantity, price_per_unit) VALUES (?, ?, ?, ?)");
            $stmt_update_stock = $this->conn->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");

            foreach ($this->cart_items as $item) {
                $stmt_item->bind_param("iiid", $sale_id, $item['id'], $item['quantity'], $item['price']);
                $stmt_item->execute();

                $stmt_update_stock->bind_param("ii", $item['quantity'], $item['id']);
                $stmt_update_stock->execute();
            }

            $this->conn->commit();
            log_action('Sale Processed', "Sale ID: {$sale_id}, Total: {$final_amount}");
            return $sale_id;

        } catch (mysqli_sql_exception $exception) {
            $this->conn->rollback();
            throw $exception; // Re-throw to be caught by the calling script
        }
    }
}
?>