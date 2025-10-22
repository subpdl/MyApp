<?php
include 'includes/header.php';
require_once 'includes/SystemRepository.php';

// --- Security Check ---
// This is a highly destructive action, so we double-check for admin role.
if (!has_permission('manage_settings') || $_SESSION['role'] !== 'admin') {
    echo "<div class='card error-message'>You do not have the required permissions to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$systemRepo = new SystemRepository($conn);
$toast_message = null;

// Handle the form submission for the reset
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_reset'])) {
    $confirmation_text = $_POST['confirmation_text'];
    $admin_password = $_POST['admin_password'];

    if ($confirmation_text !== 'RESET') {
        $toast_message = ['message' => 'Confirmation text is incorrect. Reset aborted.', 'error' => true];
    } elseif (!$systemRepo->verifyAdminPassword($_SESSION['user_id'], $admin_password)) {
        $toast_message = ['message' => 'Incorrect password. Reset aborted.', 'error' => true];
    } else {
        // --- PASSWORD AND CONFIRMATION ARE CORRECT ---
        try {
            $systemRepo->resetSystem();
            log_action('System Reset', 'All transactional data has been cleared.');
            $toast_message = ['message' => 'System has been successfully reset. All transactional data is cleared.'];
        } catch (Exception $e) {
            $toast_message = ['message' => 'An error occurred during the reset: ' . $e->getMessage(), 'error' => true];
        }
    }
}

// Handle the form submission for adding demo data
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_demo_data'])) {
    $admin_password_demo = $_POST['admin_password_demo'];

    if (!$systemRepo->verifyAdminPassword($_SESSION['user_id'], $admin_password_demo)) {
        $toast_message = ['message' => 'Incorrect password. Action aborted.', 'error' => true];
    } else {
        // --- PASSWORD IS CORRECT ---
        try {
            $systemRepo->seedDemoData();
            log_action('Demo Data Added', 'The system was populated with demo inventory data.');
            $toast_message = ['message' => 'Demo data has been successfully added to the inventory.'];
        } catch (Exception $e) {
            $toast_message = ['message' => 'An error occurred while adding demo data: ' . $e->getMessage(), 'error' => true];
        }
    }
}

?>

<div class="card">
    <h2>Settings & Administration</h2>
    <?php include 'includes/settings_nav.php'; ?>
</div>

<div class="card" style="border-left: 5px solid var(--danger-color);">
    <h2><i class="fa-solid fa-triangle-exclamation"></i> System Reset</h2>
    <p>This action will permanently delete all transactional data from the system. This includes:</p>
    <ul style="margin-bottom: 20px;">
        <li>All Products, Categories, and Brands</li>
        <li>All Sales, Invoices, and Payments</li>
        <li>All Audit Logs and Credit Notes</li>
    </ul>
    <p><strong>This action cannot be undone.</strong> Please be absolutely sure before proceeding.</p>

    <form action="system_reset.php" method="post">
        <div class="form-group" style="max-width: 500px;">
            <label for="confirmation_text">To confirm, please type "RESET" in the box below:</label>
            <input type="text" id="confirmation_text" name="confirmation_text" required autocomplete="off">
        </div>
        <div class="form-group" style="max-width: 500px; margin-top: 15px;">
            <label for="admin_password">Enter Your Password to Authorize</label>
            <input type="password" id="admin_password" name="admin_password" required>
        </div>
        <div class="form-actions">
            <button type="submit" name="confirm_reset" class="btn btn-danger">Reset System Now</button>
        </div>
    </form>
</div>

<div class="card" style="border-left: 5px solid var(--primary-color);">
    <h2><i class="fa-solid fa-database"></i> Add Demo Inventory Data</h2>
    <p>This action will <strong>clear all existing products, categories, and brands</strong> and replace them with a pre-defined set of demo data. This is useful for testing or demonstration purposes.</p>
    <p>This will NOT affect sales, users, or other transactional records.</p>
    <p><strong>This action cannot be undone.</strong></p>

    <form action="system_reset.php" method="post">
        <div class="form-group" style="max-width: 500px; margin-top: 15px;">
            <label for="admin_password_demo">Enter Your Password to Authorize</label>
            <input type="password" id="admin_password_demo" name="admin_password_demo" required>
        </div>
        <div class="form-actions">
            <button type="submit" name="add_demo_data" class="btn">Add Demo Data</button>
        </div>
    </form>
</div>


<?php
$conn->close();
include 'includes/footer.php';

if ($toast_message) {
    $is_error = isset($toast_message['error']) && $toast_message['error'];
    echo "<script>showToast('" . addslashes($toast_message['message']) . "', " . ($is_error ? 'true' : 'false') . ");</script>";
}
?>