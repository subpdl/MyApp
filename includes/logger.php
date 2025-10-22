<?php
function log_action($action, $details = '') {
    global $conn; // Use the global database connection

    $user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
    $username = isset($_SESSION['username']) ? $_SESSION['username'] : null;
    $ip_address = $_SERVER['REMOTE_ADDR'];

    // If details is an array or object, convert it to a JSON string
    if (is_array($details) || is_object($details)) {
        $details = json_encode($details);
    }

    $stmt = $conn->prepare("INSERT INTO audit_log (user_id, username, action, details, ip_address) VALUES (?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("issss", $user_id, $username, $action, $details, $ip_address);
        $stmt->execute();
        $stmt->close();
    } else {
        // Log error if statement preparation fails
        error_log("Failed to prepare audit log statement: " . $conn->error);
    }
}
?>