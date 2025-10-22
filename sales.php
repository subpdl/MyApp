<?php
require_once 'includes/db.php';
require_once 'includes/logger.php';
require_once 'includes/permissions.php';
require_once 'includes/SaleManager.php'; // Include the new class
require_once 'includes/CustomerRepository.php'; // Include the new customer class


// Check if the user is logged in, otherwise redirect to login page
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// --- CSRF Protection ---
// Generate a token if one doesn't exist
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// --- Low Stock Notification Check ---
$low_stock_threshold = 5; // Use the same threshold as the dashboard
$low_stock_sql = "
    SELECT id, name, quantity
    FROM products
    WHERE quantity <= ?
    ORDER BY quantity ASC
    LIMIT 5
";
$low_stock_stmt = $conn->prepare($low_stock_sql);
$low_stock_stmt->bind_param("i", $low_stock_threshold);
$low_stock_stmt->execute();
$low_stock_items_result = $low_stock_stmt->get_result();
$low_stock_count = $low_stock_items_result->num_rows;


// --- Page Specific Logic ---

// Fetch customers for the dropdown. We will need this regardless of POST or GET.
$customers_result = $conn->query("SELECT id, name FROM customers ORDER BY name ASC");

// Process the sale when the form is submitted
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['process_sale'])) {
    $customer_id = !empty($_POST['customer_id']) ? $_POST['customer_id'] : null;
    $cart_items = json_decode($_POST['cart_items_json'], true);
    $total_amount = 0;
    $discount_type = $_POST['discount_type'];
    $discount_amount = isset($_POST['discount_amount']) && is_numeric($_POST['discount_amount']) ? (float)$_POST['discount_amount'] : 0;
    $payment_method = $_POST['payment_method'] ?? 'cash';

    if (empty($cart_items)) {
        echo "<div class='card error-message'>Cannot process an empty sale.</div>";
    } else {
        // Prepare walk-in customer details if provided, but don't create a permanent customer
        $walkin_customer_name = null;
        $walkin_customer_phone = null;
        $walkin_customer_email = null;
        if (is_null($customer_id) && !empty($_POST['new_customer_name'])) {
            $walkin_customer_name = $_POST['new_customer_name'];
            $walkin_customer_phone = $_POST['new_customer_phone'];
            $walkin_customer_email = $_POST['new_customer_email'];
        }

        // Calculate total amount
        $taxable_subtotal = 0;
        $non_taxable_subtotal = 0;
        foreach ($cart_items as $item) {
            $item_total = $item['price'] * $item['quantity'];
            if ($item['is_vat_exempt']) {
                $non_taxable_subtotal += $item_total;
            } else {
                $taxable_subtotal += $item_total;
            }
        }
        $total_amount = $taxable_subtotal + $non_taxable_subtotal;

        // Calculate final amount based on discount type
        $tax_rate = (float)($APP_SETTINGS['default_tax_rate'] ?? 0);
        $final_discount_amount = 0;
        if ($discount_type === 'percentage') {
            $final_discount_amount = ($total_amount * $discount_amount) / 100;
        } else {
            $final_discount_amount = $discount_amount;
        }
        $subtotal_after_discount = $total_amount - $final_discount_amount;

        // Apply tax only to the taxable portion of the subtotal after discount
        $taxable_portion_of_subtotal = 0;
        if ($total_amount > 0) { // Avoid division by zero
            $taxable_portion_of_subtotal = ($taxable_subtotal / $total_amount) * $subtotal_after_discount;
        }
        $tax_amount = $taxable_portion_of_subtotal * ($tax_rate / 100);
        $final_amount = $subtotal_after_discount + $tax_amount; // This line was correct, but the one in the modal was not. Let's fix the modal calculation.

        // Use a transaction to ensure data integrity
        $conn->begin_transaction();

        try {
            // 1. Insert into sales table
            // Determine payment status. 'cash' is paid immediately, others are 'unpaid' by default.
            $payment_status = ($payment_method === 'cash') ? 'paid' : 'unpaid';

            $stmt = $conn->prepare("INSERT INTO sales (customer_id, user_id, total_amount, discount_amount, discount_type, payment_method, payment_status, walkin_customer_name, walkin_customer_phone, walkin_customer_email) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iiddssssss", $customer_id, $_SESSION['user_id'], $final_amount, $final_discount_amount, $discount_type, $payment_method, $payment_status, $walkin_customer_name, $walkin_customer_phone, $walkin_customer_email);
            $stmt->execute();
            $sale_id = $stmt->insert_id;

            // 1a. Generate and save the unique invoice number
            $invoice_number = 'INV-' . $sale_id;
            $update_inv_stmt = $conn->prepare("UPDATE sales SET invoice_number = ? WHERE id = ?");
            $update_inv_stmt->bind_param("si", $invoice_number, $sale_id);
            $update_inv_stmt->execute();

            // 2. Insert into sale_items and update product quantities
            $stmt_item = $conn->prepare("INSERT INTO sale_items (sale_id, product_id, quantity, price_per_unit) VALUES (?, ?, ?, ?)");
            $stmt_update_stock = $conn->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");

            foreach ($cart_items as $item) {
                $stmt_item->bind_param("iiid", $sale_id, $item['id'], $item['quantity'], $item['price']);
                $stmt_item->execute();

                $stmt_update_stock->bind_param("ii", $item['quantity'], $item['id']);
                $stmt_update_stock->execute();
            }

            // If all queries were successful, commit the transaction
            $conn->commit();

            // Redirect back to the sales page with a success flag and the new invoice ID
            header("Location: sales.php?sale_success=1&invoice_id=" . $sale_id);
            exit();

        } catch (mysqli_sql_exception $exception) {
            $conn->rollback(); // Rollback on error
            echo "<div class='card error-message'>Failed to process sale: " . $exception->getMessage() . "</div>";
        }
    }
}
?>
<?php
// Now that all PHP logic is done, we can include the header which outputs HTML.
include 'includes/header.php';
?>

