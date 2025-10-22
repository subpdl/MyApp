<?php
include 'includes/header.php';
require_once 'includes/ProductRepository.php';

$toast_message = null;
$productRepo = new ProductRepository($conn);

// Handle product deletion
if (isset($_GET['delete'])) {
    // Direct deletion is no longer supported from this page.
    // All deletions must go through the approval request modal.
    $toast_message = ['message' => 'Direct deletion is not permitted. Please use the delete request button.', 'error' => true];
    // Redirect to prevent confusion with the URL parameter.
    header('Location: inventory.php');
    exit;
}

// --- Searching, Filtering, and Fetching Products ---
$search_query = isset($_GET['search']) ? $_GET['search'] : '';
$category_id = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
$brand_id = isset($_GET['brand_id']) ? (int)$_GET['brand_id'] : 0;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = $APP_SETTINGS['pagination_limit'] ?? 20; // Products per page
$offset = ($page - 1) * $limit;

$base_sql = "FROM products p LEFT JOIN categories c ON p.category_id = c.id LEFT JOIN brands b ON p.brand_id = b.id";
$where_clause = " WHERE 1=1";
$params = [];
$types = '';

if (!empty($search_query)) {
    $where_clause .= " AND (p.name LIKE ? OR p.sku LIKE ?)";
    $search_term = "%{$search_query}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= 'ss';
}

if ($category_id > 0) {
    $where_clause .= " AND p.category_id = ?";
    $params[] = $category_id;
    $types .= 'i';
}
if ($brand_id > 0) {
    $where_clause .= " AND p.brand_id = ?";
    $params[] = $brand_id;
    $types .= 'i';
}


// --- Fetch Inventory Summary Stats (for Admin) ---
$total_inventory_cost = 0;
$potential_revenue = 0;
if ($_SESSION['role'] === 'admin') {
    $summary_sql = "SELECT SUM(quantity * buy_price) as total_cost, SUM(quantity * sell_price) as potential_revenue FROM products";
    $summary_result = $conn->query($summary_sql)->fetch_assoc();
    $total_inventory_cost = $summary_result['total_cost'] ?? 0;
    $potential_revenue = $summary_result['potential_revenue'] ?? 0;
}

// --- Get total count for pagination ---
$count_sql = "SELECT COUNT(p.id) as total " . $base_sql . $where_clause;
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_records = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_records / $limit);
$count_stmt->close();

// --- Fetch Products for the current page ---
$sql = "SELECT p.id, p.name, p.sku, p.quantity, p.buy_price, p.sell_price, p.specifications, p.is_vat_exempt, c.name as category_name, b.name as brand_name " . $base_sql . $where_clause . " ORDER BY p.name ASC LIMIT ? OFFSET ?";

// Add limit and offset to params
$params[] = $limit;
$params[] = $offset;
$types .= 'ii';

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$products_result = $stmt->get_result();

// Fetch all categories and brands for filter dropdowns
$categories = $conn->query("SELECT id, name FROM categories ORDER BY name ASC");
$brands = $conn->query("SELECT id, name FROM brands ORDER BY name ASC");

// --- Fetch Faulty Stock ---
$faulty_stock_result = $productRepo->findFaulty();

?> 

