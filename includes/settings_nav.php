<?php
$current_setting_page = basename($_SERVER['PHP_SELF']);
?>
<div class="tab-nav">
    <a href="settings.php" class="tab-link <?php echo ($current_setting_page == 'settings.php') ? 'active' : ''; ?>"><i class="fa-solid fa-sliders"></i> General Settings</a>
    <a href="users.php" class="tab-link <?php echo in_array($current_setting_page, ['users.php', 'edit_user.php']) ? 'active' : ''; ?>"><i class="fa-solid fa-users-cog"></i> User Management</a>
    <a href="manage_roles.php" class="tab-link <?php echo ($current_setting_page == 'manage_roles.php') ? 'active' : ''; ?>"><i class="fa-solid fa-user-tag"></i> Manage Roles</a>
    <a href="role_management.php" class="tab-link <?php echo ($current_setting_page == 'role_management.php') ? 'active' : ''; ?>"><i class="fa-solid fa-user-shield"></i> Role Permissions</a>
    <a href="audit_log.php" class="tab-link <?php echo ($current_setting_page == 'audit_log.php') ? 'active' : ''; ?>"><i class="fa-solid fa-history"></i> Audit Log</a>
    <a href="system_reset.php" class="tab-link <?php echo ($current_setting_page == 'system_reset.php') ? 'active' : ''; ?>"><i class="fa-solid fa-power-off"></i> System</a>
</div>