<form action="sales.php" method="post" id="sale-form">
    <div class="sales-container">
        <!-- Main Content: Products Grid -->
        <div class="product-grid-container">
            <div class="product-search-header">
                <i class="fa-solid fa-search"></i>
                <input type="text" id="product-search" class="form-control" placeholder="Search products by name or SKU...">
            </div>
            <div id="category-filters">
                <!-- Category buttons will be loaded here via AJAX -->
            </div>
            <div id="product-grid">
                <!-- Products will be loaded here via AJAX -->
            </div>
            <div id="product-pagination" style="padding: 10px; text-align: center;">
                <!-- Pagination controls will be loaded here -->
            </div>
        </div>

        <div class="sale-summary-wrapper">
            <div class="summary-main-content">
                <div class="summary-static-content">
                    <div class="summary-header">
                        <h2 class="summary-title" style="text-align: center; width: 100%;">
                            Current Sale
                            <span id="cart-item-count-badge" class="item-count-badge" style="display: none;">0</span>
                        </h2>
                    </div>

                    <div class="summary-customer-section">
                        <label for="customer_id" class="customer-label">Customer</label>
                        <div class="customer-select-wrapper">
                            <select name="customer_id" id="customer_id" class="customer-select" required>
                                <option value="">Walk-in Customer</option>
                                <?php mysqli_data_seek($customers_result, 0); // Reset pointer ?>
                                <?php while ($customer = $customers_result->fetch_assoc()): ?>
                                    <option value="<?php echo $customer['id']; ?>"><?php echo htmlspecialchars($customer['name']); ?></option>
                                <?php endwhile; ?>
                            </select>
                            <button type="button" id="add-new-customer-btn" class="btn-icon" title="Add New Customer"><i class="fa-solid fa-user-plus"></i></button>
                        </div>
                    </div>
                </div>

                <div class="summary-cart-items-container">
                    <div id="cart-items"></div>
                    <div id="cart-empty-message" style="display: none; text-align: center; padding: 40px 20px; color: var(--text-secondary);">
                        <i class="fa-solid fa-cart-plus" style="font-size: 3em; margin-bottom: 15px;"></i>
                        <p>Your cart is empty.<br>Click on a product to add it.</p>
                    </div>
                </div>
            </div>

            <div class="summary-footer">
                 <div class="summary-header" style="padding: 0 0 15px 0; margin-bottom: 15px; border-bottom: 1px solid var(--border-color);">
                    <h3 style="margin:0; font-size: 1.1em;">Payment Details</h3>
                    <button type="button" id="clear-cart-btn" class="btn-icon" title="Clear Cart"><i class="fa-solid fa-trash-can"></i></button>
                 </div>
                 <div class="payment-summary-row">
                    <span class="summary-label">Subtotal</span>
                    <span class="summary-value" id="cart-subtotal">Rs. 0.00</span>
                </div>

                <div class="payment-summary-row">
                    <label for="discount_amount" class="summary-label">Discount</label>
                    <div class="discount-input-group">
                        <input type="number" name="discount_amount" id="discount_amount" class="form-control" value="<?php echo $APP_SETTINGS['default_discount_value'] ?? 0; ?>" min="0" step="any">
                        <select name="discount_type" id="discount_type" class="form-control">
                            <option value="amount" <?php echo (($APP_SETTINGS['default_discount_type'] ?? 'amount') == 'amount') ? 'selected' : ''; ?>>Rs.</option>
                            <option value="percentage" <?php echo (($APP_SETTINGS['default_discount_type'] ?? 'amount') == 'percentage') ? 'selected' : ''; ?>>%</option>
                        </select>
                    </div> 
                </div>
                <div class="payment-summary-row" id="discount-display-row" style="display: none;">
                    <span class="summary-label" style="color: var(--danger-color); padding-left: 15px;">Discount Amount</span>
                    <span class="summary-value" id="cart-discount-total" style="color: var(--danger-color);">- Rs. 0.00</span>
                </div>
                <div class="payment-summary-row" id="tax-display-row" style="display: none;">
                    <span class="summary-label" style="color: var(--secondary-color); padding-left: 15px;">Tax (<?php echo ($APP_SETTINGS['default_tax_rate'] ?? 0); ?>%)</span>
                    <span class="summary-value" id="cart-tax-total" style="color: var(--secondary-color);">+ Rs. 0.00</span>
                </div>

                <div class="payment-summary-row">
                    <label for="payment_method" class="summary-label">Payment Method</label>
                    <div class="payment-method-select">
                        <select name="payment_method" id="payment_method" class="form-control">
                            <option value="other">Other (Credit)</option>
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="bank_transfer">Bank Transfer</option>
                        </select>
                    </div>
                </div>

                <div class="payment-summary-total">
                    <span class="summary-label">Total</span>
                    <span class="summary-value" id="cart-total">Rs. 0.00</span>
                </div>
                <input type="hidden" name="cart_items_json" id="cart-items-json">
                <button type="button" id="confirm-sale-btn" class="btn btn-process-sale">Process Sale</button>
            </div>
        </div>
    </div>
