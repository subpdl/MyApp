<?php
include 'includes/header.php';
require_once 'includes/UserRepository.php';
require_once 'includes/RoleRepository.php';

// --- Security Check ---
// Only admins can access this page
if (!has_permission('manage_users')) {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$userRepo = new UserRepository($conn);
$toast_message = null;

// Handle form submission for adding a new user
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_user'])) {
    try {
        if ($userRepo->create($_POST['full_name'], $_POST['username'], $_POST['password'], $_POST['role'])) {
            log_action('User Created', "Username: {$_POST['username']}, Role: {$_POST['role']}");
            $toast_message = ['message' => 'User added successfully!'];
        }
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() == 1062) { // Duplicate username
            $toast_message = ['message' => 'Error: This username already exists.', 'error' => true];
        } else {
            $toast_message = ['message' => 'Error: ' . $e->getMessage(), 'error' => true];
        }
    }
}

// Handle user deletion
if (isset($_GET['delete'])) {
    $id_to_delete = (int)$_GET['delete'];
    try {
        if ($userRepo->delete($id_to_delete)) {
            log_action('User Deleted', "User ID: {$id_to_delete}");
            $toast_message = ['message' => 'User deleted successfully!'];
        }
    } catch (Exception $e) {
        $toast_message = ['message' => 'Error: ' . $e->getMessage(), 'error' => true];
    }
}

// Fetch all users to display
$users_result = $userRepo->findAll();
// Fetch all roles for the dropdown
$roleRepo = new RoleRepository($conn);
$all_roles = $roleRepo->getAllRoles();

?>

<div class="card">
    <h2>Settings & Administration</h2>
    <?php include 'includes/settings_nav.php'; ?>
</div>

<div class="card">
    <h2>Add New User</h2>
    <form action="users.php" method="post">
        <div class="form-grid">
            <div class="form-group">
                <label for="full_name">Full Name</label>
                <input type="text" id="full_name" name="full_name" required>
            </div>
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>
            <div class="form-group">
                <label for="role">Role</label>
                <select id="role" name="role" required>
                    <?php foreach ($all_roles as $role): ?>
                        <option value="<?php echo htmlspecialchars($role); ?>"><?php echo ucfirst(htmlspecialchars($role)); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" name="add_user" class="btn">Add User</button>
        </div>
    </form>
</div>

<div class="card">
    <h2>All Users</h2>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Full Name</th>
                <th>Username</th>
                <th>Role</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($users_result->num_rows > 0): ?>
                <?php while($user = $users_result->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                        <td><?php echo htmlspecialchars($user['username']); ?></td>
                        <td><?php echo ucfirst($user['role']); ?></td>
                        <td class="action-links">
                            <a href="edit_user.php?id=<?php echo $user['id']; ?>" class="btn btn-small">Edit</a>
                            <?php if ($user['id'] != $_SESSION['user_id']): // Don't show delete link for the logged-in user ?>
                                <a href="users.php?delete=<?php echo $user['id']; ?>" class="btn btn-small btn-danger" onclick="return confirm('Are you sure you want to delete this user?');">Delete</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4">No users found.</td>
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