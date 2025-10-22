<?php

class CategoryRepository {
    private $conn;

    public function __construct($db_connection) {
        $this->conn = $db_connection;
    }

    public function find($id) {
        $stmt = $this->conn->prepare("SELECT * FROM categories WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }

    public function findAll() {
        return $this->conn->query("SELECT * FROM categories ORDER BY name ASC");
    }

    public function save($name, $default_margin_percent = null, $id = null) {
        if ($id) {
            // Update
            $stmt = $this->conn->prepare("UPDATE categories SET name = ?, default_margin_percent = ? WHERE id = ?");
            $stmt->bind_param("sdi", $name, $default_margin_percent, $id);
        } else {
            // Insert
            $stmt = $this->conn->prepare("INSERT INTO categories (name, default_margin_percent) VALUES (?, ?)");
            $stmt->bind_param("sd", $name, $default_margin_percent);
        }
        return $stmt->execute();
    }

    public function delete($id) {
        $stmt = $this->conn->prepare("DELETE FROM categories WHERE id = ?");
        $stmt->bind_param("i", $id);
        return $stmt->execute();
    }

    public function requestChange($request_type, $target_id, $change_data, $user_id, $remarks) {
        $final_change_data = $change_data;

        // For edit requests, fetch original data and embed it.
        if ($request_type === 'edit_category' && $target_id) {
            $original_data = $this->find($target_id);
            if ($original_data) {
                $new_data = json_decode($change_data, true);
                $final_change_data = json_encode([
                    'original' => $original_data,
                    'new' => $new_data
                ]);
            }
        }

        $stmt = $this->conn->prepare(
            "INSERT INTO change_requests (request_type, target_id, request_data, requested_by_id, remarks, status) 
             VALUES (?, ?, ?, ?, ?, 'pending')"
        );
        if (!$stmt) {
            throw new Exception("Prepare statement failed: " . $this->conn->error);
        }

        $stmt->bind_param("sisis", $request_type, $target_id, $final_change_data, $user_id, $remarks);

        if (!$stmt->execute()) {
            throw new Exception("Execute failed: " . $stmt->error);
        }
        return $stmt->insert_id;
    }
}