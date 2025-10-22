<?php
include 'includes/header.php';

$customer_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($customer_id <= 0) {
    header("Location: customers.php");
    exit();
}

// Handle form submission for updating the customer
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_customer'])) {
    $name = $_POST['name'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $address = $_POST['address'];

    $stmt = $conn->prepare("UPDATE customers SET name = ?, email = ?, phone = ?, address = ? WHERE id = ?");
    $stmt->bind_param("ssssi", $name, $email, $phone, $address, $customer_id);

    if ($stmt->execute()) {
        echo "<div class='card' style='background-color: #d4edda; color: #155724;'>Customer updated successfully! <a href='customers.php'>Go back to customer list</a>.</div>";
    } else {
        echo "<div class='card error-message'>Error: " . $stmt->error . "</div>";
    }
    $stmt->close();
}

// Fetch the customer details to pre-fill the form
$stmt = $conn->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->bind_param("i", $customer_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 1) {
    $customer = $result->fetch_assoc();
} else {
    echo "<div class='card error-message'>Customer not found.</div>";
    include 'includes/footer.php';
    exit();
}
$stmt->close();

?>

<div class="card">
    <h2>Editing: <?php echo htmlspecialchars($customer['name']); ?></h2>
    <form action="edit_customer.php?id=<?php echo $customer_id; ?>" method="post">
        <div class="form-grid">
            <div class="form-group">
                <label for="name">Full Name</label>
                <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($customer['name']); ?>" required>
            </div>
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($customer['email']); ?>">
            </div>
            <div class="form-group">
                <label for="phone">Phone Number</label>
                <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($customer['phone']); ?>">
            </div>
            <div class="form-group">
                <label for="address">Address</label>
                <textarea id="address" name="address" rows="3"><?php echo htmlspecialchars($customer['address']); ?></textarea>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" name="update_customer" class="btn">Update Customer</button>
            <a href="customers.php" class="btn btn-cancel">Cancel</a>
        </div>
    </form>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>