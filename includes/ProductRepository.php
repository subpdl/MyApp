<?php

require_once 'Product.php';

class ProductRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Find a single product by its ID.
     * @param int $id
     * @return Product|null
     */
    public function find(int $id): ?Product
    {
        $stmt = $this->conn->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            return $this->hydrate($row);
        }
        return null;
    }

    /**
     * Save a product (either create new or update existing).
     * @param Product $product
     * @return bool
     */
    public function save(Product &$product): bool
    {
        if ($product->id) {
            // Update existing product
            $sql = "UPDATE products SET name = ?, sku = ?, quantity = ?, buy_price = ?, sell_price = ?, category_id = ?, brand_id = ?, specifications = ?, is_vat_exempt = ? WHERE id = ?";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param("ssiddiisii",
                $product->name, $product->sku, $product->quantity, $product->buy_price, $product->sell_price,
                $product->category_id, $product->brand_id, $product->specifications, $product->is_vat_exempt, $product->id
            );
        } else {
            // Create new product
            $sql = "INSERT INTO products (name, sku, quantity, buy_price, sell_price, category_id, brand_id, specifications, is_vat_exempt, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param("ssiddiiisi",
                $product->name, $product->sku, $product->quantity, $product->buy_price, $product->sell_price,
                $product->category_id, $product->brand_id, $product->specifications, $product->is_vat_exempt
            );
        }

        $success = $stmt->execute();
        if ($success && !$product->id) {
            $product->id = $this->conn->insert_id;
        }
        return $success;
    }

    /**
     * Delete a product by its ID.
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        $stmt = $this->conn->prepare("DELETE FROM products WHERE id = ?");
        $stmt->bind_param("i", $id);
        return $stmt->execute();
    }

    /**
     * Find all products for the sales page with pagination and filtering.
     * @param array $filters
     * @param int $page
     * @param int $limit
     * @return array
     */
    public function findAllForSalePaginated(array $filters, int $page, int $limit): array
    {
        $offset = ($page - 1) * $limit;
        $base_sql = "FROM products p LEFT JOIN categories c ON p.category_id = c.id LEFT JOIN brands b ON p.brand_id = b.id";
        $where_clause = " WHERE 1=1";
        $params = [];
        $types = '';

        if (!empty($filters['search'])) {
            $where_clause .= " AND (p.name LIKE ? OR p.sku LIKE ?)";
            $search_term = "%{$filters['search']}%";
            $params[] = $search_term;
            $params[] = $search_term;
            $types .= 'ss';
        }

        if (!empty($filters['category_id'])) {
            $where_clause .= " AND p.category_id = ?";
            $params[] = $filters['category_id'];
            $types .= 'i';
        }

        if (!empty($filters['brand_id'])) {
            $where_clause .= " AND p.brand_id = ?";
            $params[] = $filters['brand_id'];
            $types .= 'i';
        }

        // Get total count for pagination
        $count_sql = "SELECT COUNT(p.id) as total " . $base_sql . $where_clause;
        $count_stmt = $this->conn->prepare($count_sql);
        if (!empty($params)) $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
        $total_pages = ceil($total_records / $limit);

        // Fetch the data for the current page
        $data_sql = "SELECT p.id, p.name, p.sku, p.sell_price, p.buy_price, p.quantity, p.specifications, p.is_vat_exempt, c.name as category_name, b.name as brand_name " . $base_sql . $where_clause . " ORDER BY p.name ASC LIMIT ? OFFSET ?";
        $params[] = $limit; $params[] = $offset; $types .= 'ii';
        $data_stmt = $this->conn->prepare($data_sql);
        if (!empty($params)) $data_stmt->bind_param($types, ...$params);
        $data_stmt->execute();

        return ['products' => $data_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'total_pages' => $total_pages];
    }

    /**
     * Fetch all faulty products.
     * @return array
     */
    public function findFaulty(): array
    {
        $faulty_products = [];
        $result = $this->conn->query("SELECT id, name, sku, faulty_quantity FROM products WHERE faulty_quantity > 0 ORDER BY name ASC");
        while ($row = $result->fetch_assoc()) {
            $faulty_products[] = $row; // For now, returning as array for simple display
        }
        return $faulty_products;
    }

    /**
     * Add stock to a product and optionally update its buy price.
     * @param int $product_id
     * @param int $quantity_to_add
     * @param float|null $new_buy_price
     * @return bool
     */
    public function restock(int $product_id, int $quantity_to_add, ?float $new_buy_price): bool
    {
        if ($new_buy_price !== null && $new_buy_price >= 0) {
            // Update both quantity and buy price
            $stmt = $this->conn->prepare("UPDATE products SET quantity = quantity + ?, buy_price = ? WHERE id = ?");
            $stmt->bind_param("idi", $quantity_to_add, $new_buy_price, $product_id);
        } else {
            // Update only quantity
            $stmt = $this->conn->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
            $stmt->bind_param("ii", $quantity_to_add, $product_id);
        }

        if ($stmt->execute()) {
            log_action('Product Restocked', "Product ID: {$product_id}, Quantity Added: {$quantity_to_add}");
            return true;
        }

        return false;
    }

    /**
     * Create a change request for an inventory item.
     * @param string $request_type e.g., 'edit_product', 'delete_product'
     * @param int|null $target_id The ID of the item to be changed.
     * @param string|null $request_data JSON encoded data for the change.
     * @param int $user_id The ID of the user requesting the change.
     * @param string $remarks Reason for the change.
     * @return bool
     */
    public function requestChange(string $request_type, ?int $target_id, ?string $request_data, int $user_id, string $remarks): bool
    {
        $stmt = $this->conn->prepare("INSERT INTO change_requests (request_type, target_id, request_data, requested_by_id, remarks, requested_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("sisis", $request_type, $target_id, $request_data, $user_id, $remarks);
        return $stmt->execute();
    }

    /**
     * Helper method to create a Product object from a database row.
     * @param array $row
     * @return Product
     */
    private function hydrate(array $row): Product
    {
        $product = new Product();
        $product->id = $row['id'];
        $product->name = $row['name'];
        $product->sku = $row['sku'];
        $product->quantity = $row['quantity'];
        $product->faulty_quantity = $row['faulty_quantity'];
        $product->buy_price = $row['buy_price'];
        $product->sell_price = $row['sell_price'];
        $product->category_id = $row['category_id'];
        $product->brand_id = $row['brand_id'];
        $product->specifications = $row['specifications'];
        $product->is_vat_exempt = $row['is_vat_exempt'];
        return $product;
    }
}

?>