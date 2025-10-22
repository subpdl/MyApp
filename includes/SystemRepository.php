<?php

class SystemRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Verify the admin's password.
     * @param int $admin_id
     * @param string $password
     * @return bool
     */
    public function verifyAdminPassword(int $admin_id, string $password): bool
    {
        $stmt = $this->conn->prepare("SELECT password FROM users WHERE id = ? AND role = 'admin'");
        $stmt->bind_param("i", $admin_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            return password_verify($password, $user['password']);
        }
        return false;
    }

    /**
     * Truncate all transactional data tables.
     */
    public function resetSystem(): void
    {
        $tables_to_truncate = [
            'invoice_payments', 'sale_items', 'sales', 'expenses', 'audit_log', 
            'products', 'categories', 'brands'
        ];
        $this->truncateTables($tables_to_truncate);
    }

    /**
     * Seed the database with demo inventory data.
     */
    public function seedDemoData(): void
    {
        $data_path = __DIR__ . '/data/';
        $required_files = ['customers.csv', 'brands.csv', 'categories.csv', 'products.csv'];

        foreach ($required_files as $file) {
            if (!file_exists($data_path . $file)) {
                throw new Exception("Required data file not found: {$file}");
            }
        }

        $this->conn->begin_transaction();
        try {
            // 1. Clear relevant tables first (add customers to the list)
            $this->truncateTables(['products', 'categories', 'brands', 'customers']);

            // 2. Insert Demo Customers
            $customer_stmt = $this->conn->prepare("INSERT INTO customers (name, phone, email) VALUES (?, ?, ?)");
            if (($handle = fopen($data_path . 'customers.csv', "r")) !== FALSE) {
                fgetcsv($handle); // Skip header row
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    $customer_stmt->bind_param("sss", $data[0], $data[1], $data[2]);
                    $customer_stmt->execute();
                }
                fclose($handle);
            }

            // 3. Insert Demo Brands
            $brand_ids = [];
            $brand_stmt = $this->conn->prepare("INSERT INTO brands (name) VALUES (?)");
            if (($handle = fopen($data_path . 'brands.csv', "r")) !== FALSE) {
                fgetcsv($handle); // Skip header row
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    $brand_name = $data[0];
                    $brand_stmt->bind_param("s", $brand_name);
                    $brand_stmt->execute();
                    $brand_ids[$brand_name] = $brand_stmt->insert_id;
                }
                fclose($handle);
            }

            // 4. Insert Demo Categories
            $category_ids = [];
            $cat_stmt = $this->conn->prepare("INSERT INTO categories (name, default_margin_percent) VALUES (?, ?)");
            if (($handle = fopen($data_path . 'categories.csv', "r")) !== FALSE) {
                fgetcsv($handle); // Skip header row
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    $cat_name = $data[0];
                    $margin = !empty($data[1]) ? (float)$data[1] : null;
                    $cat_stmt->bind_param("sd", $cat_name, $margin);
                    $cat_stmt->execute();
                    $category_ids[$cat_name] = $cat_stmt->insert_id;
                }
                fclose($handle);
            }

            // 5. Insert Demo Products from CSV
            $prod_stmt = $this->conn->prepare("INSERT INTO products (name, sku, quantity, buy_price, sell_price, category_id, brand_id, specifications, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW() - INTERVAL FLOOR(RAND() * 365) DAY)");
            if (($handle = fopen($data_path . 'products.csv', "r")) !== FALSE) {
                fgetcsv($handle); // Skip header row
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    $name = $data[0];
                    $sku = $data[1];
                    $quantity = (int)$data[2];
                    $buy_price = (float)$data[3];
                    $sell_price = (float)$data[4];
                    $category_name = $data[5];
                    $brand_name = $data[6];
                    $specifications = $data[7];

                    $category_id = $category_ids[$category_name] ?? null;
                    $brand_id = $brand_ids[$brand_name] ?? null;

                    if ($category_id && $brand_id) {
                        $prod_stmt->bind_param("ssiddiis", $name, $sku, $quantity, $buy_price, $sell_price, $category_id, $brand_id, $specifications);
                        $prod_stmt->execute();
                    }
                }
                fclose($handle);
            }

            $this->conn->commit();
        } catch (Exception $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Helper to truncate a list of tables.
     * @param array $tables
     */
    private function truncateTables(array $tables): void
    {   
        $this->conn->query("SET FOREIGN_KEY_CHECKS=0;");
        foreach ($tables as $table) {
            $this->conn->query("TRUNCATE TABLE `{$table}`");
        }
        $this->conn->query("SET FOREIGN_KEY_CHECKS=1;");
    }
}
?>