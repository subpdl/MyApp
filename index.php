<?php
// /path/to/your/project/computer_shop/index.php

require_once 'includes/db.php';

// If user is logged in, redirect to dashboard
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit();
} else {
    // Otherwise, redirect to login page
    header('Location: login.php');
    exit();
}
?>
