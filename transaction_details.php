<?php
include 'includes/header.php';

$sale_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($sale_id <= 0) {
    echo "<div class='card error-message'>Invalid ID provided.</div>";
    include 'includes/footer.php';
    exit();
}

// --- Determine the Original Sale ID from a Credit Note if needed ---
// This logic allows the page to be accessed from a sale ID or a credit note ID.
$check_stmt = $conn->prepare("SELECT id, original_sale_id FROM credit_notes WHERE id = ?");
$check_stmt->bind_param("i", $sale_id);
$check_stmt->execute();
$cn_info = $check_stmt->get_result()->fetch_assoc();

$original_sale_id = $cn_info['original_sale_id'] ?? $sale_id;

// --- Fetch All Related Data ---

// 1. Fetch Original Sale
$original_sale_stmt = $conn->prepare("SELECT s.*, COALESCE(u.full_name, 'Unknown User') as user_name, COALESCE(c.name, s.walkin_customer_name, 'Walk-in') as customer_name FROM sales s LEFT JOIN users u ON s.user_id = u.id LEFT JOIN customers c ON s.customer_id = c.id WHERE s.id = ?");
$original_sale_stmt->bind_param("i", $original_sale_id);
$original_sale_stmt->execute();
$original_sale = $original_sale_stmt->get_result()->fetch_assoc();

