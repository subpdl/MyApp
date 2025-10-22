<?php
include 'includes/header.php';
require_once 'includes/LedgerRepository.php';

// --- Security Check ---
if ($_SESSION['role'] !== 'admin') {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$ledgerRepo = new LedgerRepository($conn);
$customer_balances = $ledgerRepo->getCustomerBalances();

?>

<div class="card">
    <h2>Customer Ledger Balances</h2>
    <p>This page provides a summary of outstanding balances for all customers.</p>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Customer Name</th>
                <th>Contact</th>
                <th style="text-align: right;">Total Billed</th>
                <th style="text-align: right;">Total Paid</th>
                <th style="text-align: right;">Outstanding Balance</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($customer_balances) > 0): ?>
                <?php foreach($customer_balances as $customer): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($customer['name']); ?></td>
                        <td>
                            <?php echo htmlspecialchars($customer['email']); ?>
                            <?php if($customer['email'] && $customer['phone']) echo '<br>'; ?>
                            <?php echo htmlspecialchars($customer['phone']); ?>
                        </td>
                        <td style="text-align: right;">Rs. <?php echo format_nepali_currency($customer['total_billed']); ?></td>
                        <td style="text-align: right;">Rs. <?php echo format_nepali_currency($customer['total_paid']); ?></td>
                        <td style="text-align: right; font-weight: bold; <?php echo ($customer['balance'] > 0) ? 'color: var(--danger-color);' : ''; ?>">
                            Rs. <?php echo format_nepali_currency($customer['balance']); ?>
                        </td>
                        <td class="action-links">
                            <a href="customer_profile.php?id=<?php echo $customer['id']; ?>" class="btn btn-small btn-secondary">View Ledger</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="6" style="text-align: center;">No customers found.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>