<div class="card">
    <h2>Inventory Management</h2>
    <?php include 'includes/inventory_nav.php'; ?>
    <?php if ($_SESSION['role'] === 'admin'): ?>
    <div class="stats-container" style="grid-template-columns: 1fr;">
        <div class="stat-card"><h3 style="margin-bottom: 5px;">Total Inventory Value (Cost)</h3><p>Rs. <?php echo number_format($total_inventory_cost, 2); ?></p></div>
    </div>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Filter & Search</h2>
    <form action="inventory.php" method="get" class="form-grid" style="align-items: end; margin-bottom: 20px;">
        <div class="form-group">
            <label for="search">Search by Product Name or SKU</label>
            <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search_query); ?>">
        </div>
        <div class="form-group">
            <label for="category_id">Category</label>
            <select id="category_id" name="category_id">
                <option value="">All Categories</option>
                <?php mysqli_data_seek($categories, 0); ?>
                <?php while($cat = $categories->fetch_assoc()): ?>
                    <option value="<?php echo $cat['id']; ?>" <?php echo ($category_id == $cat['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($cat['name']); ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="brand_id">Brand</label>
            <select id="brand_id" name="brand_id">
                <option value="">All Brands</option>
                <?php mysqli_data_seek($brands, 0); ?>
                <?php while($brand = $brands->fetch_assoc()): ?>
                    <option value="<?php echo $brand['id']; ?>" <?php echo ($brand_id == $brand['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($brand['name']); ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="form-actions" style="margin-top: 0;">
            <button type="submit" class="btn">Filter</button>
            <a href="inventory.php" class="btn btn-secondary">Clear</a>
        </div>
    </form>
</div>

<div class="card">
    <h2>Current Stock</h2>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Brand</th>
                <th>Category</th>
                <th>SKU</th>
                <th>Sellable Qty</th>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                    <th>Buy Price</th>
                <?php endif; ?>
                <th>Sell Price</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($products_result->num_rows > 0): ?>
                <?php while ($product = $products_result->fetch_assoc()): ?>
                    <tr class="product-row" data-id="<?php echo $product['id']; ?>">
                        <td data-label="Name" class="product-name-cell">
                            <?php echo htmlspecialchars($product['name']); ?>
                            <?php if ($product['is_vat_exempt']): ?>
                                <br><small style="color: var(--success-color); font-weight: bold;">(VAT Exempt)</small>
                            <?php endif; ?>
                            <?php if (!empty($product['specifications'])): ?>
                                <span class="tooltip">
                                    <?php
                                        $specs = json_decode($product['specifications'], true);
                                        foreach ($specs as $key => $value) {
                                            echo '<strong>' . htmlspecialchars($key) . ':</strong> ' . htmlspecialchars($value) . '<br>';
                                        }
                                    ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Brand"><?php echo htmlspecialchars($product['brand_name'] ?? 'N/A'); ?></td>
                        <td data-label="Category"><?php echo htmlspecialchars($product['category_name'] ?? 'Uncategorized'); ?></td>
                        <td data-label="SKU"><?php echo htmlspecialchars($product['sku']); ?></td>
                        <td data-label="Sellable Qty">
                            <?php if ($product['quantity'] <= 5): ?>
                                <span class="low-stock-alert"><?php echo $product['quantity']; ?></span>
                            <?php else: echo $product['quantity']; endif; ?>
                        </td>
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                            <td data-label="Buy Price">Rs. <?php echo number_format($product['buy_price'], 2); ?></td>
                        <?php endif; ?>
                        <td data-label="Sell Price">Rs. <?php echo number_format($product['sell_price'], 2); ?></td>
                        <td data-label="Actions" class="action-links">
                            <?php if (has_permission('manage_inventory')): ?>
                                <a href="edit_product.php?id=<?php echo $product['id']; ?>" class="btn btn-small">Edit</a>
                                <button class="btn btn-small btn-danger delete-product-btn" data-id="<?php echo $product['id']; ?>" data-name="<?php echo htmlspecialchars($product['name']); ?>">Delete</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr><td colspan="8" style="text-align: center;">No products found matching your criteria.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Pagination Controls -->
    <div id="product-pagination">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <?php
                $query_params = http_build_query([
                    'page' => $i,
                    'search' => $search_query,
                    'category_id' => $category_id,
                    'brand_id' => $brand_id
                ]);
            ?>
            <a href="?<?php echo $query_params; ?>" class="pagination-link <?php echo $i == $page ? 'active' : ''; ?>">
                <?php echo $i; ?>
            </a>
        <?php endfor; ?>
    </div>
</div>

<?php if (count($faulty_stock_result) > 0): ?>
<div class="card">
    <h2><i class="fa-solid fa-screwdriver-wrench" style="color: var(--danger-color);"></i> Faulty/Damaged Stock</h2>
    <p>These items are not included in the sellable inventory count.</p>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Product</th>
                <th>SKU</th>
                <th>Faulty Qty</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($faulty_stock_result as $faulty_item): ?>
                <tr>
                    <td data-label="Product"><?php echo htmlspecialchars($faulty_item['name']); ?></td>
                    <td data-label="SKU"><?php echo htmlspecialchars($faulty_item['sku']); ?></td>
                    <td data-label="Faulty Qty" style="font-weight: bold; color: var(--danger-color);" id="faulty-qty-<?php echo $faulty_item['id']; ?>"><?php echo $faulty_item['faulty_quantity']; ?></td>
                    <td data-label="Actions" class="action-links">
                        <a href="edit_product.php?id=<?php echo $faulty_item['id']; ?>" class="btn btn-small btn-secondary">View</a>
                        <button class="btn btn-small btn-success repaired-restock-btn" data-id="<?php echo $faulty_item['id']; ?>" data-name="<?php echo htmlspecialchars($faulty_item['name']); ?>" data-max="<?php echo $faulty_item['faulty_quantity']; ?>">Restock (Repaired)</button>
                        <button class="btn btn-small btn-danger write-off-btn" data-id="<?php echo $faulty_item['id']; ?>" data-name="<?php echo htmlspecialchars($faulty_item['name']); ?>" data-max="<?php echo $faulty_item['faulty_quantity']; ?>">Write-off</button>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<!-- Write-off Modal -->
<div class="modal-overlay" id="write-off-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="write-off-modal-title">Write-off Faulty Stock</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <form id="write-off-form">
            <input type="hidden" id="write-off-product-id" name="product_id">
            <div class="form-group">
                <label for="write-off-quantity">Quantity to Write-off</label>
                <input type="number" id="write-off-quantity" name="quantity" required min="1">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary close-modal-btn" style="margin-right: 10px;">Cancel</button>
                <button type="submit" class="btn btn-danger">Confirm Write-off</button>
            </div>
        </form>
    </div>
</div>

<!-- Repaired Restock Modal -->
<div class="modal-overlay" id="repaired-restock-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="repaired-restock-modal-title">Restock Repaired Item</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <form id="repaired-restock-form">
            <input type="hidden" id="repaired-restock-product-id" name="product_id">
            <div class="form-group">
                <label for="repaired-restock-quantity">Quantity to Move to Sellable Stock</label>
                <input type="number" id="repaired-restock-quantity" name="quantity" required min="1">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary close-modal-btn" style="margin-right: 10px;">Cancel</button>
                <button type="submit" class="btn btn-success">Confirm Restock</button>
            </div>
        </form>
    </div>
</div>


<?php
$conn->close();
include 'includes/footer.php';

if ($toast_message) {
    $is_error = isset($toast_message['error']) && $toast_message['error'];
    echo "<script>showToast('" . addslashes($toast_message['message']) . "', " . ($is_error ? 'true' : 'false') . ");</script>";
}
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const writeOffModal = document.getElementById('write-off-modal');
    const writeOffForm = document.getElementById('write-off-form');
    const writeOffModalTitle = document.getElementById('write-off-modal-title');
    const writeOffProductIdInput = document.getElementById('write-off-product-id');
    const writeOffQuantityInput = document.getElementById('write-off-quantity');

    const repairedRestockModal = document.getElementById('repaired-restock-modal');
    const repairedRestockForm = document.getElementById('repaired-restock-form');
    const repairedRestockModalTitle = document.getElementById('repaired-restock-modal-title');
    const repairedRestockProductIdInput = document.getElementById('repaired-restock-product-id');
    const repairedRestockQuantityInput = document.getElementById('repaired-restock-quantity');

    function closeWriteOffModal() {
        writeOffModal.classList.remove('active');
    }

    document.querySelectorAll('.write-off-btn').forEach(button => {
        button.addEventListener('click', function() {
            const productId = this.dataset.id;
            const productName = this.dataset.name;
            const maxQty = this.dataset.max;

            writeOffModalTitle.textContent = `Write-off: ${productName}`;
            writeOffProductIdInput.value = productId;
            writeOffQuantityInput.max = maxQty;
            writeOffQuantityInput.value = maxQty; // Default to writing off all
            writeOffForm.reset(); // Clear previous values but we set them again
            writeOffModal.classList.add('active');
        });
    });

    writeOffForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(writeOffForm);

        fetch('ajax_writeoff_stock.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast(data.message);
                closeWriteOffModal();
                location.reload(); // Reload to see updated list
            } else {
                showToast(data.message, true);
            }
        });
    });

    writeOffModal.querySelectorAll('.close-modal-btn').forEach(btn => {
        btn.addEventListener('click', closeWriteOffModal);
    });
    writeOffModal.addEventListener('click', e => e.target === writeOffModal && closeWriteOffModal());

    // --- Repaired Restock Logic ---
    function closeRepairedRestockModal() {
        repairedRestockModal.classList.remove('active');
    }

    document.querySelectorAll('.repaired-restock-btn').forEach(button => {
        button.addEventListener('click', function() {
            const productId = this.dataset.id;
            const productName = this.dataset.name;
            const maxQty = this.dataset.max;

            repairedRestockModalTitle.textContent = `Restock Repaired: ${productName}`;
            repairedRestockProductIdInput.value = productId;
            repairedRestockQuantityInput.max = maxQty;
            repairedRestockQuantityInput.value = maxQty; // Default to restocking all
            repairedRestockForm.reset();
            repairedRestockModal.classList.add('active');
        });
    });

    repairedRestockForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(repairedRestockForm);

        fetch('ajax_restock_faulty.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast(data.message);
                closeRepairedRestockModal();
                location.reload(); // Reload to see updated lists
            } else {
                showToast(data.message, true);
            }
        });
    });

    repairedRestockModal.querySelectorAll('.close-modal-btn').forEach(btn => {
        btn.addEventListener('click', closeRepairedRestockModal);
    });
    repairedRestockModal.addEventListener('click', e => e.target === repairedRestockModal && closeRepairedRestockModal());

});