// 2. Fetch all Credit Note (Return) Transactions for this original sale
$credit_notes_stmt = $conn->prepare("
    SELECT cn.*, COALESCE(u.full_name, 'Unknown User') as user_name 
    FROM credit_notes cn 
    LEFT JOIN users u ON cn.user_id = u.id 
    WHERE cn.original_sale_id = ? 
    ORDER BY cn.created_at ASC
");
$credit_notes_stmt->bind_param("i", $original_sale_id);
$credit_notes_stmt->execute();
$credit_notes_history = $credit_notes_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// 3. Prepare a statement to fetch items for each credit note
$cn_items_stmt = $conn->prepare("
    SELECT
        cni.quantity,
        cni.price_per_unit,
        cni.return_type,
        cni.reason,
        p_returned.name as returned_product_name,
        p_exchange.name as exchange_product_name
    FROM credit_note_items cni
    JOIN products p_returned ON cni.product_id = p_returned.id
    LEFT JOIN products p_exchange ON cni.exchange_product_id = p_exchange.id
    WHERE cni.credit_note_id = ?
");
?>
<?php
// 5. Fetch all Payments for this original sale
$payments_stmt = $conn->prepare("
    SELECT ip.*, COALESCE(u.full_name, 'Unknown User') as user_name 
    FROM invoice_payments ip
    LEFT JOIN users u ON ip.user_id = u.id 
    WHERE ip.sale_id = ? 
    ORDER BY ip.payment_date ASC
");
$payments_stmt->bind_param("i", $original_sale_id);
$payments_stmt->execute();
$payments_history = $payments_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>

<style>
.timeline {
    position: relative;
    padding: 20px 0;
}
.timeline::before {
    content: '';
    position: absolute;
    left: 20px;
    top: 0;
    bottom: 0;
    width: 4px;
    background: var(--border-color);
}
.timeline-item {
    position: relative;
    margin-left: 60px;
    margin-bottom: 30px;
}
.timeline-icon {
    position: absolute;
    left: -40px;
    top: 0;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: var(--primary-color);
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2em;
    border: 4px solid var(--content-bg);
}
.timeline-content {
    background: var(--card-bg);
    padding: 20px;
    border-radius: var(--border-radius-sm);
    border: 1px solid var(--border-color);
}
.timeline-content h3 { margin-top: 0; }
.timeline-content .meta { font-size: 0.9em; color: var(--text-secondary); margin-bottom: 10px; }
</style>

<div class="card">
    <h2>Transaction History for Original Invoice: <?php echo htmlspecialchars($original_sale['invoice_number']); ?></h2>
    <p><strong>Customer:</strong> <?php echo htmlspecialchars($original_sale['customer_name'] ?? 'Walk-in'); ?></p>
</div>

<?php
    // --- Build a unified timeline ---
    $timeline_events = [];

    // Add original sale
    $timeline_events[] = ['date' => $original_sale['sale_date'], 'type' => 'sale', 'data' => $original_sale];

    // Add credit notes (returns)
    foreach ($credit_notes_history as $cn) {
        $timeline_events[] = ['date' => $cn['created_at'], 'type' => 'credit_note', 'data' => $cn];
    }

    // Add payments
    foreach ($payments_history as $payment) {
        $timeline_events[] = ['date' => $payment['payment_date'], 'type' => 'payment', 'data' => $payment];
    }

    // Sort events chronologically
    usort($timeline_events, function($a, $b) {
        return strtotime($a['date']) - strtotime($b['date']);
    });
?>

<div class="timeline">
    <?php foreach ($timeline_events as $event): ?>
        <?php if ($event['type'] === 'sale'): ?>
            <div class="timeline-item">
                <div class="timeline-icon" style="background-color: var(--success-color);"><i class="fa-solid fa-receipt"></i></div>
                <div class="timeline-content">
                    <h3>Original Sale</h3>
                    <div class="meta">
                        <?php echo date("F j, Y, g:i a", strtotime($event['data']['sale_date'])); ?> by <?php echo htmlspecialchars($event['data']['user_name']); ?>
                    </div>
                    <p>Initial transaction completed with a total of <strong>Rs. <?php echo format_nepali_currency($event['data']['total_amount']); ?></strong>.</p>
                    <a href="invoice.php?id=<?php echo $event['data']['id']; ?>" target="_blank" class="btn btn-small btn-secondary">View Original Invoice</a>
                </div>
            </div>
        <?php elseif ($event['type'] === 'credit_note'): ?>
            <div class="timeline-item"> 
                <div class="timeline-icon" style="background-color: var(--warning-color);"><i class="fa-solid fa-undo"></i></div>
                <div class="timeline-content">
                    <h3>Credit Note #<?php echo $event['data']['id']; ?> (<?php echo ucfirst($event['data']['status']); ?>)</h3>
                    <div class="meta">
                        <?php echo date("F j, Y, g:i a", strtotime($event['data']['created_at'])); ?> by <?php echo htmlspecialchars($event['data']['user_name']); ?>
                    </div>
                    <p>A return/exchange was processed. <?php echo $event['data']['remarks'] ? 'Remarks: <em>' . htmlspecialchars($event['data']['remarks']) . '</em>' : ''; ?></p>
                    
                    <?php
                        // Fetch and display the items for this specific credit note
                        $cn_id_param = $event['data']['id'];
                        $cn_items_stmt->bind_param("i", $cn_id_param);
                        $cn_items_stmt->execute();
                        $items_in_cn = $cn_items_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    ?>
                    <?php if (count($items_in_cn) > 0): ?>
                        <ul style="margin-top: 15px; padding-left: 20px; font-size: 0.95em;">
                            <?php foreach ($items_in_cn as $item): ?>
                                <li>
                                    <strong><?php echo $item['quantity']; ?> x <?php echo htmlspecialchars($item['returned_product_name']); ?></strong> was returned.
                                    <?php if ($item['return_type'] === 'exchange' && $item['exchange_product_name']): ?>
                                        <span style="color: var(--primary-color);">&hookrightarrow; Exchanged for <strong><?php echo htmlspecialchars($item['exchange_product_name']); ?></strong>.</span>
                                    <?php else: ?>
                                        <span style="color: var(--danger-color);">&hookrightarrow; Refunded (Credit Value: Rs. <?php echo format_nepali_currency($item['price_per_unit'] * $item['quantity']); ?>).</span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        <?php elseif ($event['type'] === 'payment'): ?>
            <div class="timeline-item">
                <div class="timeline-icon" style="background-color: #27ae60;"><i class="fa-solid fa-hand-holding-dollar"></i></div>
                <div class="timeline-content">
                    <h3>Payment Received</h3>
                    <div class="meta">
                        <?php echo date("F j, Y", strtotime($event['data']['payment_date'])); ?> by <?php echo htmlspecialchars($event['data']['user_name']); ?>
                    </div>
                    <p>
                        Received a payment of <strong>Rs. <?php echo format_nepali_currency($event['data']['amount']); ?></strong> 
                        via <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $event['data']['payment_method']))); ?>.
                        <?php if (!empty($event['data']['notes'])): ?>
                            <br><em>Note: <?php echo htmlspecialchars($event['data']['notes']); ?></em>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>

    <!-- Final Status -->
    <?php if ($original_sale['status'] === 'returned'): ?>
        <div class="timeline-item">
            <div class="timeline-icon" style="background-color: var(--danger-color);"><i class="fa-solid fa-ban"></i></div>
            <div class="timeline-content">
                <h3>Transaction Returned / Exchanged</h3>
                <div class="meta">
                    This transaction has associated returns or exchanges.
                </div>
                <p>The original invoice is now considered inactive. Refer to the credit notes above for details on returned items.</p>
            </div>
        </div>
    <?php elseif ($original_sale['status'] === 'cancellation_pending'): ?>
        <div class="timeline-item">
            <div class="timeline-icon" style="background-color: var(--warning-color);"><i class="fa-solid fa-hourglass-half"></i></div>
            <div class="timeline-content">
                <h3>Cancellation Pending</h3>
                <div class="meta">
                    A request to cancel this transaction is pending administrator approval.
                </div>
                <p>
                    The transaction is currently on hold. Once approved, all items from the original sale will be restocked.
                    If rejected, the invoice will become active again.
                </p>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>