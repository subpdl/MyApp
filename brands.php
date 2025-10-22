<?php
include 'includes/header.php';
require_once 'includes/BrandRepository.php';

$brandRepo = new BrandRepository($conn);
$toast_message = null;

// Handle form submission for adding/updating a brand
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $toast_message = ['message' => 'Invalid CSRF token. Action blocked.', 'error' => true];
    } else {
        if (isset($_POST['name']) && isset($_POST['change_remarks'])) {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : null;
            $request_type = $id ? 'edit_brand' : 'add_brand';
            
            $data_to_store = ['name' => $_POST['name']];
            $change_data = json_encode($data_to_store);
            $remarks = $_POST['change_remarks'];
            try {
                $brandRepo->requestChange($request_type, $id, $change_data, $_SESSION['user_id'], $remarks);
                $action = $id ? 'update' : 'creation';
                $toast_message = ['message' => "Request for brand {$action} submitted for approval."];
            } catch (Exception $e) {
                $toast_message = ['message' => 'Error submitting request: ' . $e->getMessage(), 'error' => true];
            }
        }
    }
}

// Handle brand deletion
if (isset($_GET['delete'])) {
    // Direct deletion is no longer supported from this page.
    // All deletions must go through the approval request modal.
    $toast_message = ['message' => 'You do not have permission to delete directly. Please use the request button.', 'error' => true];
    // To be safe, redirect them.
    header('Location: brands.php');
    exit;
}

// Fetch brand for editing if an ID is provided
$edit_brand = null;
if (isset($_GET['edit'])) {
    $edit_brand = $brandRepo->find((int)$_GET['edit']);
}

// Fetch all brands to display
$brands_result = $brandRepo->findAll();

?>

<div class="card">
    <h2>Inventory Management</h2>
    <?php include 'includes/inventory_nav.php'; ?>
</div>

<div class="card">
    <h2><?php echo $edit_brand ? 'Edit Brand' : 'Add New Brand'; ?></h2>
    <form action="brands.php" method="post">
        <div class="form-grid" style="grid-template-columns: 1fr;">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            <?php if ($edit_brand): ?>
                <input type="hidden" name="id" value="<?php echo $edit_brand['id']; ?>">
            <?php endif; ?>
            <div class="form-group">
                <label for="name">Brand Name</label>
                <input type="text" id="name" name="name" value="<?php echo $edit_brand['name'] ?? ''; ?>" required>
            </div>
            <div class="form-group">
                <label for="change_remarks">Reason for Change <span style="color:red;">*</span></label>
                <input type="text" id="change_remarks" name="change_remarks" required placeholder="e.g., Correcting typo, New brand for accessories">
            </div>
        </div>
        <div class="form-actions">
            <?php if ($edit_brand): ?>
                <button type="submit" class="btn">Request Update</button>
                <a href="brands.php" class="btn btn-cancel">Cancel</a>
            <?php else: ?>
                <button type="submit" class="btn">
                    Request Brand
                </button>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">
    <h2>All Brands</h2>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php while($brand = $brands_result->fetch_assoc()): ?>
                <tr>
                    <td><?php echo htmlspecialchars($brand['name']); ?></td>
                    <td class="action-links">
                        <?php if (has_permission('manage_inventory')): ?>
                            <a href="brands.php?edit=<?php echo $brand['id']; ?>" class="btn btn-small">Edit</a>
                        <?php endif; ?>
                        <button type="button" class="btn btn-small btn-secondary view-products-btn" data-id="<?php echo $brand['id']; ?>" data-name="<?php echo htmlspecialchars($brand['name']); ?>">View Products</button>
                        <?php if (has_permission('manage_inventory')): ?><button class="btn btn-small btn-danger delete-brand-btn" data-id="<?php echo $brand['id']; ?>" data-name="<?php echo htmlspecialchars($brand['name']); ?>">Delete</button><?php endif; ?>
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

<!-- Brand Deletion Request Modal -->
<div class="modal-overlay" id="delete-brand-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="delete-brand-modal-title">Request Brand Deletion</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <form id="delete-brand-form">
            <input type="hidden" id="delete-brand-id" name="brand_id">
            <div class="modal-body">
                <p>Please provide a reason for deleting this brand. This will be sent for admin approval.</p>
                <div class="form-group">
                    <label for="delete_remarks_brand">Reason for Deletion <span style="color:red;">*</span></label>
                    <textarea id="delete_remarks_brand" name="remarks" rows="3" required placeholder="e.g., Brand no longer stocked."></textarea>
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
    const deleteModal = document.getElementById('delete-brand-modal');
    if (deleteModal) {
        const deleteForm = document.getElementById('delete-brand-form');

        document.querySelectorAll('.delete-brand-btn').forEach(button => {
            button.addEventListener('click', function() {
                const brandId = this.dataset.id;
                const brandName = this.dataset.name;
                document.getElementById('delete-brand-modal-title').textContent = `Request Deletion for: ${brandName}`;
                document.getElementById('delete-brand-id').value = brandId;
                deleteForm.reset();
                deleteModal.classList.add('active');
            });
        });

        deleteForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(deleteForm);

            fetch('ajax_request_inventory_change.php?action=delete_brand', {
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

    function fetchProducts(brandId, brandName, page = 1) {
        productGrid.innerHTML = '<p>Loading products...</p>';
        productPagination.innerHTML = ''; // Clear old pagination immediately
        productDisplayCard.style.display = 'block';
        productDisplayTitle.textContent = `Products in: ${brandName}`;

        fetch(`ajax_get_products.php?page=${page}&brand_id=${brandId}&category_id=0`)
            .then(response => response.json())
            .then(data => {
                productGrid.innerHTML = '';
                if (data.products.length === 0) {
                    productGrid.innerHTML = '<p>No products found in this brand.</p>';
                    productPagination.innerHTML = '';
                    return;
                }
                data.products.forEach(product => {
                    const card = document.createElement('div');
                    card.className = 'product-display-card';
                    card.innerHTML = `
                        <h4><a href="edit_product.php?id=${product.id}">${product.name}</a></h4>
                        <p><strong>SKU:</strong> ${product.sku}</p>
                        <p><strong>Category:</strong> ${product.category_name || 'N/A'}</p>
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
            const brandId = this.dataset.id;
            const brandName = this.dataset.name;
            fetchProducts(brandId, brandName);
        });
    });

    productPagination.addEventListener('click', function(e) {
        if (e.target.tagName === 'A') {
            e.preventDefault();
            const url = new URL(e.target.href);
            const page = url.searchParams.get('page');
            const brandId = url.searchParams.get('brand_id');
            const brandName = productDisplayTitle.textContent.replace('Products in: ', '');
            if (page && brandId !== null) { // Check for null as brandId can be 0
                fetchProducts(brandId, brandName, page); // This was the line with the error
            }
        }
    });
});
</script>