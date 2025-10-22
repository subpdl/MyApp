<?php
include 'includes/header.php';
require_once 'includes/ProductRepository.php'; // Include the repository

$productRepo = new ProductRepository($conn);
$product_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($product_id <= 0) {
    header("Location: inventory.php");
    exit();
}

// Handle form submission for updating the product
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_product'])) {
    // All users, including admins, now create a change request
    $new_data = $_POST;
    unset($new_data['update_product'], $new_data['change_remarks']); // Not needed in JSON
    // Ensure is_vat_exempt is 0 if not checked
    $new_data['is_vat_exempt'] = isset($new_data['is_vat_exempt']) ? 1 : 0;

    // Fetch original data to store for comparison later
    $original_product = $productRepo->find($product_id);
    $original_data = $original_product ? (array)$original_product : [];

    $change_data_json = json_encode(['new' => $new_data, 'original' => $original_data]);
    $remarks = $_POST['change_remarks'] ?? 'Product details update';

    try {
        $productRepo->requestChange('edit_product', $product_id, $change_data_json, $_SESSION['user_id'], $remarks);
        log_action('Product Edit Requested', "Product ID: {$product_id}");
        echo "<div class='card' style='background-color: #d1ecf1; color: #0c5460;'>Your request to update the product has been submitted for approval. <a href='inventory.php'>Go back to inventory</a>.</div>";
    } catch (Exception $e) {
        echo "<div class='card error-message'>Error submitting request: " . $e->getMessage() . "</div>";
    }

}

// Fetch the product details to pre-fill the form
$product_data = $productRepo->find($product_id);

if (!$product_data) {
    echo "<div class='card error-message'>Product not found.</div>";
    include 'includes/footer.php';
    exit();
}

?>

<div class="card">
    <h2>Inventory Management</h2>
    <?php include 'includes/inventory_nav.php'; ?>
</div>

