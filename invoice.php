<?php
// This file now primarily acts as a redirector to the PDF generator.
// We must handle the redirect *before* any HTML output is sent.
// We only need the db connection to start the session for security.
require_once 'includes/db.php';

$sale_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Redirect to the PDF generation page.
if ($sale_id > 0) {
    header('Location: generate_invoice_pdf.php?id=' . $sale_id, true, 302);
    exit();
}

include 'includes/header.php';

if ($sale_id <= 0) {
    echo "<h1>Invalid Sale ID</h1>";
    include 'includes/footer.php';
    exit();
}

// The SaleRepository file is not available, so we will perform the query directly here.
// This also allows us to add the missing 'status' column to the SELECT statement.
$sale_stmt = $conn->prepare("
    SELECT s.*, c.name as customer_name, c.address, u.full_name as user_name
    FROM sales s
    LEFT JOIN customers c ON s.customer_id = c.id
    JOIN users u ON s.user_id = u.id
    WHERE s.id = ?
");
$sale_stmt->bind_param("i", $sale_id);
$sale_stmt->execute();
$sale = $sale_stmt->get_result()->fetch_assoc();

// We will also need the SaleRepository for other functions, so we'll require it here.
require_once 'includes/SaleRepository.php';
$saleRepo = new SaleRepository($conn);

if (!$sale) {
    echo "<h1>Sale Not Found</h1>";
    include 'includes/footer.php';
    exit();
}

// Fetch sale items
$sale_items = $saleRepo->findItemsForSale($sale_id);

// Check for amended invoice links
$amended_from_id = $sale['amended_from_sale_id'] ?? null;
$amended_to_id = $sale['amended_to_sale_id'] ?? null;

?>

<div class="vat-invoice-container">
    <div class="vat-invoice-box">
        <div class="vat-invoice-header">
            <div class="shop-logo-name">
                <strong><?php echo htmlspecialchars($APP_SETTINGS['shop_name'] ?? 'PC Shop'); ?></strong><br>
                <?php echo htmlspecialchars($APP_SETTINGS['shop_address'] ?? 'City, Nepal'); ?>
            </div>
            <div class="vat-title">
                कर बिजक (VAT INVOICE)
            </div>

        <?php if ($amended_from_id && isset($sale['payment_method'])): ?>
            <div class="invoice-payment-notice">
                <i class="fa-solid fa-money-check-dollar"></i>
                Settlement for this exchange was handled via <strong><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $sale['payment_method']))); ?></strong>.
            </div>
        <?php endif; ?>

        <div class="vat-party-details">
            <div class="seller-details">
                <p><strong>Seller's Name:</strong> <?php echo htmlspecialchars($APP_SETTINGS['shop_name'] ?? 'PC Shop'); ?></p>
                <p><strong>Seller's PAN:</strong> <?php echo htmlspecialchars($APP_SETTINGS['shop_pan'] ?? 'XXXXXXXXX'); ?></p>
            </div>
            <div class="invoice-details">
                <p><strong>Invoice No:</strong> <?php echo htmlspecialchars($sale['invoice_number'] ?? $sale['id']); ?></p>
                <p><strong>Date:</strong> <?php echo date("Y-m-d", strtotime($sale['sale_date'])); ?></p>
            </div>
            <div class="buyer-details">
                <p><strong>Buyer's Name:</strong> <?php echo htmlspecialchars($sale['customer_name'] ?: ($sale['walkin_customer_name'] ?: 'Walk-in Customer')); ?></p>
                <p><strong>Buyer's PAN:</strong> <?php echo htmlspecialchars($sale['pan_vat'] ?? 'N/A'); ?></p>
                <p><strong>Address:</strong> <?php echo htmlspecialchars($sale['address'] ?? 'N/A'); ?></p>
            </div>
        </div>

        <table class="styled-table invoice-items-table">
            <thead>
                <tr>
                    <th style="width: 5%;">S.N.</th>
                    <th>Particulars</th>
                    <th style="width: 10%;">Qty</th>
                    <th style="width: 15%;">Rate</th>
                    <th style="width: 20%;">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $sn = 1;
                $sub_total_for_display = 0; // This is just for display before discount
                $taxable_subtotal = 0;
                $non_taxable_subtotal = 0;
                foreach ($sale_items as $item): 
                    $item_total = $item['price_per_unit'] * $item['quantity'];
                    $sub_total_for_display += $item_total;

                    $is_vat_exempt = $item['is_vat_exempt'] ?? 0;
                    if ($is_vat_exempt) {
                        $non_taxable_subtotal += $item_total;
                    } else {
                        $taxable_subtotal += $item_total;
                    }
                ?>
                    <tr>
                        <td><?php echo $sn++; ?>.</td>
                        <td><?php echo htmlspecialchars($item['name']); ?></td>
                        <td style="text-align: center;"><?php echo $item['quantity']; ?></td>
                        <td style="text-align: right;"><?php echo format_nepali_currency($item['price_per_unit']); ?></td>
                        <td style="text-align: right;"><?php echo format_nepali_currency($item_total); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="vat-summary-section">
            <div class="amount-in-words">
                <strong>Amount in Words:</strong> <?php echo numberToWords($sale['total_amount']); ?> Rupees Only.
            </div>
            <div class="vat-totals">
                <?php
                    // --- Replicate the calculation logic from sales.php for accurate display ---
                    $discount = $sale['discount_amount'];
                    // $grand_total = $sale['total_amount']; // The final amount stored in the DB. We will recalculate for display to be sure.
                    $tax_rate = (float)($APP_SETTINGS['default_tax_rate'] ?? 0);

                    // Subtotal before discount is what we already calculated: $sub_total_for_display
                    $subtotal_after_discount = $sub_total_for_display - $discount;
                    
                    // Calculate the taxable portion of the subtotal *after* the discount has been proportionally applied.
                    $taxable_portion_of_subtotal = 0;
                    if ($sub_total_for_display > 0) { // Avoid division by zero
                        $taxable_portion_of_subtotal = ($taxable_subtotal / $sub_total_for_display) * $subtotal_after_discount;
                    }
                    $vat_amount = $taxable_portion_of_subtotal * ($tax_rate / 100);
                    $taxable_amount = $subtotal_after_discount; // For display, taxable amount is the subtotal after discount
                    $grand_total = $subtotal_after_discount + $vat_amount; // Correctly calculate the grand total for display
                ?>
                <div class="vat-total-item">
                    <span>Sub Total</span>
                    <span><?php echo format_nepali_currency($sub_total_for_display); ?></span>
                </div>
                <div class="vat-total-item">
                    <span>Discount</span>
                    <span><?php echo format_nepali_currency($discount); ?></span>
                </div>
                <div class="vat-total-item">
                    <strong>Taxable Amount</strong>
                    <strong><?php echo format_nepali_currency($subtotal_after_discount); ?></strong>
                </div>
                <div class="vat-total-item">
                    <span>VAT (<?php echo $tax_rate; ?>%)</span>
                    <span><?php echo format_nepali_currency($vat_amount); ?></span>
                </div>
                <div class="vat-total-item grand-total">
                    <?php if ($grand_total < 0): ?>
                        <strong style="color: var(--danger-color);">Refund Due</strong>
                        <strong style="color: var(--danger-color);"><?php echo format_nepali_currency(abs($grand_total)); ?></strong>
                    <?php else: ?>
                        <strong>Grand Total</strong>
                        <strong><?php echo format_nepali_currency($grand_total); ?></strong>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="vat-footer">
            <div class="signature-box">
                ...................................<br>
                Receiver's Signature
            </div>
            <div class="signature-box">
                ...................................<br>
                For <?php echo htmlspecialchars($APP_SETTINGS['shop_name'] ?? 'PC Shop'); ?><br>
                (Authorized Signature)
            </div>
        </div>

    </div>
</div>

<div class="form-actions" style="justify-content: center; margin-top: 20px;">
    <button onclick="window.print()" class="btn" id="print-button-container">
        <i class="fa-solid fa-print"></i> Print Invoice
    </button>
    <a href="generate_invoice_pdf.php?id=<?php echo $sale_id; ?>" target="_blank" class="btn btn-secondary">
        <i class="fa-solid fa-file-pdf"></i> Download PDF
    </a>
    <a href="dashboard.php" class="btn btn-secondary">Order Complete</a>
</div>

<?php
include 'includes/footer.php';
?>