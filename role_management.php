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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_permissions'], $_POST['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $all_roles = $roleRepo->getAllRoles();
        $success = true;

        foreach ($all_roles as $role) {
            // Admins always have all permissions, so we don't update them.
            if ($role === 'admin') continue;

            $submitted_permissions = $_POST['permissions'][$role] ?? [];
            if (!$roleRepo->updateRolePermissions($role, $submitted_permissions)) {
                $success = false;
                break;
            }
        }

        if ($success) {
            log_action('Role Permissions Updated', 'Permissions for roles were updated.');
            $_SESSION['toast_message'] = ['message' => 'Role permissions have been updated successfully.'];
        } else {
            $_SESSION['toast_message'] = ['message' => 'An error occurred while updating permissions.', 'error' => true];
        }

        header("Location: role_management.php");
        exit();
    }
}

$all_roles = $roleRepo->getAllRoles();
$all_permissions = $roleRepo->getAllPermissions();
$role_permissions = [];
foreach ($all_roles as $role) {
    $role_permissions[$role] = $roleRepo->getPermissionsForRole($role);
}

?>

<div class="card">
    <h2>Settings & Administration</h2>
    <?php include 'includes/settings_nav.php'; ?>
</div>

<div class="card">
    <h2>Role & Permission Management</h2>
    <p>Assign permissions to different user roles. The 'admin' role has all permissions by default and cannot be changed.</p>

    <form action="role_management.php" method="post">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <div class="table-container">
            <table class="styled-table">
                <thead>
                    <tr>
                        <th>Permission</th>
                        <th>Description</th>
                        <?php foreach ($all_roles as $role): ?>
                            <th style="text-align: center;"><?php echo ucfirst($role); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($all_permissions as $permission): ?>
                        <tr>
                            <td data-label="Permission"><strong><?php echo htmlspecialchars($permission['permission_key']); ?></strong></td>
                            <td data-label="Description"><?php echo htmlspecialchars($permission['description']); ?></td>
                            <?php foreach ($all_roles as $role): ?>
                                <td data-label="<?php echo ucfirst($role); ?>" style="text-align: center;">
                                    <?php
                                        $is_checked = in_array($permission['permission_key'], $role_permissions[$role]);
                                        $is_admin = ($role === 'admin');
                                    ?>
                                    <input 
                                        type="checkbox" 
                                        name="permissions[<?php echo $role; ?>][]" 
                                        value="<?php echo $permission['id']; ?>"
                                        <?php if ($is_checked) echo 'checked'; ?>
                                        <?php if ($is_admin) echo 'disabled'; ?>
                                        style="transform: scale(1.5);"
                                    >
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="form-actions">
            <button type="submit" name="save_permissions" class="btn">Save Changes</button>
        </div>
    </form>
</div>

<?php
include 'includes/footer.php';
?>