<div class="card">
    <h2>Editing: <?php echo htmlspecialchars($product_data->name); ?></h2>
    <form action="edit_product.php?id=<?php echo $product_id; ?>" method="post">
        <div class="form-grid">
            <div class="form-group">
                <label for="name">Product Name</label>
                <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($product_data->name); ?>" required>
            </div>
            <div class="form-group">
                <label for="sku">SKU</label>
                <input type="text" id="sku" name="sku" value="<?php echo htmlspecialchars($product_data->sku); ?>" required>
            </div>
            <div class="form-group">
                <label for="category_id">Category</label>
                <select id="category_id" name="category_id">
                    <option value="">-- Select Category --</option>
                    <?php 
                        $categories = $conn->query("SELECT * FROM categories ORDER BY name ASC");
                        while($cat = $categories->fetch_assoc()) {
                            $selected = ($product_data->category_id == $cat['id']) ? 'selected' : '';
                            echo "<option value='{$cat['id']}' $selected>" . htmlspecialchars($cat['name']) . "</option>";
                        }
                    ?>
                </select>
            </div>
            <div class="form-group">
                <label for="brand_id">Brand</label>
                <select id="brand_id" name="brand_id">
                    <option value="">-- Select Brand --</option>
                    <?php
                        $brands = $conn->query("SELECT * FROM brands ORDER BY name ASC");
                        while($brand = $brands->fetch_assoc()) {
                            $selected = ($product_data->brand_id == $brand['id']) ? 'selected' : '';
                            echo "<option value='{$brand['id']}' $selected>" . htmlspecialchars($brand['name']) . "</option>";
                        }
                    ?>
                </select>
            </div>
            <div class="form-group">
                <label for="quantity">Quantity</label>
                <input type="number" id="quantity" name="quantity" value="<?php echo $product_data->quantity; ?>" required min="0">
            </div>
            <div class="form-group">
                <label for="buy_price">Buy Price (Rs.)</label>
                <input type="number" id="buy_price" name="buy_price" value="<?php echo $product_data->buy_price; ?>" step="0.01" required min="0">
            </div>
            <div class="form-group">
                <label for="change_remarks">Reason for Change <span style="color:red;">*</span></label>
                <input type="text" id="change_remarks" name="change_remarks" placeholder="e.g., Correcting a typo, updating price" required>
            </div>
            <div class="form-group">
                <label for="sell_price">Sell Price (Rs.)</label>
                <input type="number" id="sell_price" name="sell_price" value="<?php echo $product_data->sell_price; ?>" step="0.01" required min="0">
            </div>
            <div class="form-group">
                <label>Tax Status</label>
                <div class="checkbox-group">
                    <input type="checkbox" id="is_vat_exempt" name="is_vat_exempt" value="1" <?php echo ($product_data->is_vat_exempt ?? 0) ? 'checked' : ''; ?>>
                    <label for="is_vat_exempt" class="checkbox-label">This product is VAT Exempt</label>
                </div>
            </div>

            <div class="form-group full-width">
                <label>Specifications</label>
                <div id="specifications-container">
                    <?php
                        $specs = !empty($product_data->specifications) ? json_decode($product_data->specifications, true) : [];
                        if (!empty($specs)):
                            foreach ($specs as $key => $value):
                    ?>
                        <div class="spec-row" style="display: flex; gap: 10px; margin-bottom: 10px;">
                            <input type="text" name="spec_key[]" placeholder="Specification Name" class="form-control" style="flex: 1;" value="<?php echo htmlspecialchars($key); ?>">
                            <input type="text" name="spec_value[]" placeholder="Value" class="form-control" style="flex: 2;" value="<?php echo htmlspecialchars($value); ?>">
                            <button type="button" class="btn btn-small btn-danger remove-spec-btn">Remove</button>
                        </div>
                    <?php
                            endforeach;
                        else: // Always show at least one empty row
                    ?>
                        <div class="spec-row" style="display: flex; gap: 10px; margin-bottom: 10px;">
                            <input type="text" name="spec_key[]" placeholder="Specification Name (e.g., RAM)" class="form-control" style="flex: 1;">
                            <input type="text" name="spec_value[]" placeholder="Value (e.g., 16GB DDR4)" class="form-control" style="flex: 2;">
                            <button type="button" class="btn btn-small btn-danger remove-spec-btn" style="display: none;">Remove</button>
                        </div>
                    <?php endif; ?>
                </div>
                <button type="button" id="add-spec-btn" class="btn btn-small" style="margin-top: 10px;">
                    <i class="fa-solid fa-plus"></i> Add Specification
                </button>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" name="update_product" class="btn">Request Update</button>
            <a href="inventory.php" class="btn btn-cancel">Cancel</a>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // --- Specifications Logic ---
    const specContainer = document.getElementById('specifications-container');
    const addSpecBtn = document.getElementById('add-spec-btn');

    function updateRemoveButtons() {
        const rows = specContainer.querySelectorAll('.spec-row');
        if (rows.length > 1) {
            rows.forEach(row => row.querySelector('.remove-spec-btn').style.display = 'inline-block');
        } else if (rows.length === 1) {
            rows[0].querySelector('.remove-spec-btn').style.display = 'none';
        }
    }

    addSpecBtn.addEventListener('click', function() {
        const newSpecRow = document.createElement('div');
        newSpecRow.className = 'spec-row';
        newSpecRow.style.cssText = 'display: flex; gap: 10px; margin-bottom: 10px;';
        newSpecRow.innerHTML = `
            <input type="text" name="spec_key[]" placeholder="Specification Name" class="form-control" style="flex: 1;">
            <input type="text" name="spec_value[]" placeholder="Value" class="form-control" style="flex: 2;">
            <button type="button" class="btn btn-small btn-danger remove-spec-btn">Remove</button>
        `;
        specContainer.appendChild(newSpecRow);
        updateRemoveButtons();
    });

    specContainer.addEventListener('click', function(e) {
        if (e.target.classList.contains('remove-spec-btn')) {
            e.target.closest('.spec-row').remove();
            updateRemoveButtons();
        }
    });

    // Initial check on page load
    updateRemoveButtons();
});
</script>

<?php
$conn->close();
include 'includes/footer.php';
?>