<?php
// The Composer autoloader MUST be the first thing included to ensure all classes are available.
require_once __DIR__ . '/vendor/autoload.php';

// --- Self-contained script: Manually include only what is absolutely necessary ---

// 1. Start session manually for security check
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 2. Include helpers and establish a direct DB connection
require_once 'includes/header_helpers.php'; // A new file for shared functions

// 3. Security Check
// The security check from header.php is not run, so we must check here.
if (!isset($_SESSION['user_id'])) {
    header("HTTP/1.1 403 Forbidden");
    exit();
}

$sale_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// 4. Direct Database Connection
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'computer_shop_db';
$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}


if ($sale_id <= 0) {
    die("Invalid Sale ID");
}

// --- Fetch Application Settings (needed for invoice details) ---
$settings_result = $conn->query("SELECT setting_key, setting_value FROM settings");
$APP_SETTINGS = [];
while ($row = $settings_result->fetch_assoc()) {
    $APP_SETTINGS[$row['setting_key']] = $row['setting_value'];
}


// --- Fetch Data (same as invoice.php) ---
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

if (!$sale) {
    die("Sale Not Found");
}

require_once 'includes/SaleRepository.php';
$saleRepo = new SaleRepository($conn);
$sale_items = $saleRepo->findItemsForSale($sale_id);

