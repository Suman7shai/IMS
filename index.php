<?php

if (session_status() === PHP_SESSION_NONE){
  session_start();
}

if (isset($_SESSION['user_id'])) {
  header("Location: /Project_IMS/dashboard.php");
  exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>StockSync | Login</title>
    <link rel="icon" type="image/png" href="/Project_IMS/assests/img/StockSync-transparent.png">
    <link rel="stylesheet" href="/Project_IMS/assests/css/index.css">
</head>
<body>
    <main class="auth-shell">
        <h1 class="brand-title">StockSync</h1>
        <section class="auth-card">
            <div class="auth-copy">
                <p class="eyebrow">Welcome back</p>
                <h1 class="form-title">Login</h1>
                <p class="auth-text">Enter your username and password to access your dashboard</p>
            </div>

            <form class="auth-form" action="/Project_IMS/auth/login.php" method="post" autocomplete="off">
                <?php if (isset($_SESSION['error'])): ?>
                    <p style="color:red;"><?= htmlspecialchars($_SESSION['error']); ?></p>
                    <?php unset($_SESSION['error']); ?>
                <?php endif; ?>
                <label for="username">Username</label>
                <input type="text" id="username" name="username" pattern="[A-Za-z0-9_]{3,30}" title="Username must be 3-30 characters using letters, numbers, or underscores." maxlength="30" required autocomplete="off">
                <label for="password">Password</label>  
                <div class="password-field">
                    <input type="password" id="password" name="password" required autocomplete="off">

                </div>

                <button type="submit" class="primary-btn" id="login-btn">Login</button>

            </form>
        </section>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="/Project_IMS/assests/js/logic.js"></script>
</body>
</html>