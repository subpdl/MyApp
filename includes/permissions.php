<?php

/**
 * Defines the permissions for each role.
 * This provides a single source of truth for access control.
 */
function get_role_permissions($role) {
    global $conn; // Use the global database connection from db.php

    // The 'admin' role implicitly has all permissions.
    if ($role === 'admin') {
        $stmt = $conn->prepare("SELECT permission_key FROM permissions");
    } else {
        $stmt = $conn->prepare("
            SELECT p.permission_key 
            FROM role_permissions rp 
            JOIN permissions p ON rp.permission_id = p.id 
            WHERE rp.role = ?
        ");
        $stmt->bind_param("s", $role);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $permissions = [];
    while ($row = $result->fetch_assoc()) {
        $permissions[] = $row['permission_key'];
    }
    return $permissions;
}

function has_permission($permission) {
    $user_role = $_SESSION['role'] ?? 'guest';

    // Fetch permissions dynamically
    $user_permissions = get_role_permissions($user_role); 
    return in_array($permission, $user_permissions);
}
?>