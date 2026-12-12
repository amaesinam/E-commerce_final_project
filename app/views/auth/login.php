<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>

<body>

<?php require BASE_PATH . '/includes/header.php'; ?>

<main class="page-content">
    <div class="auth-container">
        <div class="auth-brand-header">
            <img src="assets/images/School%20Logo.png" alt="Camied Behills International School Logo" class="auth-logo-img" style="height: 76px; width: auto;">
        </div>
        <h1>Welcome Back</h1>
        <p>Log in to your Camied Behills International School account.</p>

        <?php if (!empty($message)): ?>
            <div class="message error" role="alert">
                <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['login_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

            <label for="login-email">Email Address</label>
            <input id="login-email" type="email" name="email" autocomplete="email" required>

            <label for="login-password">Password</label>
            <input id="login-password" type="password" name="password" autocomplete="current-password" required>

            <button type="submit">Login</button>
        </form>

        <p class="auth-footer-link">
            Don't have an account?
            <a href="register.php">Register here</a>
        </p>
    </div>
</main>

<?php require BASE_PATH . '/includes/footer.php'; ?>

</body>
</html>
