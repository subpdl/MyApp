<?php
include 'includes/header.php';
require_once 'includes/CustomerRepository.php';

$customerRepo = new CustomerRepository($conn);
$toast_message = null;

// Handle form submission for adding a new customer
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_customer'])) {
    $customer = new Customer();
    $customer->name = $_POST['name'];
    $customer->email = $_POST['email'];
    $customer->phone = $_POST['phone'];
    $customer->address = $_POST['address'];
    
    try {
        if ($customerRepo->save($customer)) {
            log_action('Customer Added', "Customer '{$customer->name}' (ID: {$customer->id}) was created.");
            $toast_message = ['message' => 'Customer added successfully!'];
        }
    } catch (Exception $e) {
        $toast_message = ['message' => 'Error adding customer: ' . $e->getMessage(), 'error' => true];
    }
}

// Handle customer deletion
if (isset($_GET['delete'])) {
    $id_to_delete = (int)$_GET['delete'];
    try {
        if ($customerRepo->delete($id_to_delete)) {
            log_action('Customer Deleted', "Customer ID: {$id_to_delete} was deleted.");
            $toast_message = ['message' => 'Customer deleted successfully!'];
        }
    } catch (Exception $e) {
        $toast_message = ['message' => 'Error deleting customer: ' . $e->getMessage(), 'error' => true];
    }
}

// Fetch all customers to display
$customers_result = $conn->query("SELECT * FROM customers ORDER BY name ASC");

?>

<div class="card">
    <h2>Add New Customer</h2>
    <form action="customers.php" method="post">
        <div class="form-grid">
            <div class="form-group">
                <label for="name">Full Name</label>
                <input type="text" id="name" name="name" required>
            </div>
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email">
            </div>
            <div class="form-group">
                <label for="phone">Phone Number</label>
                <input type="text" id="phone" name="phone">
            </div>
            <div class="form-group">
                <label for="address">Address</label>
                <textarea id="address" name="address" rows="3"></textarea>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" name="add_customer" class="btn">Add Customer</button>
        </div>
    </form>
</div>

<div class="card">
    <h2>All Customers</h2>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Phone</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($customers_result->num_rows > 0): ?>
                <?php while($customer = $customers_result->fetch_assoc()): ?>
                    <tr>
                            <td data-label="Name"><?php echo htmlspecialchars($customer['name']); ?></td>
                            <td data-label="Email"><i class="fa-solid fa-envelope icon-prefix"></i> <?php echo htmlspecialchars($customer['email']); ?></td>
                            <td data-label="Phone"><i class="fa-solid fa-phone icon-prefix"></i> <?php echo htmlspecialchars($customer['phone']); ?></td>
                        <td class="action-links">
                            <a href="edit_customer.php?id=<?php echo $customer['id']; ?>" class="btn btn-small">Edit</a>
                            <a href="customer_profile.php?id=<?php echo $customer['id']; ?>" class="btn btn-small btn-secondary">View Profile</a>
                            <a href="customers.php?delete=<?php echo $customer['id']; ?>" class="btn btn-small btn-danger" onclick="return confirm('Are you sure you want to delete this customer? This action cannot be undone.');">Delete</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4">No customers found.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php
$conn->close();
include 'includes/footer.php';

if ($toast_message) {
    $is_error = isset($toast_message['error']) && $toast_message['error'];
    echo "<script>showToast('" . addslashes($toast_message['message']) . "', " . ($is_error ? 'true' : 'false') . ");</script>";
}
?>