document.addEventListener('DOMContentLoaded', function() {
    // --- Product Deletion Request Logic ---
    const deleteProductModal = document.getElementById('delete-product-modal');
    if (deleteProductModal) {
        const deleteProductForm = document.getElementById('delete-product-form');

        document.querySelectorAll('.delete-product-btn').forEach(button => {
            button.addEventListener('click', function() {
                const productId = this.dataset.id;
                const productName = this.dataset.name;
                document.getElementById('delete-product-modal-title').textContent = `Request Deletion for: ${productName}`;
                document.getElementById('delete-product-id').value = productId;
                deleteProductForm.reset();
                deleteProductModal.classList.add('active');
            });
        });

        deleteProductForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(deleteProductForm);

            fetch('ajax_request_inventory_change.php?action=delete_product', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(result => {
                showToast(result.message, !result.success);
                if (result.success) {
                    deleteProductModal.classList.remove('active');
                }
            }).catch(() => showToast('An error occurred.', true));
        });
    }
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const writeOffModal = document.getElementById('write-off-modal');
    const writeOffForm = document.getElementById('write-off-form');
    const writeOffModalTitle = document.getElementById('write-off-modal-title');
    const writeOffProductIdInput = document.getElementById('write-off-product-id');
    const writeOffQuantityInput = document.getElementById('write-off-quantity');

    const repairedRestockModal = document.getElementById('repaired-restock-modal');
    const repairedRestockForm = document.getElementById('repaired-restock-form');
    const repairedRestockModalTitle = document.getElementById('repaired-restock-modal-title');
    const repairedRestockProductIdInput = document.getElementById('repaired-restock-product-id');
    const repairedRestockQuantityInput = document.getElementById('repaired-restock-quantity');

    function closeWriteOffModal() {
        writeOffModal.classList.remove('active');
    }

    document.querySelectorAll('.write-off-btn').forEach(button => {
        button.addEventListener('click', function() {
            const productId = this.dataset.id;
            const productName = this.dataset.name;
            const maxQty = this.dataset.max;

            writeOffModalTitle.textContent = `Write-off: ${productName}`;
            writeOffProductIdInput.value = productId;
            writeOffQuantityInput.max = maxQty;
            writeOffQuantityInput.value = maxQty; // Default to writing off all
            writeOffForm.reset(); // Clear previous values but we set them again
            writeOffModal.classList.add('active');
        });
    });

    writeOffForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(writeOffForm);

        fetch('ajax_writeoff_stock.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast(data.message);
                closeWriteOffModal();
                location.reload(); // Reload to see updated list
            } else {
                showToast(data.message, true);
            }
        });
    });

    writeOffModal.querySelectorAll('.close-modal-btn').forEach(btn => {
        btn.addEventListener('click', closeWriteOffModal);
    });
    writeOffModal.addEventListener('click', e => e.target === writeOffModal && closeWriteOffModal());

    // --- Repaired Restock Logic ---
    function closeRepairedRestockModal() {
        repairedRestockModal.classList.remove('active');
    }

    document.querySelectorAll('.repaired-restock-btn').forEach(button => {
        button.addEventListener('click', function() {
            const productId = this.dataset.id;
            const productName = this.dataset.name;
            const maxQty = this.dataset.max;

            repairedRestockModalTitle.textContent = `Restock Repaired: ${productName}`;
            repairedRestockProductIdInput.value = productId;
            repairedRestockQuantityInput.max = maxQty;
            repairedRestockQuantityInput.value = maxQty; // Default to restocking all
            repairedRestockForm.reset();
            repairedRestockModal.classList.add('active');
        });
    });

    repairedRestockForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(repairedRestockForm);

        fetch('ajax_restock_faulty.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast(data.message);
                closeRepairedRestockModal();
                location.reload(); // Reload to see updated lists
            } else {
                showToast(data.message, true);
            }
        });
    });

    repairedRestockModal.querySelectorAll('.close-modal-btn').forEach(btn => {
        btn.addEventListener('click', closeRepairedRestockModal);
    });
    repairedRestockModal.addEventListener('click', e => e.target === repairedRestockModal && closeRepairedRestockModal());

});
</script>