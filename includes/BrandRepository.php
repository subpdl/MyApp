<?php

class BrandRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    public function findAll(): mysqli_result
    {
        return $this->conn->query("SELECT * FROM brands ORDER BY name ASC");
    }

    public function find(int $id): ?array
    {
        $stmt = $this->conn->prepare("SELECT * FROM brands WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }

    public function save(string $name, ?int $id = null): bool
    {
        if ($id) {
            // Update
            $stmt = $this->conn->prepare("UPDATE brands SET name = ? WHERE id = ?");
            $stmt->bind_param("si", $name, $id);
        } else {
            // Create
            $stmt = $this->conn->prepare("INSERT INTO brands (name) VALUES (?)");
            $stmt->bind_param("s", $name);
        }
        return $stmt->execute();
    }

    public function delete(int $id): bool
    {
        $stmt = $this->conn->prepare("DELETE FROM brands WHERE id = ?");
        $stmt->bind_param("i", $id);
        return $stmt->execute();
    }

    /**
     * Creates a request to add, edit, or delete a brand.
     *
     * @param string $request_type Type of request ('add_brand', 'edit_brand', 'delete_brand').
     * @param int|null $target_id The ID of the brand to change (for edits/deletes).
     * @param string $request_data JSON encoded data for the change.
     * @param int $requested_by_id The ID of the user making the request.
     * @param string $remarks The reason for the change.
     * @return bool
     */
    public function requestChange(string $request_type, ?int $target_id, string $request_data, int $requested_by_id, string $remarks): bool
    {
        $final_change_data = $request_data;

        // For edit requests, fetch original data and embed it for comparison in the review modal.
        if ($request_type === 'edit_brand' && $target_id) {
            $original_data = $this->find($target_id);
            if ($original_data) {
                $new_data = json_decode($request_data, true);
                $final_change_data = json_encode([
                    'original' => $original_data,
                    'new' => $new_data
                ]);
            }
        }

        $stmt = $this->conn->prepare("INSERT INTO change_requests (request_type, target_id, request_data, requested_by_id, remarks, status) VALUES (?, ?, ?, ?, ?, 'pending')");
        $stmt->bind_param("sisis", $request_type, $target_id, $final_change_data, $requested_by_id, $remarks);
        return $stmt->execute();
    }
}
?>