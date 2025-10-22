<?php
include 'includes/header.php';
require_once 'includes/CategoryRepository.php';

$categoryRepo = new CategoryRepository($conn);
$toast_message = null;

// Handle form submission for adding/updating a category
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // This block should only handle creating change requests.
    if (isset($_POST['name']) && isset($_POST['change_remarks'])) {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : null;
        $request_type = $id ? 'edit_category' : 'add_category';
        
        // We only want to store the relevant data, not the remarks or ID.
        $data_to_store = ['name' => $_POST['name'], 'default_margin_percent' => $_POST['default_margin_percent']];
        $change_data = json_encode($data_to_store);
        $remarks = $_POST['change_remarks'];

        try {
            $categoryRepo->requestChange($request_type, $id, $change_data, $_SESSION['user_id'], $remarks);
            $action = $id ? 'update' : 'creation';
            $toast_message = ['message' => "Request for category {$action} submitted for approval."];
        } catch (Exception $e) {
            $toast_message = ['message' => 'Error submitting request: ' . $e->getMessage(), 'error' => true];
        }
    }
}

// Handle category deletion
if (isset($_GET['delete'])) {
    // Direct deletion is no longer supported from this page.
    // All deletions must go through the approval request modal.
    $toast_message = ['message' => 'Direct deletion is not permitted. Please use the delete request button.', 'error' => true];
    // To be safe, redirect them.
    header('Location: categories.php');
    exit;
}

// Fetch category for editing if an ID is provided
$edit_category = null;
if (isset($_GET['edit'])) {
    $edit_category = $categoryRepo->find((int)$_GET['edit']);
}

// Fetch all categories to display
$categories_result = $categoryRepo->findAll();

?>

<div class="card">
    <h2>Inventory Management</h2>
    <?php include 'includes/inventory_nav.php'; ?>
</div>

<div class="card">
    <h2><?php echo $edit_category ? 'Edit Category' : 'Add New Category'; ?></h2>
    <form action="categories.php" method="post">
        <div class="form-grid">
            <?php if ($edit_category): ?>
                <input type="hidden" name="id" value="<?php echo $edit_category['id']; ?>">
            <?php endif; ?>
            <div class="form-group">
                <label for="name">Category Name</label>
                <input type="text" id="name" name="name" value="<?php echo $edit_category['name'] ?? ''; ?>" required>
            </div>
            <div class="form-group">
                <label for="default_margin_percent">Default Profit Margin (%)</label>
                <input type="number" id="default_margin_percent" name="default_margin_percent" value="<?php echo $edit_category['default_margin_percent'] ?? ''; ?>" step="0.01" min="0" placeholder="e.g., 25">
            </div>
            <div class="form-group">
                <label for="change_remarks">Reason for Change <span style="color:red;">*</span></label>
                <input type="text" id="change_remarks" name="change_remarks" required placeholder="e.g., Updating margin, New category for laptops">
            </div>
        </div>
        <div class="form-actions">
            <?php if ($edit_category): ?>
                <button type="submit" class="btn">Request Update</button>
                <a href="categories.php" class="btn btn-cancel">Cancel</a>
            <?php else: ?>
                <button type="submit" class="btn">
                    Request Category
                </button>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">
    <h2>All Categories</h2>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Default Margin</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php while($category = $categories_result->fetch_assoc()): ?>
                <tr>
                    <td><?php echo htmlspecialchars($category['name']); ?></td>
                    <td><?php echo isset($category['default_margin_percent']) ? number_format($category['default_margin_percent'], 2) . '%' : 'Not Set'; ?></td>
                    <td class="action-links">
                        <?php if (has_permission('manage_inventory')): ?>
                            <a href="categories.php?edit=<?php echo $category['id']; ?>" class="btn btn-small">Edit</a>
                        <?php endif; ?>
                        <button type="button" class="btn btn-small btn-secondary view-products-btn" data-id="<?php echo $category['id']; ?>" data-name="<?php echo htmlspecialchars($category['name']); ?>">View Products</button>
                        <?php if (has_permission('manage_inventory')): ?><button class="btn btn-small btn-danger delete-category-btn" data-id="<?php echo $category['id']; ?>" data-name="<?php echo htmlspecialchars($category['name']); ?>">Delete</button><?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>

<!-- Product Display Area -->
<div class="card" id="product-display-card" style="display: none;">
    <h2 id="product-display-title"></h2>
    <div id="product-display-grid" class="product-display-grid"></div>
    <div id="product-display-pagination" class="pagination-controls"></div>
