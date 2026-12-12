<?php
/*
 * AI Contribution: 25%
 * Independent Contribution: 75%
 * Shared Declaration: Authentication & Profile Module (login.php, register.php, logout.php, my_account.php)
 *
 * AI-assisted sections:
 * - CSRF token validation, brute-force login lockout cooldown, and password complexity/rehash checks.
 * - Role-aware profile overview banner and SweetAlert2 validation feedback.
 *
 * Independently developed:
 * - Customer/admin authentication flow, registration form fields, and database user model.
 * - Password hashing integration, session lifecycle, and profile management requirements.
 */
require_once __DIR__ . '/includes/security.php';
require_once "config/database.php";

$message = "";
if (!isset($_SESSION['login_csrf_token']) || !is_string($_SESSION['login_csrf_token'])) {
    $_SESSION['login_csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submitted_token = $_POST['csrf_token'] ?? null;
    $lockout_until = (int) ($_SESSION['login_lockout_until'] ?? 0);

    if ($lockout_until > time()) {
        $wait_seconds = $lockout_until - time();
        $message = "Too many failed login attempts. Please wait {$wait_seconds} seconds and try again.";
    } elseif (
        !is_string($submitted_token)
        || !hash_equals($_SESSION['login_csrf_token'], $submitted_token)
    ) {
        $message = "Your login form expired. Reload the page and try again.";
    } else {
        $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || $password === '') {
            $message = "Incorrect email or password.";
        } else {
            $stmt = $conn->prepare("SELECT id, full_name, email, password, role FROM customers WHERE email = ? LIMIT 1");
            if (!$stmt) {
                $message = "Login is temporarily unavailable. Please try again.";
            } else {
                $stmt->bind_param("s", $email);
                if ($stmt->execute()) {
                    $result = $stmt->get_result();

                    if ($result->num_rows === 1) {
                        $customer = $result->fetch_assoc();

                        if (password_verify($password, $customer['password'])) {
                            if (password_needs_rehash($customer['password'], PASSWORD_DEFAULT)) {
                                $rehash = password_hash($password, PASSWORD_DEFAULT);
                                $rehash_stmt = $conn->prepare("UPDATE customers SET password = ? WHERE id = ?");
                                if ($rehash_stmt) {
                                    $cid = (int) $customer['id'];
                                    $rehash_stmt->bind_param('si', $rehash, $cid);
                                    $rehash_stmt->execute();
                                    $rehash_stmt->close();
                                }
                            }

                            session_regenerate_id(true);
                            unset($_SESSION['login_attempts'], $_SESSION['login_lockout_until'], $_SESSION['login_csrf_token']);

                            $_SESSION['customer_id'] = $customer['id'];
                            $_SESSION['customer_name'] = $customer['full_name'];
                            $_SESSION['customer_email'] = $customer['email'];
                            $_SESSION['role'] = $customer['role'];

                            if ($customer['role'] === 'admin') {
                                header("Location: admin/dashboard.php");
                            } else {
                                header("Location: index.php");
                            }
                            exit();
                        }
                    }

                    $attempts = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
                    $_SESSION['login_attempts'] = $attempts;
                    if ($attempts >= 5) {
                        $_SESSION['login_lockout_until'] = time() + 120;
                        $_SESSION['login_attempts'] = 0;
                        $message = "Too many failed login attempts. Please wait 2 minutes before trying again.";
                    } else {
                        $message = "Incorrect email or password.";
                    }
                } else {
                    $message = "Login is temporarily unavailable. Please try again.";
                }
                $stmt->close();
            }
        }
    }
}
$swal_alert = $message !== ''
    ? ['icon' => 'error', 'title' => 'Login Failed', 'text' => $message]
    : null;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>

<body>

<?php require __DIR__ . '/includes/header.php'; ?>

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

<?php require __DIR__ . '/includes/footer.php'; ?>

</body>
</html>