<?php
include 'includes/header.php';
require_once 'includes/RoleRepository.php';
 
// --- Security Check ---
if ($_SESSION['role'] !== 'admin') {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($user_id <= 0) {
    header("Location: users.php");
    exit();
}

// Handle form submission for updating the user
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_user'])) {
    $full_name = $_POST['full_name'];
    $username = $_POST['username'];
    $role = $_POST['role'];
    $password = $_POST['password'];

    // Only update password if a new one is provided
    if (!empty($password)) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET full_name = ?, username = ?, role = ?, password = ? WHERE id = ?");
        $stmt->bind_param("ssssi", $full_name, $username, $role, $hashed_password, $user_id);
    } else {
        $stmt = $conn->prepare("UPDATE users SET full_name = ?, username = ?, role = ? WHERE id = ?");
        $stmt->bind_param("sssi", $full_name, $username, $role, $user_id);
    }

    if ($stmt->execute()) {
        log_action('User Updated', "Updated user ID: {$user_id}, Username: {$username}, Role: {$role}" . (!empty($password) ? " (Password Changed)" : ""));
        echo "<div class='card' style='background-color: #d4edda; color: #155724;'>User updated successfully! <a href='users.php'>Go back to user list</a>.</div>";
    } else {
        if ($conn->errno == 1062) {
            echo "<div class='card error-message'>Error: This username already exists.</div>";
        } else {
            echo "<div class='card error-message'>Error: " . $stmt->error . "</div>";
        }
    }
    $stmt->close();
}

// Fetch the user details to pre-fill the form
$stmt = $conn->prepare("SELECT full_name, username, role FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 1) {
    $user = $result->fetch_assoc();
} else {
    echo "<div class='card error-message'>User not found.</div>";
    include 'includes/footer.php';
    exit();
}
$stmt->close();

// Fetch all roles for the dropdown
$roleRepo = new RoleRepository($conn);
$all_roles = $roleRepo->getAllRoles();

?>

<div class="card">
    <h2>Settings & Administration</h2>
    <?php include 'includes/settings_nav.php'; ?>
</div>

<div class="card">
    <h2>Editing: <?php echo htmlspecialchars($user['full_name']); ?></h2>
    <form action="edit_user.php?id=<?php echo $user_id; ?>" method="post">
        <div class="form-grid">
            <div class="form-group">
                <label for="full_name">Full Name</label>
                <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
            </div>
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($user['username']); ?>" required>
            </div>
            <div class="form-group">
                <label for="password">New Password (leave blank to keep current)</label>
                <input type="password" id="password" name="password">
            </div>
            <div class="form-group">
                <label for="role">Role</label>
                <select id="role" name="role" required>
                    <?php foreach ($all_roles as $role): ?>
                        <option value="<?php echo htmlspecialchars($role); ?>" <?php echo ($user['role'] == $role) ? 'selected' : ''; ?>><?php echo ucfirst(htmlspecialchars($role)); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" name="update_user" class="btn">Update User</button>
            <a href="users.php" class="btn btn-cancel">Cancel</a>
        </div>
    </form>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>