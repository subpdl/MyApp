<?php
include 'includes/header.php';

// --- Security Check ---
if (!has_permission('manage_returns')) {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

// --- Fetch Rejected Credit Notes ---
$stmt = $conn->prepare("
    SELECT
        cn.id, cn.created_at, cn.total_refund_amount, cn.reason, cn.remarks, cn.original_sale_id,
        COALESCE(c.name, 'Walk-in Customer') as customer_name,
        u.full_name as user_name
    FROM credit_notes cn
    LEFT JOIN customers c ON cn.customer_id = c.id
    JOIN users u ON cn.user_id = u.id
    WHERE cn.status = 'rejected'
    ORDER BY cn.created_at DESC
");
$stmt->execute();
$rejected_notes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

?>

<div class="card">
    <h2><i class="fa-solid fa-times-circle"></i> Rejected Credit Notes Report</h2>
    <p>This report lists all credit notes that have been rejected during the approval process.</p>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Credit Note #</th>
                <th>Date Created</th>
                <th>Customer</th>
                <th>Original Invoice #</th>
                <th>Reason</th>
                <th>Remarks</th>
                <th>Processed By</th>
                <th>Refund Amount</th>
            </tr>
        </thead>
        <tbody>
        <?php if (count($rejected_notes) > 0): ?>
            <?php foreach($rejected_notes as $cn): ?>
                <tr>
                    <td><a href="credit_note_invoice.php?id=<?php echo $cn['id']; ?>" target="_blank"><?php echo $cn['id']; ?></a></td>
                    <td><?php echo date("Y-m-d H:i", strtotime($cn['created_at'])); ?></td>
                    <td><?php echo htmlspecialchars($cn['customer_name']); ?></td>
                    <td><a href="invoice.php?id=<?php echo $cn['original_sale_id']; ?>" target="_blank"><?php echo $cn['original_sale_id']; ?></a></td>
                    <td><?php echo htmlspecialchars($cn['reason']); ?></td>
                    <td title="<?php echo htmlspecialchars($cn['remarks'] ?? ''); ?>"><?php echo !empty($cn['remarks']) ? substr(htmlspecialchars($cn['remarks']), 0, 40) . '...' : 'N/A'; ?></td>
                    <td><?php echo htmlspecialchars($cn['user_name']); ?></td>
                    <td>Rs. <?php echo number_format($cn['total_refund_amount'], 2); ?></td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="8" style="text-align: center;">No rejected credit notes found.</td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>