<?php
include 'includes/header.php';

// Check for a toast message from a redirect
if (isset($_SESSION['toast_message'])) {
    $toast_message = $_SESSION['toast_message'];
    unset($_SESSION['toast_message']);
} else {
    $toast_message = null;
}

$sale_id = isset($_GET['sale_id']) ? (int)$_GET['sale_id'] : 0;
$sale_details = null;
$sale_items = [];
$previously_returned_items = []; // To track what's already been returned

// Fetch sale details if an ID is provided
if ($sale_id > 0) {
    $stmt = $conn->prepare("
        SELECT s.id, s.sale_date, s.total_amount, s.discount_amount, c.name as customer_name
        FROM sales s
        LEFT JOIN customers c ON s.customer_id = c.id
        WHERE s.id = ?
    ");
    $stmt->bind_param("i", $sale_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $sale_details = $result->fetch_assoc();

        // Fetch all returnable items from the original sale
        $items_stmt = $conn->prepare("
            SELECT si.product_id, p.name, si.quantity, si.price_per_unit, 0 as is_exchange_item
            FROM sale_items si
            JOIN products p ON si.product_id = p.id
            WHERE si.sale_id = ?
        ");
        $items_stmt->bind_param("i", $sale_id);
        $items_stmt->execute();
        $items_result = $items_stmt->get_result();
        while ($row = $items_result->fetch_assoc()) {
            $sale_items[] = $row;
        }


        // Check for any previous returns for this sale using the credit notes tables
        $prev_return_stmt = $conn->prepare("
            SELECT cni.product_id, SUM(cni.quantity) as returned_qty
            FROM credit_note_items cni
            JOIN credit_notes cn ON cni.credit_note_id = cn.id
            WHERE cn.original_sale_id = ? AND cn.status != 'rejected'
            GROUP BY cni.product_id 
        ");
        $prev_return_stmt->bind_param("i", $sale_id);
        $prev_return_stmt->execute();
        $prev_return_result = $prev_return_stmt->get_result();
        while ($row = $prev_return_result->fetch_assoc()) {
            $previously_returned_items[$row['product_id']] = $row['returned_qty'];
        }
    } else {
        if ($sale_id > 0) {
            $toast_message = ['message' => 'Sale with the specified ID was not found.', 'error' => true];
        }
    }
}

?>

<div class="card">
    <h2>Process a Return</h2>
    <p>Enter the original invoice number to begin a return or exchange.</p>
    <form action="returns.php" method="get" class="form-grid" style="grid-template-columns: 1fr auto; align-items: end; max-width: 500px;">
        <div class="form-group">
            <label for="sale_id">Enter Original Invoice Number</label>
            <input type="number" name="sale_id" id="sale_id" value="<?php echo $sale_id > 0 ? $sale_id : ''; ?>" required>
        </div>
        <div class="form-actions" style="margin-top: 0;">
            <button type="submit" class="btn">Find Invoice</button>
        </div>
    </form>
</div>

<?php if ($sale_details && !empty($sale_items)): ?>
<div class="card">
    <h2>Return Items from Invoice #<?php echo $sale_details['id']; ?></h2>
    <p><strong>Customer:</strong> <?php echo htmlspecialchars($sale_details['customer_name'] ?? 'Walk-in'); ?> | <strong>Sale Date:</strong> <?php echo date("Y-m-d", strtotime($sale_details['sale_date'])); ?></p>

    <?php if (!empty($previously_returned_items)): ?>
        <div class="info-message" style="background-color: #fff3cd; color: #856404; border-color: #ffeeba; margin-bottom: 20px; padding: 15px; border: 1px solid; border-radius: 5px;">
            <h4 style="margin-top: 0; color: #856404;"><i class="fa-solid fa-info-circle"></i> Note: Some items from this invoice have been returned previously.</h4>
            <p>The "Return Qty" fields below have been adjusted to prevent returning more items than were originally purchased.</p>
        </div>
    <?php endif; ?>

    <form action="actions/process_return.php" method="post">
        <input type="hidden" name="original_sale_id" value="<?php echo $sale_details['id']; ?>">
        <div class="form-section">
            <div class="returns-layout">
                <div class="returns-table-container">
                    <table class="styled-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th style="width: 120px; text-align: center;">Original Qty</th>
                                <th style="width: 120px; text-align: center;">Return Qty</th>
                                <th style="width: 180px; text-align: center;">Reason</th>
                                <th style="text-align: right; width: 150px;">Credit Price (Unit)</th>
                                <th style="text-align: right; width: 150px;">Credit Subtotal</th>

                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sale_items as $index => $item): ?>
                            <?php
                                $total_already_returned = $previously_returned_items[$item['product_id']] ?? 0;
                                $max_returnable = $item['quantity'] - $total_already_returned; 
                            ?>
                            <tr class="return-item-row" data-product-id="<?php echo $item['product_id']; ?>" data-original-price="<?php echo $item['price_per_unit']; ?>">
                                <td>
                                    <?php echo htmlspecialchars($item['name']); ?>
                                </td>
                                <td style="text-align: center;"><?php echo $item['quantity']; ?></td>
                                <td style="text-align: center;">
                                    <input type="hidden" name="product_id[]" value="<?php echo $item['product_id']; ?>">
                                    <input type="number" name="return_qty[]" class="form-control return-qty-input" value="0" min="0" max="<?php echo $max_returnable; ?>" <?php echo $max_returnable <= 0 ? 'disabled' : ''; ?>>
                                    <!-- These hidden fields are now part of the return section -->
                                    <input type="hidden" name="return_price[]" class="return-price-input" value="<?php echo number_format($item['price_per_unit'], 2, '.', ''); ?>">
                                    <input type="hidden" name="return_type[]" class="return-type-input" value="refund"> <!-- Will be updated by JS if new items are added -->
                                </td>
                                <td style="text-align: center;">
                                    <select name="item_reason[]" class="form-control item-reason-select"><option value="Faulty Item">Faulty Item</option><option value="Personal Reason">Personal Reason</option></select>
                                </td>
                                <td style="text-align: right;">
                                    Rs. <?php echo number_format($item['price_per_unit'], 2); ?>
                                </td>
                                <td style="text-align: right;" class="return-subtotal">
                                    Rs. 0.00
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="return-summary-container">
                    <h3>Return Summary</h3>
                    <div class="summary-item">
                        <span>Total Credit from Returns:</span>
                        <span id="summary-returned-value">Rs. 0.00</span>
                    </div>
                    <div class="summary-item">
                        <span>Total Cost of New Items:</span>
                        <span id="summary-exchanged-value">Rs. 0.00</span>
                    </div>
                    <div class="summary-total" id="summary-net-total-container">
                        <span id="summary-net-label">Net Refund Due:</span>
                        <span id="summary-net-refund">Rs. 0.00</span>
                    </div>
                </div>
            </div>

            <!-- New Section for Adding Exchange Items -->
            <div class="form-section" style="margin-top: 30px; border-top: 1px solid var(--border-color); padding-top: 20px;">
                <h3>Add New Items for Exchange</h3>
                <div class="form-actions" style="margin-top: 0; justify-content: flex-start;">
                    <button type="button" id="open-exchange-modal-btn" class="btn"><i class="fa-solid fa-plus"></i> Add Items to Exchange</button>
                </div>
                <table class="styled-table" id="new-items-table" style="display: none; margin-top: 20px;">
                    <thead>
                        <tr>
                            <th>New Product</th>
                            <th style="width: 120px; text-align: center;">Quantity</th>
                            <th style="width: 150px; text-align: right;">Price (Unit)</th>
                            <th style="width: 150px; text-align: right;">Subtotal</th>
                            <th style="width: 80px; text-align: center;">Action</th>
                        </tr>
                    </thead>
                    <tbody id="new-items-tbody">
                        <!-- New items will be added here by JavaScript -->
                    </tbody>
                </table>
                <div id="no-new-items-placeholder" style="text-align: center; padding: 20px; color: var(--text-secondary); border: 2px dashed var(--border-color); border-radius: 5px; margin-top: 20px;">
                    No new items added for exchange.
                </div>
            </div>

        </div>

        <div class="form-section">
            <label for="return_remarks">Remarks (Optional)</label>
            <textarea name="return_remarks" id="return_remarks" rows="3" placeholder="Add any notes about this return, e.g., customer reason, item condition, etc."></textarea>
        </div>

        <div class="form-actions">
            <button type="submit" name="process_return" class="btn btn-danger">Create Credit Note</button>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- Exchange Product Selection Modal -->
<div class="modal-overlay" id="exchange-modal">
    <div class="modal-content" style="max-width: 95vw; width: 1400px; height: 90vh; display: flex; flex-direction: column;">
        <div class="modal-header">
            <h2>Select Items for Exchange</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <div class="modal-body" style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px; flex-grow: 1; min-height: 0;">
            <!-- Left side: Product Grid -->
            <div class="product-grid-container" style="height: auto; padding: 0; border: none; box-shadow: none;">
                <div class="product-search-header">
                    <i class="fa-solid fa-search"></i>
                    <input type="text" id="exchange-product-search" class="form-control" placeholder="Search products by name or SKU...">
                </div>
                <div id="exchange-product-grid" style="grid-template-columns: repeat(3, 1fr);"></div>
                <div id="exchange-product-pagination"></div>
            </div>
            <!-- Right side: Mini Cart -->
            <div class="sale-summary-wrapper" style="width: 100%; height: 100%; box-shadow: none; border-left: 1px solid var(--border-color); border-radius: 0;">
                <div class="summary-main-content">
                    <div class="summary-static-content" style="padding-top: 0;"><h3 class="summary-title">New Items</h3></div>
                    <div class="summary-cart-items-container" id="exchange-cart-items"></div>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary close-modal-btn">Cancel</button>
            <button type="button" id="confirm-exchange-items-btn" class="btn btn-primary">Add Selected Items</button>
        </div>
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
    const exchangeModal = document.getElementById('exchange-modal');
    const openModalBtn = document.getElementById('open-exchange-modal-btn');
    const exchangeProductGrid = document.getElementById('exchange-product-grid');
    const exchangePagination = document.getElementById('exchange-product-pagination');
    const exchangeSearchInput = document.getElementById('exchange-product-search');
    const exchangeCartContainer = document.getElementById('exchange-cart-items');
    const confirmExchangeBtn = document.getElementById('confirm-exchange-items-btn');

    let modalCart = [];
    let searchDebounce;

    // --- Modal Opening/Closing ---
    if (openModalBtn) {
        openModalBtn.addEventListener('click', () => {
            exchangeModal.classList.add('active');
            fetchExchangeProducts();
        });
    }

    function closeModal() {
        exchangeModal.classList.remove('active');
        modalCart = []; // Clear the temporary cart when modal is closed
        renderModalCart(); // Clear the display
    }

    exchangeModal.querySelectorAll('.close-modal-btn').forEach(btn => btn.addEventListener('click', closeModal));
    exchangeModal.addEventListener('click', e => { if (e.target === exchangeModal) closeModal(); });

    // --- Product Fetching and Display in Modal ---
    function fetchExchangeProducts(page = 1, searchTerm = '') {
        exchangeProductGrid.innerHTML = '<p>Loading products...</p>';
        fetch(`ajax_get_products.php?page=${page}&search=${searchTerm}&limit=9`)
            .then(response => response.json())
            .then(data => {
                exchangeProductGrid.innerHTML = '';
                if (data.products.length === 0) {
                    exchangeProductGrid.innerHTML = '<p>No products found.</p>';
                    return;
                }
                data.products.forEach(product => {
                    const card = document.createElement('div');
                    card.className = 'product-card';
                    card.innerHTML = `
                        <div class="product-card-category">${product.category_name || 'Uncategorized'}</div>
                        <div class="product-card-name">${product.name}</div>
                        <div class="product-card-price">Stock: ${product.quantity} | Rs. ${product.sell_price}</div>
                    `;
                    if (product.quantity > 0) {
                        card.addEventListener('click', () => addProductToModalCart(product));
                    } else {
                        card.classList.add('out-of-stock');
                    }
                    exchangeProductGrid.appendChild(card);
                });
                exchangePagination.innerHTML = data.pagination_html;
            });
    }

    exchangeSearchInput.addEventListener('input', function() {
        clearTimeout(searchDebounce);
        searchDebounce = setTimeout(() => fetchExchangeProducts(1, this.value), 300);
    });

    exchangePagination.addEventListener('click', function(e) {
        if (e.target.tagName === 'A') {
            e.preventDefault();
            const url = new URL(e.target.href);
            const page = url.searchParams.get('page');
            if (page) fetchExchangeProducts(page, exchangeSearchInput.value);
        }
    });

    // --- Modal Cart Logic ---
    function addProductToModalCart(product) {
        const existingItem = modalCart.find(item => item.id === product.id);
        if (existingItem) {
            if (existingItem.quantity < product.quantity) existingItem.quantity++;
            else showToast('Cannot add more than available stock.', true);
        } else {
            modalCart.push({ id: product.id, name: product.name, price: product.sell_price, quantity: 1, max_stock: product.quantity });
        }
        renderModalCart();
    }

    function renderModalCart() {
        exchangeCartContainer.innerHTML = '';
        if (modalCart.length === 0) {
            exchangeCartContainer.innerHTML = `<div id="cart-empty-message" style="text-align: center; padding: 40px 20px; color: var(--text-secondary);"><i class="fa-solid fa-cart-plus" style="font-size: 3em; margin-bottom: 15px;"></i><p>Select products from the left to add them here.</p></div>`;
            return;
        }
        modalCart.forEach(item => {
            const itemCard = document.createElement('div');
            itemCard.className = 'cart-item-card';
            itemCard.innerHTML = `
                <div class="item-card-main">
                    <div class="item-name">${item.name}</div>
                    <a href="#" class="delete-item" data-id="${item.id}" title="Remove Item">&times;</a>
                </div>
                <div class="item-card-controls">
                    <div class="control-group">
                        <label>Qty</label>
                        <input type="number" value="${item.quantity}" min="1" max="${item.max_stock}" data-id="${item.id}" class="cart-quantity modal-cart-qty">
                    </div>
                    <div class="control-group rate-group"><label>Total</label><span class="item-total">Rs. ${(item.price * item.quantity).toFixed(2)}</span></div>
                </div>`;
            exchangeCartContainer.appendChild(itemCard);
        });
    }

    function addNewItemRow(product) {
        const newItemsTable = document.getElementById('new-items-table');
        const newItemsTbody = document.getElementById('new-items-tbody');
        const placeholder = document.getElementById('no-new-items-placeholder');

        newItemsTable.style.display = '';
        placeholder.style.display = 'none';

        const newRow = document.createElement('tr');
        newRow.className = 'new-item-row';
        newRow.dataset.productId = product.id;
        newRow.dataset.price = product.price; // Use price from the modal cart item

        newRow.innerHTML = `
            <td>
                ${product.name}
                <input type="hidden" name="exchange_product_id[]" value="${product.id}">
            </td>
            <td style="text-align: center;">
                <input type="number" name="exchange_qty[]" class="form-control new-item-qty" value="${product.quantity}" min="1" max="${product.max_stock}">
            </td>
            <td style="text-align: right;">Rs. ${parseFloat(product.price).toFixed(2)}</td>
            <td style="text-align: right;" class="new-item-subtotal">Rs. ${parseFloat(product.price).toFixed(2)}</td>
            <td style="text-align: center;">
                <button type="button" class="btn btn-small btn-danger remove-new-item-btn">&times;</button>
            </td>
        `;
        newItemsTbody.appendChild(newRow);
        updateReturnSummary();
    }
    
    // --- Event Handlers ---
    exchangeCartContainer.addEventListener('click', function(e) {
        if (e.target.classList.contains('delete-item')) {
            e.preventDefault();
            const productId = parseInt(e.target.dataset.id);
            modalCart = modalCart.filter(item => item.id !== productId);
            renderModalCart();
        }
    });

    exchangeCartContainer.addEventListener('input', function(e) {
        if (e.target.classList.contains('modal-cart-qty')) {
            const productId = parseInt(e.target.dataset.id);
            const newQty = parseInt(e.target.value);
            const item = modalCart.find(i => i.id === productId);
            if (item && newQty > 0 && newQty <= item.max_stock) {
                item.quantity = newQty;
            }
            renderModalCart();
        }
    });


    // Event delegation for dynamically added elements
    document.getElementById('new-items-tbody').addEventListener('click', function(e) {
        if (e.target.classList.contains('remove-new-item-btn')) {
            e.target.closest('tr').remove();
            updateReturnSummary();
            
            const newItemsTbody = document.getElementById('new-items-tbody');
            if (newItemsTbody.children.length === 0) {
                document.getElementById('new-items-table').style.display = 'none';
                document.getElementById('no-new-items-placeholder').style.display = 'block';
            }
        }
    });

    document.getElementById('new-items-tbody').addEventListener('input', function(e) {
        if (e.target.classList.contains('new-item-qty')) {
            const row = e.target.closest('tr');
            const qty = parseInt(e.target.value) || 0;
            const price = parseFloat(row.dataset.price) || 0;
            const subtotal = qty * price;
            row.querySelector('.new-item-subtotal').textContent = `Rs. ${subtotal.toFixed(2)}`;
            updateReturnSummary();
        }
    });

    document.querySelectorAll('.return-qty-input').forEach(input => {
        input.addEventListener('input', function() {
            const row = this.closest('tr');
            const qty = parseInt(this.value) || 0;
            const price = parseFloat(row.querySelector('.return-price-input').value) || 0;
            const subtotal = qty * price;
            row.querySelector('.return-subtotal').textContent = `Rs. ${subtotal.toFixed(2)}`;
            updateReturnSummary();
        });
    });

    confirmExchangeBtn.addEventListener('click', function() {
        // Clear existing new items before adding new ones
        document.getElementById('new-items-tbody').innerHTML = '';
        modalCart.forEach(item => {
            addNewItemRow(item);
        });
        closeModal();
    });

    function updateReturnSummary() {
        let totalReturnedValue = 0;
        let totalExchangedValue = 0;

        document.querySelectorAll('.return-item-row').forEach(row => {
            const returnQty = parseInt(row.querySelector('.return-qty-input').value) || 0;
            if (returnQty > 0) {
                const returnPrice = parseFloat(row.dataset.originalPrice) || 0;
                totalReturnedValue += returnQty * returnPrice;
            }
        });

        document.querySelectorAll('.new-item-row').forEach(row => {
            const qty = parseInt(row.querySelector('.new-item-qty').value) || 0;
            const price = parseFloat(row.dataset.price) || 0;
            totalExchangedValue += qty * price;
        });

        // Update the hidden 'return_type' fields based on whether new items exist
        const isExchange = totalExchangedValue > 0;
        document.querySelectorAll('.return-type-input').forEach(input => {
            input.value = isExchange ? 'exchange' : 'refund';
        });

        document.getElementById('summary-returned-value').textContent = `Rs. ${totalReturnedValue.toFixed(2)}`;
        document.getElementById('summary-exchanged-value').textContent = `Rs. ${totalExchangedValue.toFixed(2)}`;

        const netDifference = totalReturnedValue - totalExchangedValue;
        const netRefundLabel = document.getElementById('summary-net-label');
        const netRefundSpan = document.getElementById('summary-net-refund');

        if (netDifference < 0) {
            netRefundLabel.textContent = 'Amount to Collect:';
            netRefundSpan.textContent = `Rs. ${Math.abs(netDifference).toFixed(2)}`;
        } else {
            netRefundLabel.textContent = 'Net Refund Due:';
            netRefundSpan.textContent = `Rs. ${netDifference.toFixed(2)}`;
        }
    }

    updateReturnSummary();
});
</script>