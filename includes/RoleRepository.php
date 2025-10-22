<?php

class RoleRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Get all defined roles from the users table.
     * @return array
     */
    public function getAllRoles(): array
    {
        $result = $this->conn->query("SELECT role_name FROM roles ORDER BY role_name ASC");
        return array_column($result->fetch_all(MYSQLI_ASSOC), 'role_name');
    }

    /**
     * Get all defined roles with their details.
     * @return array
     */
    public function getAllRolesWithDetails(): array
    {
        $result = $this->conn->query("SELECT id, role_name, description FROM roles ORDER BY role_name ASC");
        if (!$result) return [];
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Get all available permissions from the permissions table.
     * @return array
     */
    public function getAllPermissions(): array
    {
        $result = $this->conn->query("SELECT id, permission_key, description FROM permissions ORDER BY permission_key");
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Get all permissions assigned to a specific role.
     * @param string $role
     * @return array
     */
    public function getPermissionsForRole(string $role): array
    {
        $stmt = $this->conn->prepare("SELECT p.permission_key FROM role_permissions rp JOIN permissions p ON rp.permission_id = p.id WHERE rp.role = ?");
        $stmt->bind_param("s", $role);
        $stmt->execute();
        $result = $stmt->get_result();
        $permissions = [];
        while ($row = $result->fetch_assoc()) {
            $permissions[] = $row['permission_key'];
        }
        return $permissions;
    }

    /**
     * Update the permissions for a given role.
     * @param string $role
     * @param array $permission_ids
     * @return bool
     */
    public function updateRolePermissions(string $role, array $permission_ids): bool
    {
        $this->conn->begin_transaction();
        try {
            // Delete old permissions for the role
            $delete_stmt = $this->conn->prepare("DELETE FROM role_permissions WHERE role = ?");
            $delete_stmt->bind_param("s", $role);
            $delete_stmt->execute();

            // Insert new permissions
            if (!empty($permission_ids)) {
                $insert_stmt = $this->conn->prepare("INSERT INTO role_permissions (role, permission_id) VALUES (?, ?)");
                foreach ($permission_ids as $permission_id) {
                    $insert_stmt->bind_param("si", $role, $permission_id);
                    $insert_stmt->execute();
                }
            }

            $this->conn->commit();
            return true;
        } catch (Exception $e) {
            $this->conn->rollback();
            return false;
        }
    }

    /**
     * Creates a new role.
     * @param string $role_name
     * @param string|null $description
     * @return bool
     */
    public function createRole(string $role_name, ?string $description): bool
    {
        if (empty($role_name)) {
            throw new Exception("Role name cannot be empty.");
        }
        $stmt = $this->conn->prepare("INSERT INTO roles (role_name, description) VALUES (?, ?)");
        $stmt->bind_param("ss", $role_name, $description);
        return $stmt->execute();
    }

    /**
     * Deletes a role.
     * @param int $role_id
     * @return bool
     */
    public function deleteRole(int $role_id): bool
    {
        // First, check if the role is 'admin', which should not be deleted.
        $check_stmt = $this->conn->prepare("SELECT role_name FROM roles WHERE id = ?");
        $check_stmt->bind_param("i", $role_id);
        $check_stmt->execute();
        $role = $check_stmt->get_result()->fetch_assoc();

        if (!$role || $role['role_name'] === 'admin') {
            throw new Exception("This role cannot be deleted.");
        }
        $stmt = $this->conn->prepare("DELETE FROM roles WHERE id = ?");
        $stmt->bind_param("i", $role_id);
        return $stmt->execute();
    }
}