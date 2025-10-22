<?php
// /path/to/your/project/computer_shop/includes/db.php

// Set the default timezone to Nepal for all database-connected operations
date_default_timezone_set('Asia/Kathmandu');

$db_host = 'localhost';
$db_user = 'root'; // Your MySQL username
$db_pass = '';     // Your MySQL password
$db_name = 'computer_shop_db';

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Start the session for user login management
if (session_status() == PHP_SESSION_NONE) {
    // Set more secure session cookie parameters
    $cookieParams = session_get_cookie_params();
    session_set_cookie_params([
        'lifetime' => $cookieParams['lifetime'],
        'path' => $cookieParams['path'],
        'domain' => $cookieParams['domain'],
        'secure' => isset($_SERVER['HTTPS']), // Only send cookie over HTTPS
        'httponly' => true, // Prevent JS access to the cookie
        'samesite' => 'Lax'
    ]);
    session_start();
}
?>
