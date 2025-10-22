<?php
require_once 'includes/header.php';
require_once 'includes/RoleRepository.php';

// Security Check: Only admins with 'manage_users' permission can access.
if (!has_permission('manage_users')) {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$roleRepo = new RoleRepository($conn);
$toast_message = null;

// --- Handle POST Actions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    
    // Add a new role
    if (isset($_POST['add_role'])) {
        $role_name = strtolower(trim($_POST['role_name']));
        $description = trim($_POST['description']);
        try {
            if ($roleRepo->createRole($role_name, $description)) {
                log_action('Role Created', "New role '{$role_name}' was created.");
                $toast_message = ['message' => "Role '{$role_name}' created successfully."];
            }
        } catch (Exception $e) {
            $toast_message = ['message' => 'Error creating role: ' . $e->getMessage(), 'error' => true];
        }
    }

    // Delete a role
    if (isset($_POST['delete_role'])) {
        $role_id = (int)$_POST['role_id'];
        try {
            if ($roleRepo->deleteRole($role_id)) {
                log_action('Role Deleted', "Role ID {$role_id} was deleted.");
                $toast_message = ['message' => "Role deleted successfully."];
            }
        } catch (Exception $e) {
            $toast_message = ['message' => 'Error deleting role: ' . $e->getMessage(), 'error' => true];
        }
    }
}

$all_roles = $roleRepo->getAllRolesWithDetails();

?>

<div class="card">
    <h2>Settings & Administration</h2>
    <?php include 'includes/settings_nav.php'; ?>
</div>

<div class="card">
    <h2>Add New Role</h2>
    <p>Create a new user role. You can assign permissions to this role on the 'Role Permissions' page.</p>
    <form action="manage_roles.php" method="post">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <div class="form-grid" style="grid-template-columns: 1fr 2fr auto; align-items: end;">
            <div class="form-group">
                <label for="role_name">Role Name</label>
                <input type="text" id="role_name" name="role_name" required placeholder="e.g., accountant">
            </div>
            <div class="form-group">
                <label for="description">Description</label>
                <input type="text" id="description" name="description" placeholder="e.g., Manages financial records.">
            </div>
            <div class="form-actions" style="margin-bottom: 15px;">
                <button type="submit" name="add_role" class="btn">Add Role</button>
            </div>
        </div>
    </form>
</div>

<div class="card">
    <h2>Existing Roles</h2>
    <div class="table-container">
        <table class="styled-table">
            <thead>
                <tr>
                    <th>Role Name</th>
                    <th>Description</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($all_roles as $role): ?>
                    <tr>
                        <td data-label="Role Name"><strong><?php echo ucfirst(htmlspecialchars($role['role_name'])); ?></strong></td>
                        <td data-label="Description"><?php echo htmlspecialchars($role['description']); ?></td>
                        <td data-label="Actions">
                            <?php if ($role['role_name'] !== 'admin'): // Prevent admin role from being deleted ?>
                                <form action="manage_roles.php" method="post" style="display: inline;">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    <input type="hidden" name="role_id" value="<?php echo $role['id']; ?>">
                                    <button type="submit" name="delete_role" class="btn btn-small btn-danger" onclick="return confirm('Are you sure you want to delete this role? This cannot be undone.');">Delete</button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted">Cannot be deleted</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
include 'includes/footer.php';

if ($toast_message) {
    $is_error = isset($toast_message['error']) && $toast_message['error'];
    echo "<script>showToast('" . addslashes($toast_message['message']) . "', " . ($is_error ? 'true' : 'false') . ");</script>";
}
?>