</form>

<!-- Confirmation Modal -->
<div class="modal-overlay" id="confirmation-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Confirm Order</h2>
            <button type="button" id="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <div class="modal-body">
            <p>Please review the order details before confirming:</p>
            <div id="modal-order-summary">
                <!-- Order summary will be populated by JS -->
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" id="cancel-sale-btn" class="btn btn-danger" style="margin-right: 10px;">Cancel</button>
            <button type="submit" name="process_sale" form="sale-form" class="btn">Confirm & Process</button>
        </div>
    </div>
</div>

<!-- Add New Customer Modal -->
<div class="modal-overlay" id="add-customer-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Add New Customer</h2>
            <button type="button" class="close-modal-btn" data-modal-id="add-customer-modal" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <form id="add-customer-form">
            <div class="modal-body">
                <div id="add-customer-error" class="error-message" style="display: none; margin-bottom: 15px;"></div>
                <div class="form-grid" style="grid-template-columns: 1fr;">
                    <div class="form-group">
                        <label for="new_customer_name">Full Name <span style="color:red;">*</span></label>
                        <input type="text" id="new_customer_name" name="name" required>
                    </div>
                    <div class="form-group"><label for="new_customer_phone">Phone Number</label><input type="text" id="new_customer_phone" name="phone"></div>
                    <div class="form-group"><label for="new_customer_email">Email Address</label><input type="email" id="new_customer_email" name="email"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary close-modal-btn" data-modal-id="add-customer-modal">Cancel</button>
                <button type="submit" class="btn">Save Customer</button>
            </div>
        </form>
    </div>
</div>

