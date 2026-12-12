<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>

<body>

<?php require BASE_PATH . '/includes/header.php'; ?>

<main class="page-content">
    <div class="auth-container">
        <div class="auth-brand-header">
            <img src="assets/images/School%20Logo.png" alt="Camied Behills International School Logo" class="auth-logo-img" style="height: 76px; width: auto;">
        </div>
        <h1>Create Account</h1>
        <p>Register to shop and pay school fees with Camied Behills International School.</p>

        <?php if (!empty($message)): ?>
            <div class="message <?php echo htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8'); ?>" role="status">
                <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['register_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <label for="reg-name">Full Name</label>
            <input id="reg-name" type="text" name="full_name" autocomplete="name" required>

            <label for="reg-email">Email Address</label>
            <input id="reg-email" type="email" name="email" autocomplete="email" required>

            <label for="reg-phone">Phone Number</label>
            <input id="reg-phone" type="tel" name="phone" autocomplete="tel" required>

            <label for="reg-password">Password (min 8 characters)</label>
            <input id="reg-password" type="password" name="password" minlength="8" autocomplete="new-password" required>

            <button type="submit">Create Account</button>
        </form>

        <p class="auth-footer-link">
            Already have an account?
            <a href="login.php">Login here</a>
        </p>
    </div>
</main>

<?php require BASE_PATH . '/includes/footer.php'; ?>

</body>
</html>
