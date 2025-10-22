<?php

class UserRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Find all users.
     * @return mysqli_result
     */
    public function findAll(): mysqli_result
    {
        return $this->conn->query("SELECT id, full_name, username, role, created_at FROM users ORDER BY full_name ASC");
    }

    /**
     * Create a new user.
     * @param string $full_name
     * @param string $username
     * @param string $password (plain text)
     * @param string $role
     * @return bool
     */
    public function create(string $full_name, string $username, string $password, string $role): bool
    {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $this->conn->prepare("INSERT INTO users (full_name, username, password, role) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $full_name, $username, $hashed_password, $role);
        return $stmt->execute();
    }

    /**
     * Delete a user by their ID.
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        // Prevent deleting the currently logged-in user
        if (isset($_SESSION['user_id']) && $id == $_SESSION['user_id']) {
            throw new Exception("You cannot delete your own account.");
        }

        $stmt = $this->conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $id);
        return $stmt->execute();
    }
}

?>