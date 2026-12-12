<?php
require_once __DIR__ . '/includes/security.php';
require_once "config/database.php";

$message = "";
$messageType = "";

if (!isset($_SESSION['register_csrf_token']) || !is_string($_SESSION['register_csrf_token'])) {
    $_SESSION['register_csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submitted_token = $_POST['csrf_token'] ?? null;
    $full_name = trim(is_string($_POST['full_name'] ?? null) ? $_POST['full_name'] : '');
    $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
    $phone = trim(is_string($_POST['phone'] ?? null) ? $_POST['phone'] : '');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (
        !is_string($submitted_token)
        || !hash_equals($_SESSION['register_csrf_token'], $submitted_token)
    ) {
        $message = "Your registration form expired. Please reload and try again.";
        $messageType = "error";
    } elseif ($full_name === '' || $email === '' || $phone === '' || $password === '') {
        $message = "Please fill in all fields.";
        $messageType = "error";
    } elseif (strlen($full_name) > 150) {
        $message = "Full name must be 150 characters or fewer.";
        $messageType = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $message = "Please enter a valid email address.";
        $messageType = "error";
    } elseif (!preg_match('/^[0-9+\s().-]{5,20}$/', $phone)) {
        $message = "Please enter a valid phone number.";
        $messageType = "error";
    } elseif (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $message = "Password must be at least 8 characters and include at least one letter and one number.";
        $messageType = "error";
    } else {
        $check = $conn->prepare("SELECT id FROM customers WHERE email = ? LIMIT 1");
        if (!$check) {
            $message = "Registration is temporarily unavailable. Please try again.";
            $messageType = "error";
        } else {
            $check->bind_param("s", $email);
            $check->execute();
            $result = $check->get_result();

            if ($result->num_rows > 0) {
                $message = "This email is already registered.";
                $messageType = "error";
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare(
                    "INSERT INTO customers (full_name, email, phone, password, role)
                     VALUES (?, ?, ?, ?, 'customer')"
                );
                if (!$stmt) {
                    $message = "Registration failed. Please try again.";
                    $messageType = "error";
                } else {
                    $stmt->bind_param("ssss", $full_name, $email, $phone, $hashed_password);
                    if ($stmt->execute()) {
                        unset($_SESSION['register_csrf_token']);
                        $_SESSION['register_csrf_token'] = bin2hex(random_bytes(32));
                        $message = "Registration successful! You can now log in.";
                        $messageType = "success";
                    } else {
                        $message = "Registration failed. Please try again.";
                        $messageType = "error";
                    }
                    $stmt->close();
                }
            }
            $check->close();
        }
    }
}
$swal_alert = null;
if ($message !== '') {
    $swal_alert = [
        'icon' => $messageType === 'success' ? 'success' : 'error',
        'title' => $messageType === 'success' ? 'Account Created' : 'Registration Error',
        'text' => $message,
        'redirectUrl' => $messageType === 'success' ? 'login.php' : '',
        'redirectLabel' => $messageType === 'success' ? 'Go to Login' : '',
    ];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>

<body>

<?php require __DIR__ . '/includes/header.php'; ?>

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

<?php require __DIR__ . '/includes/footer.php'; ?>

</body>
</html>

