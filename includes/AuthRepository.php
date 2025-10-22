<?php

class AuthRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Attempt to log in a user.
     * @param string $username
     * @param string $password
     * @return array|null The user data array on success, null on failure.
     */
    public function login(string $username, string $password): ?array
    {
        $stmt = $this->conn->prepare("SELECT id, username, password, role, full_name FROM users WHERE username = ?");
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                return $user; // Return user data on successful login
            }
        }
        return null; // Return null if user not found or password incorrect
    }
}
?>