// --- Start Capturing HTML for PDF ---
ob_start();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice <?php echo htmlspecialchars($sale['invoice_number'] ?? $sale['id']); ?></title>
    <style>
        /* Improved styles for PDF generation */
        body { font-family: 'freeserif', sans-serif; font-size: 9pt; color: #333; }
        .vat-invoice-box { border: 1px solid #ccc; padding: 20px; width: 100%; }
        .header-table { width: 100%; border-bottom: 2px solid #333; margin-bottom: 15px; }
        .header-table td { padding: 0; vertical-align: top; }
        .shop-logo-name { font-size: 12pt; }
        .vat-title { font-size: 16pt; font-weight: bold; text-align: center; }
        .party-details-table { width: 100%; margin-bottom: 20px; font-size: 9pt; border-collapse: collapse; }
        .party-details-table td { width: 50%; vertical-align: top; padding: 10px; border: none; }
        p { margin: 3px 0; }
        strong { font-weight: bold; }
        .invoice-items-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .invoice-items-table th, .invoice-items-table td { border: 1px solid #ccc; padding: 8px; text-align: left; }
        .invoice-items-table th { background-color: #f2f2f2; }
        .summary-table { width: 100%; margin-top: 20px; }
        .summary-table td { vertical-align: top; padding: 0 5px; }
        .amount-in-words { width: 60%; font-size: 9pt; }
        .vat-totals { width: 40%; }
        .vat-total-item { width: 100%; }
        .vat-total-item td { padding: 4px 0; }
        .grand-total { border-top: 2px solid #333; font-weight: bold; font-size: 1.1em; }
        .footer-table { width: 100%; margin-top: 50px; padding-top: 20px; border-top: 1px solid #ccc; }
        .footer-table td { width: 50%; text-align: center; }
    </style>
</head>
<body>
    <div class="vat-invoice-box">
        <div style="text-align: center; border-bottom: 2px solid #333; padding-bottom: 10px; margin-bottom: 15px;">
            <div class="shop-logo-name" style="text-transform: uppercase;">
                <strong><?php echo htmlspecialchars($APP_SETTINGS['shop_name'] ?? 'PC Shop'); ?></strong>
            </div>
            <div style="font-size: 9pt;"><?php echo htmlspecialchars($APP_SETTINGS['shop_address'] ?? 'City, Nepal'); ?></div>
            <div style="font-size: 9pt;">PAN: <?php echo htmlspecialchars($APP_SETTINGS['shop_pan'] ?? 'XXXXXXXXX'); ?></div>
            <div class="vat-title" style="margin-top: 10px;">
                कर बिजक (VAT INVOICE)
            </div>
        </div>

        <table class="party-details-table">
            <tr>
                <td class="buyer-details">
                    <p><strong>Buyer's Name:</strong> <?php echo htmlspecialchars($sale['customer_name'] ?: ($sale['walkin_customer_name'] ?: 'Walk-in Customer')); ?></p>
                    <p><strong>Buyer's PAN:</strong> <?php echo htmlspecialchars($sale['pan_vat'] ?? 'N/A'); ?></p>
                    <p><strong>Address:</strong> <?php echo htmlspecialchars($sale['address'] ?? 'N/A'); ?></p>
                </td>
                <td class="invoice-details" style="text-align: right;">
                    <p><strong>Invoice No:</strong> <?php echo htmlspecialchars($sale['invoice_number'] ?? $sale['id']); ?></p>
                    <p><strong>Date:</strong> <?php echo date("Y-m-d", strtotime($sale['sale_date'])); ?></p>
                </td>
            </tr>
        </table>

        <table class="invoice-items-table">
            <thead>
                <tr>
                    <th style="width: 5%;">S.N.</th>
                    <th>Particulars</th>
                    <th style="width: 10%; text-align: center;">Qty</th>
                    <th style="width: 15%; text-align: right;">Rate</th>
                    <th style="width: 20%; text-align: right;">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $sn = 1;
                $sub_total_for_display = 0;
                foreach ($sale_items as $item): 
                    $item_total = $item['price_per_unit'] * $item['quantity'];
                    $sub_total_for_display += $item_total;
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

        <table class="summary-table">
            <tr>
                <td class="amount-in-words">
                    <strong>Amount in Words:</strong> <?php echo numberToWords($sale['total_amount']); ?> Rupees Only.
                </td>
                <td class="vat-totals">
                    <table style="width: 100%;">
                        <?php
                            // Re-use calculation logic from invoice.php
                            $discount = $sale['discount_amount'];
                            $tax_rate = (float)($APP_SETTINGS['default_tax_rate'] ?? 0);
                            $subtotal_after_discount = $sub_total_for_display - $discount;
                            $taxable_subtotal = 0;
                            foreach ($sale_items as $item) { if (!($item['is_vat_exempt'] ?? 0)) { $taxable_subtotal += $item['price_per_unit'] * $item['quantity']; } }
                            $taxable_portion_of_subtotal = ($sub_total_for_display > 0) ? ($taxable_subtotal / $sub_total_for_display) * $subtotal_after_discount : 0;
                            $vat_amount = $taxable_portion_of_subtotal * ($tax_rate / 100);
                            $grand_total = $subtotal_after_discount + $vat_amount;
                        ?>
                        <tr class="vat-total-item"><td>Sub Total</td><td style="text-align: right;"><?php echo format_nepali_currency($sub_total_for_display); ?></td></tr>
                        <tr class="vat-total-item"><td>Discount</td><td style="text-align: right;"><?php echo format_nepali_currency($discount); ?></td></tr>
                        <tr class="vat-total-item"><td><strong>Taxable Amount</strong></td><td style="text-align: right;"><strong><?php echo format_nepali_currency($subtotal_after_discount); ?></strong></td></tr>
                        <tr class="vat-total-item"><td>VAT (<?php echo $tax_rate; ?>%)</td><td style="text-align: right;"><?php echo format_nepali_currency($vat_amount); ?></td></tr>
                        <tr class="vat-total-item grand-total"><td><strong>Grand Total</strong></td><td style="text-align: right;"><strong><?php echo format_nepali_currency($grand_total); ?></strong></td></tr>
                    </table>
                </td>
            </tr>
        </table>

        <table class="footer-table">
            <tr>
                <td>
                    ...................................<br>Receiver's Signature
                </td>
                <td>
                    ...................................<br>For <?php echo htmlspecialchars($APP_SETTINGS['shop_name'] ?? 'PC Shop'); ?><br>(Authorized Signature)
                </td>
            </tr>
        </table>
    </div>

</body>
</html>

<?php
$html = ob_get_clean();

// --- Generate PDF using mPDF ---
$mpdf = new \Mpdf\Mpdf([
    'mode' => 'utf-8',
    'format' => 'A4',
    'tempDir' => __DIR__ . '/tmp' // Make sure this directory exists and is writable
]);

$mpdf->WriteHTML($html);
$filename = "Invoice-" . ($sale['invoice_number'] ?? $sale['id']) . ".pdf";

// --- Embed PDF in HTML to prevent IDM interception ---

// 1. Get the PDF content as a string.
$pdf_content = $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);

// 2. Base64 encode the content.
$base64_pdf = base64_encode($pdf_content);

// 3. Create a data URI.
$data_uri = 'data:application/pdf;base64,' . $base64_pdf;

// 4. Output an HTML page with an embedded viewer.
echo '
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>' . htmlspecialchars($filename) . '</title>
    <style>body, html { margin: 0; padding: 0; height: 100%; overflow: hidden; } embed { position:absolute; left: 0; top: 0; width: 100%; height: 100%; }</style>
</head>
<body>
    <embed src="' . $data_uri . '" type="application/pdf" width="100%" height="100%">
</body>
</html>';

exit;
?>