</div>

<!-- Category Deletion Request Modal -->
<div class="modal-overlay" id="delete-category-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="delete-category-modal-title">Request Category Deletion</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <form id="delete-category-form">
            <input type="hidden" id="delete-category-id" name="category_id">
            <div class="modal-body">
                <p>Please provide a reason for deleting this category. This will be sent for admin approval.</p>
                <div class="form-group">
                    <label for="delete_remarks_cat">Reason for Deletion <span style="color:red;">*</span></label>
                    <textarea id="delete_remarks_cat" name="remarks" rows="3" required placeholder="e.g., Category no longer used."></textarea>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary close-modal-btn">Cancel</button><button type="submit" class="btn btn-danger">Request Deletion</button></div>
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

<style>
.product-display-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px; }
.product-display-card { border: 1px solid var(--border-color); border-radius: 8px; padding: 15px; background-color: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
.product-display-card h4 { margin: 0 0 10px 0; font-size: 1.1em; }
.product-display-card p { margin: 5px 0; color: var(--text-secondary); }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const deleteModal = document.getElementById('delete-category-modal');
    if (deleteModal) {
        const deleteForm = document.getElementById('delete-category-form');

        document.querySelectorAll('.delete-category-btn').forEach(button => {
            button.addEventListener('click', function() {
                const catId = this.dataset.id;
                const catName = this.dataset.name;
                document.getElementById('delete-category-modal-title').textContent = `Request Deletion for: ${catName}`;
                document.getElementById('delete-category-id').value = catId;
                deleteForm.reset();
                deleteModal.classList.add('active');
            });
        });

        deleteForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(deleteForm);

            fetch('ajax_request_inventory_change.php?action=delete_category', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(result => {
                showToast(result.message, !result.success);
                if (result.success) {
                    deleteModal.classList.remove('active');
                }
            }).catch(() => showToast('An error occurred.', true));
        });
    }

    // --- Product Display Logic ---
    const productDisplayCard = document.getElementById('product-display-card');
    const productDisplayTitle = document.getElementById('product-display-title');
    const productGrid = document.getElementById('product-display-grid');
    const productPagination = document.getElementById('product-display-pagination');

    function fetchProducts(categoryId, categoryName, page = 1) {
        productGrid.innerHTML = '<p>Loading products...</p>';
        productDisplayCard.style.display = 'block';
        productDisplayTitle.textContent = `Products in: ${categoryName}`;

        fetch(`ajax_get_products.php?page=${page}&category_id=${categoryId}&brand_id=0`)
            .then(response => response.json())
            .then(data => {
                productGrid.innerHTML = '';
                if (data.products.length === 0) {
                    productGrid.innerHTML = '<p>No products found in this category.</p>';
                    productPagination.innerHTML = '';
                    return;
                }
                data.products.forEach(product => {
                    const card = document.createElement('div');
                    card.className = 'product-display-card';
                    card.innerHTML = `
                        <h4><a href="edit_product.php?id=${product.id}">${product.name}</a></h4>
                        <p><strong>SKU:</strong> ${product.sku}</p>
                        <p><strong>Brand:</strong> ${product.brand_name || 'N/A'}</p>
                        <p><strong>Sell Price:</strong> Rs. ${parseFloat(product.sell_price).toFixed(2)}</p>
                        <p><strong>Stock:</strong> <span class="${product.quantity <= 5 ? 'low-stock-alert' : ''}">${product.quantity}</span></p>
                    `;
                    productGrid.appendChild(card);
                });

                productPagination.innerHTML = data.pagination_html;
                productDisplayCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
            })
            .catch(error => {
                productGrid.innerHTML = `<p class="error-message">Error loading products: ${error.message}</p>`;
            });
    }

    document.querySelectorAll('.view-products-btn').forEach(button => {
        button.addEventListener('click', function() {
            const categoryId = this.dataset.id;
            const categoryName = this.dataset.name;
            fetchProducts(categoryId, categoryName);
        });
    });

    productPagination.addEventListener('click', function(e) {
        if (e.target.tagName === 'A') {
            e.preventDefault();
            const url = new URL(e.target.href);
            const page = url.searchParams.get('page');
            const categoryId = url.searchParams.get('category_id');
            const categoryName = productDisplayTitle.textContent.replace('Products in: ', '');
            if (page && categoryId) {
                fetchProducts(categoryId, categoryName, page);
            }
        }
    });
});
</script>