<!-- Sale Success Modal -->
<div class="modal-overlay" id="sale-success-modal">
    <div class="modal-content" style="max-width: 450px;">
        <div class="modal-header">
            <h2 style="color: var(--success-color);"><i class="fa-solid fa-check-circle"></i> Sale Successful</h2>
        </div>
        <div class="modal-body">
            <p>The sale was processed successfully. What would you like to do next?</p>
        </div>
        <div class="modal-footer" style="justify-content: space-between;">
            <button type="button" id="sale-success-no" class="btn btn-secondary">Start New Sale</button>
            <button type="button" id="sale-success-yes" class="btn">View Invoice</button>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const productGrid = document.getElementById('product-grid');
    const productSearch = document.getElementById('product-search');
    const productPagination = document.getElementById('product-pagination');
    const cartItems = document.getElementById('cart-items');
    const categoryFiltersContainer = document.getElementById('category-filters');
    const cartSubtotalSpan = document.getElementById('cart-subtotal');
    const cartTotalSpan = document.getElementById('cart-total');
    const cartDiscountTotalSpan = document.getElementById('cart-discount-total'); // For the calculated discount amount
    const cartItemsJsonInput = document.getElementById('cart-items-json');
    const confirmSaleBtn = document.getElementById('confirm-sale-btn');
    const cartEmptyMessage = document.getElementById('cart-empty-message');
    const cartItemCountBadge = document.getElementById('cart-item-count-badge');
    const modal = document.getElementById('confirmation-modal');
    const closeModalBtn = document.getElementById('close-modal-btn');
    const cancelSaleBtn = document.getElementById('cancel-sale-btn');
    const modalOrderSummary = document.getElementById('modal-order-summary');
    const discountInput = document.getElementById('discount_amount');
    const discountTypeSelect = document.getElementById('discount_type');
    const subtotalRow = document.querySelector('.subtotal-row');
    const discountDisplayRow = document.getElementById('discount-display-row');
    const taxDisplayRow = document.getElementById('tax-display-row');
    const cartTaxTotalSpan = document.getElementById('cart-tax-total');
    const maxDiscountPercentage = parseFloat('<?php echo $APP_SETTINGS['max_discount_percentage'] ?? 5; ?>');
    const currencySymbol = '<?php echo $APP_SETTINGS['currency_symbol'] ?? 'Rs.'; ?>';
    const customerSelect = document.getElementById('customer_id');
    const addNewCustomerBtn = document.getElementById('add-new-customer-btn');
    const addCustomerModal = document.getElementById('add-customer-modal');
    const addCustomerForm = document.getElementById('add-customer-form');
    const addCustomerError = document.getElementById('add-customer-error');
    const clearCartBtn = document.getElementById('clear-cart-btn');
    const useNepaliNumerals = '<?php echo $APP_SETTINGS['use_nepali_numerals'] ?? 'yes'; ?>' === 'yes';

    let cart = [];
    let searchDebounce;
    let currentCategoryId = 0;

    function fetchProducts(page = 1, searchTerm = '', categoryId = 0) {
        productGrid.innerHTML = '<p>Loading products...</p>';
        let url = `ajax_get_products.php?page=${page}&search=${encodeURIComponent(searchTerm)}&category_id=${categoryId}`;
        fetch(url)
        .then(response => response.json())
        .then(data => {
            productGrid.innerHTML = '';
            if (data.products.length === 0) {
                productGrid.innerHTML = '<p>No products found.</p>';
                return;
            }
            data.products.forEach(product => {
                const card = document.createElement('div');
                card.className = 'product-card';
                card.dataset.productId = product.id; // This line was missing

                let specsHtml = '';
                // More robust check for specifications. It must be a non-empty string to be parsed.
                if (product.specifications && typeof product.specifications === 'string' && product.specifications.trim().startsWith('{')) {
                    try {
                        const specs = JSON.parse(product.specifications);
                    
                        // Display first 2 specs directly on card
                        let i = 0;
                        if (typeof specs === 'object' && specs !== null) {
                            for (const [key, value] of Object.entries(specs)) {
                                if (i < 2) {
                                    specsHtml += `<div class="product-card-spec">${key}: ${value}</div>`;
                                }
                                i++;
                            }
                        }
                    } catch (e) {
                        console.error("Invalid JSON in specifications for product ID " + product.id, product.specifications);
                    }
                }

                card.innerHTML = `
                    <div class="product-card-category">${product.brand_name || 'No Brand'}</div>
                    <div class="product-card-name">${product.name}</div>
                    ${specsHtml}
                    <div class="product-card-price nepali-number">${currencySymbol} ${parseFloat(product.sell_price).toFixed(2)}</div>
                `;
                if (product.quantity <= 0) {
                    card.classList.add('out-of-stock');
                    card.title = 'Out of Stock';
                } else {
                    card.addEventListener('click', () => addToCart(product));
                }
                productGrid.appendChild(card);
            });

            // Convert numbers in newly added product cards
            if (useNepaliNumerals) {
                productGrid.querySelectorAll('.nepali-number').forEach(el => {
                    el.textContent = toNepaliDigits(el.textContent);
                });
            }

            // Render pagination
            productPagination.innerHTML = data.pagination_html;

            // Render category filters (only on first load)
            // This should only run if the categories array is present in the data, which is only on the very first page load.
            if (Array.isArray(data.categories) && data.categories.length > 0 && categoryFiltersContainer.children.length === 0) {
                categoryFiltersContainer.innerHTML = ''; // Clear it first to be safe
                // Add an "All" button programmatically to ensure it's always first and consistent.
                const allBtn = document.createElement('button');
                allBtn.className = 'category-filter-btn active';
                allBtn.type = 'button'; // Prevent form submission
                allBtn.dataset.categoryId = '0';
                allBtn.textContent = 'All';
                categoryFiltersContainer.appendChild(allBtn);

                data.categories.forEach(cat => {
                    const btn = document.createElement('button');
                    btn.type = 'button'; // Prevent form submission
                    btn.className = 'category-filter-btn';
                    btn.dataset.categoryId = cat.id;
                    btn.textContent = cat.name;
                    categoryFiltersContainer.appendChild(btn);
                });
            }
        });
    }

    // Event delegation for pagination links
    productPagination.addEventListener('click', function(e) {
        if (e.target.tagName === 'A') {
            e.preventDefault();
            const url = new URL(e.target.href);
            const page = url.searchParams.get('page');
            const searchTerm = productSearch.value;
            if (page) {
                fetchProducts(page, searchTerm, currentCategoryId);
            }
        }
    });

    // Live search with debounce
    productSearch.addEventListener('input', function() {
        clearTimeout(searchDebounce);
        searchDebounce = setTimeout(() => {
            // Reset to page 1 for a new search
            fetchProducts(1, this.value, currentCategoryId); // This line is correct
        }, 300); // 300ms delay
    });

    // Category filter logic
    categoryFiltersContainer.addEventListener('click', function(e) {
        if (e.target.classList.contains('category-filter-btn')) {
            document.querySelectorAll('.category-filter-btn').forEach(btn => btn.classList.remove('active'));
            e.target.classList.add('active');

            currentCategoryId = parseInt(e.target.dataset.categoryId, 10);
            const searchTerm = productSearch.value;

            // Fetch products for the selected category, resetting to page 1
            fetchProducts(1, searchTerm, currentCategoryId);
        }
    });

    function updateProductGridActiveState() {
        document.querySelectorAll('.product-card').forEach(card => {
            const productId = parseInt(card.dataset.productId, 10);
            card.classList.toggle('in-cart', cart.some(item => item.id === productId));
        });
    }
    function addToCart(product) {
        const existingItem = cart.find(item => item.id === product.id);
        if (existingItem) {
            if (existingItem.quantity < product.quantity) {
                existingItem.quantity++;
            } else {
                alert('Cannot add more than available in stock.');
            }
        } else {
            cart.push({
                id: product.id,
                name: product.name,
                brand_name: product.brand_name, // Add brand name to the cart object
                buy_price: parseFloat(product.buy_price),
                price: parseFloat(product.sell_price),
                is_vat_exempt: product.is_vat_exempt, // Add VAT exempt flag
                specifications: product.specifications,
                quantity: 1,
                max_stock: product.quantity
            });
        }
        renderCart();
    }

    function removeFromCart(productId) {
        cart = cart.filter(item => item.id !== productId);
        updateProductGridActiveState(); // Update grid when an item is removed
        renderCart();
    }
    
    function clearCart() {
        if (confirm('Are you sure you want to clear the entire cart?')) {
            cart = [];
            updateProductGridActiveState(); // Update grid when cart is cleared
            renderCart();
        }
    }

    function renderCart() {
        cartItems.innerHTML = '';
        let totalItems = 0;
        let subtotal = 0;
        let taxable_subtotal = 0;
        let non_taxable_subtotal = 0;

        cart.forEach(item => {
            const row = document.createElement('tr');
            const cartItemCard = document.createElement('div');
            cartItemCard.className = 'cart-item-card'; // New class for the card
            const itemTotal = item.price * item.quantity;
            subtotal += itemTotal; // This is the subtotal before any discounts or taxes
            cartItemCard.innerHTML = `
                <div class="item-card-main">
                    <div>
                        <div class="item-name">${item.name}</div>
                        <div class="item-brand">${item.brand_name || 'No Brand'}</div>
                    </div>
                    <a href="#" class="delete-item" data-id="${item.id}" title="Remove Item">&times;</a>
                </div>
                <div class="item-card-controls">
                    <div class="control-group">
                        <label>Qty</label> 
                        <div class="quantity-input-group">
                            <button type="button" class="qty-btn minus" data-id="${item.id}" data-action="decrease">-</button>
                            <input type="number" value="${item.quantity}" min="1" max="${item.max_stock}" data-id="${item.id}" class="cart-quantity">
                            <button type="button" class="qty-btn plus" data-id="${item.id}" data-action="increase">+</button>
                        </div>
                    </div>
                    <div class="control-group rate-group">
                        <label>Rate</label> 
                        <input type="text" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,2})?" value="${item.price.toFixed(2)}" data-id="${item.id}" class="cart-price">
                    </div>
                </div>
                <div class="item-card-footer"><label>Cost</label><span class="item-total">${currencySymbol} ${itemTotal.toFixed(2)}</span></div>
            `;
            cartItems.appendChild(cartItemCard);
            if (item.is_vat_exempt) {
                non_taxable_subtotal += itemTotal;
            } else {
                taxable_subtotal += itemTotal;
            }
            totalItems += item.quantity;
        });

        updateProductGridActiveState();

        if (cart.length === 0) {
            cartEmptyMessage.style.display = 'block';
            cartItemCountBadge.style.display = 'none';
        } else {
            cartEmptyMessage.style.display = 'none';
            cartItemCountBadge.style.display = 'inline-flex';
            cartItemCountBadge.textContent = toNepaliDigits(totalItems);
            if (!useNepaliNumerals) {
                cartItemCountBadge.textContent = totalItems;
            }
            cartItemCountBadge.classList.add('animate');
            setTimeout(() => cartItemCountBadge.classList.remove('animate'), 300);
        }
        
        // --- All financial calculations happen here ---
        const discountValue = parseFloat(discountInput.value) || 0;
        const discountType = discountTypeSelect.value; // 'percentage' or 'amount'
        let discountAmount = 0;
        const maxDiscountAmount = (subtotal * maxDiscountPercentage) / 100;

        if (discountType === 'percentage') {
            if (discountValue > maxDiscountPercentage) {
                showToast(`Discount cannot exceed ${maxDiscountPercentage}%. It has been adjusted.`, true);
                discountInput.value = maxDiscountPercentage;
                discountAmount = maxDiscountAmount;
            } else {
                discountAmount = (subtotal * discountValue) / 100;
            }
        } else { // amount
            if (discountValue > maxDiscountAmount) {
                showToast(`Discount cannot exceed 5% of subtotal (${currencySymbol} ${maxDiscountAmount.toFixed(2)}). It has been adjusted.`, true);
                discountInput.value = maxDiscountAmount.toFixed(2);
                discountAmount = maxDiscountAmount;
            } else {
                discountAmount = discountValue;
            }
        }

        if (discountAmount > 0) {
            cartDiscountTotalSpan.textContent = `- ${currencySymbol} ${discountAmount.toFixed(2)}`;
            discountDisplayRow.style.display = 'flex';
        } else {
            discountDisplayRow.style.display = 'none';
        }

        const subtotalAfterDiscount = subtotal - discountAmount; // This is the base for tax calculation

        // --- Tax Calculation ---
        const taxRate = parseFloat('<?php echo $APP_SETTINGS['default_tax_rate'] ?? 0; ?>');
        let taxAmount = 0;
        if (taxRate > 0 && subtotal > 0) {
            // Calculate the taxable portion of the subtotal *after* the discount has been proportionally applied.
            const taxablePortionOfSubtotal = (taxable_subtotal / subtotal) * subtotalAfterDiscount;
            taxAmount = taxablePortionOfSubtotal * (taxRate / 100);

            cartTaxTotalSpan.textContent = `+ ${currencySymbol} ${taxAmount.toFixed(2)}`;
            taxDisplayRow.style.display = 'flex';
        } else {
            taxDisplayRow.style.display = 'none';
        }

        const grandTotal = subtotalAfterDiscount + taxAmount;

        cartSubtotalSpan.textContent = `${currencySymbol} ${subtotal.toFixed(2)}`;
        cartTotalSpan.textContent = `${currencySymbol} ${grandTotal.toFixed(2)}`;

        if (useNepaliNumerals) {
            // Only convert elements that still have the nepali-number class, like the badge
            document.querySelectorAll('.nepali-number').forEach(el => el.textContent = toNepaliDigits(el.textContent));
        }
        cartItemsJsonInput.value = JSON.stringify(cart);
    }

    // Event delegation for dynamic elements
    cartItems.addEventListener('click', function(e) {
        if (e.target.classList.contains('delete-item')) {
            e.preventDefault();
            const productId = parseInt(e.target.getAttribute('data-id'));
            removeFromCart(productId);
        }
        if (e.target.classList.contains('qty-btn')) {
            e.preventDefault();
            const productId = parseInt(e.target.dataset.id);
            const action = e.target.dataset.action;
            const item = cart.find(i => i.id === productId);
            if (item) {
                if (action === 'increase' && item.quantity < item.max_stock) {
                    item.quantity++;
                } else if (action === 'decrease' && item.quantity > 1) {
                    item.quantity--;
                }
                renderCart();
            }
        }

    });

    cartItems.addEventListener('change', function(e) {
        if (e.target.classList.contains('cart-quantity')) {
            const productId = parseInt(e.target.getAttribute('data-id'));
            const newQuantity = parseInt(e.target.value);
            const inputElement = e.target;
            const item = cart.find(i => i.id === productId);

            if (item && newQuantity > 0) {
                if (newQuantity > item.max_stock) {
                    inputElement.classList.add('invalid-input');
                    alert(`Cannot add more than the available stock of ${item.max_stock}.`);
                    inputElement.value = item.quantity; // Revert to previous valid quantity
                    return; // Stop further processing
                }
                inputElement.classList.remove('invalid-input');
                item.quantity = newQuantity;
            }
            renderCart();
        } else if (e.target.classList.contains('cart-price')) {
            const productId = parseInt(e.target.getAttribute('data-id'));
            const newPrice = parseFloat(e.target.value);
            const item = cart.find(i => i.id === productId);
            if (item) {
                // --- Margin Check ---
                const profit = newPrice - item.buy_price;
                const margin = (profit / newPrice) * 100;

                if (margin < 15 && newPrice > 0) {
                    alert(`Profit margin is less than 15% at this price. Please adjust.`);
                    e.target.value = item.price.toFixed(2); // Revert price
                } else {
                    item.price = newPrice;
                }
            }
            renderCart();
        }
    });
    // Recalculate total when discount is changed
    discountInput.addEventListener('input', renderCart);
    discountTypeSelect.addEventListener('change', renderCart);
    
    // Clear cart button
    clearCartBtn.addEventListener('click', clearCart);

    // --- New Customer Modal Logic ---
    addNewCustomerBtn.addEventListener('click', function() {
        addCustomerModal.classList.add('active');
    });

    function closeCustomerModal() {
        addCustomerModal.classList.remove('active');
        addCustomerForm.reset();
        addCustomerError.style.display = 'none';
    }

    addCustomerModal.querySelectorAll('.close-modal-btn').forEach(btn => {
        btn.addEventListener('click', closeCustomerModal);
    });

    addCustomerForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const customerNameInput = document.getElementById('new_customer_name');
        if (!customerNameInput.value.trim()) {
            addCustomerError.textContent = 'Customer name is required.';
            addCustomerError.style.display = 'block';
            return;
        }

        const formData = new FormData(addCustomerForm);

        fetch('ajax_add_customer.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Create a new option element
                const newOption = new Option(data.customer.name, data.customer.id, true, true);
                // Append it to the select2 and trigger change
                $('.customer-select').append(newOption).trigger('change');
                
                // Close modal and show success message
                closeCustomerModal();
                // You might want a toast notification here instead of an alert
                alert('Customer added successfully!');
            } else {
                addCustomerError.textContent = data.message || 'An unknown error occurred.';
                addCustomerError.style.display = 'block';
            }
        })
        .catch(error => {
            addCustomerError.textContent = 'A network error occurred. Please try again.';
            addCustomerError.style.display = 'block';
            console.error('Error:', error);
        });
    });

    // Initialize Select2 for the customer dropdown
    $('.customer-select').select2({
        placeholder: "Select a customer",
        dropdownParent: $('.customer-select-wrapper') // Fix for search inside modal
    }).val('<?php echo $APP_SETTINGS['default_customer_id'] ?? ''; ?>').trigger('change'); // Set default customer

    // --- Modal Logic ---
    confirmSaleBtn.addEventListener('click', function() {
        if (cart.length === 0) {
            alert('Please add items to the cart first.');
            return;
        }

        // Populate modal with summary
        let summaryHtml = '<table class="styled-table"><thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead><tbody>';
        let grandTotal = 0;
        const discountValue = parseFloat(discountInput.value) || 0;
        let discountAmount = 0;
        let discountLabel = '';
        if (discountTypeSelect.value === 'percentage') {
            discountLabel = `(${discountValue}%)`;
        }

        cart.forEach(item => {
            const itemTotal = item.price * item.quantity;
            grandTotal += itemTotal;
            summaryHtml += `
                <tr>
                    <td>${item.name}</td> 
                    <td style="text-align:center;">${item.quantity}</td>
                    <td style="text-align:right;">${currencySymbol} ${item.price.toFixed(2)}</td>
                    <td style="text-align:right;">${currencySymbol} ${itemTotal.toFixed(2)}</td>
                </tr>
            `;
        });

        if (discountTypeSelect.value === 'percentage') {
            discountAmount = (grandTotal * discountValue) / 100; 
        } else {
            discountAmount = discountValue;
        }

        summaryHtml += `</tbody></table>`;
        summaryHtml += `<div class="payment-summary-row" style="margin-top: 10px;">
                            <span class="summary-label">Subtotal</span> 
                            <span class="summary-value">${currencySymbol} ${grandTotal.toFixed(2)}</span>
                        </div>`;
        if (discountAmount > 0) {
            summaryHtml += `<div class="payment-summary-row">
                                <span class="summary-label" style="color: var(--danger-color);">Discount ${discountLabel}</span> 
                                <span class="summary-value" style="color: var(--danger-color);">- ${currencySymbol} ${discountAmount.toFixed(2)}</span>
                            </div>`;
        }

        const subtotalAfterDiscount = grandTotal - discountAmount; // Taxable amount
        const taxRate = parseFloat('<?php echo $APP_SETTINGS['default_tax_rate'] ?? 0; ?>');
        
        // --- FIX: Calculate taxableSubtotal in JavaScript instead of using a non-existent PHP variable ---
        let taxableSubtotalJS = 0;
        cart.forEach(item => {
            if (!item.is_vat_exempt) {
                taxableSubtotalJS += item.price * item.quantity;
            }
        });

        let taxAmount = 0;
        // Replicate the PHP tax logic in JS for the modal display
        const taxablePortionOfSubtotal = (grandTotal > 0) ? (taxableSubtotalJS / grandTotal) * subtotalAfterDiscount : 0;
        if (taxRate > 0) {
            taxAmount = taxablePortionOfSubtotal * (taxRate / 100);
            const taxLabel = useNepaliNumerals ? toNepaliDigits(taxRate) : taxRate;
            summaryHtml += `<div class="payment-summary-row">
                                <span class="summary-label" style="color: var(--secondary-color);">Tax (${taxLabel}%)</span>
                                <span class="summary-value" style="color: var(--secondary-color);">+ ${currencySymbol} ${taxAmount.toFixed(2)}</span>
                            </div>`;
        }
        const finalTotal = subtotalAfterDiscount + taxAmount;

        summaryHtml += `<div class="sale-total" style="font-size: 1.2em; text-align: right; padding-top: 10px; margin-top: 10px; background: none; color: var(--text-primary);">Grand Total: ${currencySymbol} ${finalTotal.toFixed(2)}</div>`;
        modalOrderSummary.innerHTML = summaryHtml;
        if (useNepaliNumerals) {
            modalOrderSummary.querySelectorAll('.nepali-number').forEach(el => {
                el.textContent = toNepaliDigits(el.textContent);
            });
        }

        modal.classList.add('active');
    });

    function closeModal() {
        modal.classList.remove('active');
    }

    closeModalBtn.addEventListener('click', closeModal);
    cancelSaleBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', function(e) {
        if (e.target === modal) {
            closeModal();
        }
    });

    // Initial load
    fetchProducts();
    if (useNepaliNumerals) {
        document.querySelectorAll('.nepali-number').forEach(el => {
            el.textContent = toNepaliDigits(el.textContent);
        });
    }
    renderCart(); // Call renderCart on initial load to show the empty message
});

// Check for sale success on page load and show confirmation dialog
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('sale_success') && urlParams.get('sale_success') == '1') {
        const invoiceId = urlParams.get('invoice_id');
        if (invoiceId) {
            const saleSuccessModal = document.getElementById('sale-success-modal');
            const viewInvoiceBtn = document.getElementById('sale-success-yes');
            const newSaleBtn = document.getElementById('sale-success-no');

            if (saleSuccessModal && viewInvoiceBtn && newSaleBtn) {
                // Show the modal
                saleSuccessModal.classList.add('active');

                // "Yes" button listener
                viewInvoiceBtn.onclick = function() {
                    window.location.href = 'invoice.php?id=' + invoiceId;
                };

                // "No" button listener
                newSaleBtn.onclick = function() {
                    saleSuccessModal.classList.remove('active');
                    // Remove the query parameters from the URL without reloading
                    window.history.replaceState({}, document.title, window.location.pathname);
                };
            }
        }
    }
});
</script>

<?php
include 'includes/footer.php';
?>