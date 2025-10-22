<?php
// /path/to/your/project/computer_shop/login.php

require_once 'includes/db.php';
require_once 'includes/AuthRepository.php';

// If the user is already logged in, redirect them to the dashboard
if (isset($_SESSION["user_id"])) {
    header("location: dashboard.php");
    exit();
}

$error_message = '';
$authRepo = new AuthRepository($conn);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $_POST['username'];
    $password = $_POST['password'];

    if (empty($username) || empty($password)) {
        $error_message = "Please enter both username and password.";
    } else {
        $user = $authRepo->login($username, $password);

        if ($user) {
            // Password is correct, so start a new session
            session_regenerate_id(true); // Regenerate session ID for security
            
            // Store data in session variables
            $_SESSION["user_id"] = $user['id'];
            $_SESSION["username"] = $user['username'];
            $_SESSION["role"] = $user['role'];
            $_SESSION["full_name"] = $user['full_name'];

            // Redirect user to dashboard
            header("location: dashboard.php");
            exit();
        } else {
            $error_message = "Invalid username or password.";
        }
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Computer Shop</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="login-container">
        <div class="login-box">
            <div class="login-logo">
                <i class="fa-solid fa-store"></i>
            </div>
            <h2>Shop Management Login</h2>
            <?php if (!empty($error_message)): ?>
                <div class="error-message"><?php echo $error_message; ?></div>
            <?php endif; ?>
            <form action="login.php" method="post">
                <div class="input-group">
                    <i class="fa-solid fa-user input-icon"></i>
                    <input type="text" id="username" name="username" required>
                </div>
                <div class="input-group">
                    <i class="fa-solid fa-lock input-icon"></i>
                    <input type="password" id="password" name="password" required>
                </div>
                <button type="submit" class="btn-login">
                    <i class="fa-solid fa-right-to-bracket"></i> Login
                </button>
            </form>
        </div>
    </div>
</body>
</html>
