<?php
include 'includes/header.php';
require_once 'includes/ProductRepository.php'; // Include the repository

$toast_message = null;
$productRepo = new ProductRepository($conn);

// Handle form submission for adding a new product
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_product'])) {
    // All users now create a change request for new products.
    $new_data = $_POST;
    unset($new_data['add_product'], $new_data['change_remarks']); // Not needed in JSON

    // Handle specifications
    $specifications = [];
    if (isset($_POST['spec_key']) && isset($_POST['spec_value'])) {
        foreach ($_POST['spec_key'] as $index => $key) {
            if (!empty($key) && isset($_POST['spec_value'][$index])) {
                $specifications[trim($key)] = trim($_POST['spec_value'][$index]);
            }
        }
    }
    // Replace the separate spec fields with a single JSON string in the data array
    unset($new_data['spec_key'], $new_data['spec_value']);
    $new_data['specifications'] = !empty($specifications) ? json_encode($specifications) : null;
    // Ensure is_vat_exempt is 0 if not checked
    $new_data['is_vat_exempt'] = isset($new_data['is_vat_exempt']) ? 1 : 0;

    $change_data_json = json_encode($new_data);
    $remarks = $_POST['change_remarks'] ?? 'New product request';

    try {
        $productRepo->requestChange('add_product', null, $change_data_json, $_SESSION['user_id'], $remarks);
        log_action('Product Add Requested', "Request to add product '{$new_data['name']}' submitted.");
        $toast_message = ['message' => 'Request to add new product has been submitted for approval.'];
    } catch (Exception $e) {
        $toast_message = ['message' => 'Error submitting request: ' . $e->getMessage(), 'error' => true];
    }
}
?>

<div class="card">
    <h2>Inventory Management</h2>
    <?php include 'includes/inventory_nav.php'; ?>
</div>

<div class="card">
    <form action="add_product.php" method="post">
        <div class="form-grid">
            <div class="form-group">
                <label for="name">Product Name</label>
                <input type="text" id="name" name="name" required>
            </div>
            <div class="form-group">
                <label for="sku">SKU (Stock Keeping Unit)</label>
                <input type="text" id="sku" name="sku" required>
            </div>
            <div class="form-group">
                <label for="category_id">Category</label>
                <select id="category_id" name="category_id">
                    <option value="">-- Select Category --</option>
                    <?php
                        $categories = $conn->query("SELECT * FROM categories ORDER BY name ASC");
                        while($cat = $categories->fetch_assoc()) {
                            // Add a data attribute to store the margin for JS
                            $margin_attribute = isset($cat['default_margin_percent']) ? "data-margin='{$cat['default_margin_percent']}'" : "";
                            echo "<option value='{$cat['id']}' {$margin_attribute}>" . htmlspecialchars($cat['name']) . "</option>";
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
                            echo "<option value='{$brand['id']}'>" . htmlspecialchars($brand['name']) . "</option>";
                        }
                    ?>
                </select>
            </div>
            <div class="form-group">
                <label for="quantity">Quantity</label>
                <input type="number" id="quantity" name="quantity" required min="0">
            </div>
            <?php if ($_SESSION['role'] === 'admin'): ?>
                <div class="form-group">
                    <label for="buy_price">Buy Price (Rs.)</label>
                    <input type="number" id="buy_price" name="buy_price" step="0.01" required min="0">
                </div>
            <?php endif; ?>
            <div class="form-group">
                <label for="sell_price">Sell Price (Rs.)</label>
                <input type="number" id="sell_price" name="sell_price" step="0.01" required min="0">
            </div>
            <div class="form-group">
                <label for="change_remarks">Reason for Adding <span style="color:red;">*</span></label>
                <input type="text" id="change_remarks" name="change_remarks" placeholder="e.g., New stock arrival, adding new product line" required>
            </div>
            <div class="form-group">
                <label>Tax Status</label>
                <div class="checkbox-group">
                    <input type="checkbox" id="is_vat_exempt" name="is_vat_exempt" value="1">
                    <label for="is_vat_exempt" class="checkbox-label">This product is VAT Exempt</label>
                </div>
            </div>

            <div class="form-group full-width">
                <label>Specifications</label>
                <div id="specifications-container">
                    <!-- Spec fields will be added here by JS -->
                    <div class="spec-row" style="display: flex; gap: 10px; margin-bottom: 10px;">
                        <input type="text" name="spec_key[]" placeholder="Specification Name (e.g., RAM)" class="form-control" style="flex: 1;">
                        <input type="text" name="spec_value[]" placeholder="Value (e.g., 16GB DDR4)" class="form-control" style="flex: 2;">
                        <button type="button" class="btn btn-small btn-danger remove-spec-btn" style="display: none;">Remove</button>
                    </div>
                </div>
                <button type="button" id="add-spec-btn" class="btn btn-small" style="margin-top: 10px;">
                    <i class="fa-solid fa-plus"></i> Add Specification
                </button>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" name="add_product" class="btn">Request Product</button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const buyPriceInput = document.getElementById('buy_price');
    const sellPriceInput = document.getElementById('sell_price');
    const categorySelect = document.getElementById('category_id');

    function calculateSellPrice() {
        // This function only runs if the buy_price input exists (for admins)
        if (!buyPriceInput) return;

        const buyPrice = parseFloat(buyPriceInput.value);
        const selectedOption = categorySelect.options[categorySelect.selectedIndex];
        const margin = selectedOption.getAttribute('data-margin');

        if (!isNaN(buyPrice) && buyPrice > 0 && margin) {
            const marginPercent = parseFloat(margin);
            // Formula: Sell Price = Buy Price / (1 - (Margin / 100))
            // This calculates the price needed to achieve the target margin.
            const suggestedSellPrice = buyPrice / (1 - (marginPercent / 100));
            
            // Update the sell price field, rounded to 2 decimal places
            sellPriceInput.value = suggestedSellPrice.toFixed(2);
        }
    }

    // Add event listeners to trigger the calculation
    if (buyPriceInput) {
        buyPriceInput.addEventListener('input', calculateSellPrice);
    }
    categorySelect.addEventListener('change', calculateSellPrice);

    // --- Specifications Logic ---
    const specContainer = document.getElementById('specifications-container');
    const addSpecBtn = document.getElementById('add-spec-btn');

    function updateRemoveButtons() {
        const rows = specContainer.querySelectorAll('.spec-row');
        rows.forEach((row, index) => {
            const removeBtn = row.querySelector('.remove-spec-btn');
            // Show remove button for all rows if there is more than one.
            // Hide it if it's the only one left.
            removeBtn.style.display = (rows.length > 1) ? 'inline-block' : 'none';
        });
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

if ($toast_message) {
    $is_error = isset($toast_message['error']) && $toast_message['error'];
    echo "<script>showToast('" . addslashes($toast_message['message']) . "', " . ($is_error ? 'true' : 'false') . ");</script>";
}
?>