<?php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['customer_id'])) {
    header('Location: login.php');
    exit();
}

$customer_id = filter_var($_SESSION['customer_id'], FILTER_VALIDATE_INT);
if (!$customer_id) {
    header('Location: login.php');
    exit();
}

if (!isset($_SESSION['account_csrf_token']) || !is_string($_SESSION['account_csrf_token'])) {
    $_SESSION['account_csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$message_type = '';
$customer_stmt = $conn->prepare(
    "SELECT full_name, email, phone, password, role, created_at FROM customers WHERE id = ?"
);
if (!$customer_stmt) {
    http_response_code(500);
    exit('Unable to load your account right now.');
}
$customer_stmt->bind_param('i', $customer_id);
$customer_stmt->execute();
$customer = $customer_stmt->get_result()->fetch_assoc();
$customer_stmt->close();

if (!$customer) {
    header('Location: login.php');
    exit();
}

$is_admin_profile = ($customer['role'] ?? '') === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted_token = $_POST['csrf_token'] ?? null;
    if (
        !is_string($submitted_token)
        || !hash_equals($_SESSION['account_csrf_token'], $submitted_token)
    ) {
        $message = 'Your session expired. Reload the page and try again.';
        $message_type = 'error';
    } elseif (($_POST['action'] ?? '') === 'update_profile') {
        $full_name = trim(is_string($_POST['full_name'] ?? null) ? $_POST['full_name'] : '');
        $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
        $phone = trim(is_string($_POST['phone'] ?? null) ? $_POST['phone'] : '');

        if ($full_name === '' || strlen($full_name) > 255) {
            $message = 'Enter a valid full name.';
            $message_type = 'error';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            $message = 'Enter a valid email address.';
            $message_type = 'error';
        } elseif (!preg_match('/^[0-9+\s().-]{5,30}$/', $phone)) {
            $message = 'Enter a valid phone number.';
            $message_type = 'error';
        } else {
            $duplicate_stmt = $conn->prepare(
                'SELECT id FROM customers WHERE email = ? AND id <> ? LIMIT 1'
            );
            if (!$duplicate_stmt) {
                $message = 'Unable to verify that email address right now.';
                $message_type = 'error';
            } else {
                $duplicate_stmt->bind_param('si', $email, $customer_id);
                $duplicate_stmt->execute();
                $email_in_use = $duplicate_stmt->get_result()->num_rows > 0;
                $duplicate_stmt->close();

                if ($email_in_use) {
                    $message = 'That email address is already in use.';
                    $message_type = 'error';
                } else {
                    $update_stmt = $conn->prepare(
                        'UPDATE customers SET full_name = ?, email = ?, phone = ? WHERE id = ?'
                    );
                    if (!$update_stmt) {
                        $message = 'Unable to update your account right now.';
                        $message_type = 'error';
                    } else {
                        $update_stmt->bind_param('sssi', $full_name, $email, $phone, $customer_id);
                        if ($update_stmt->execute()) {
                            $customer['full_name'] = $full_name;
                            $customer['email'] = $email;
                            $customer['phone'] = $phone;
                            $_SESSION['customer_name'] = $full_name;
                            $_SESSION['customer_email'] = $email;
                            $message = 'Your account details have been updated.';
                            $message_type = 'success';
                        } else {
                            $message = 'Your account details could not be updated. Please try again.';
                            $message_type = 'error';
                        }
                        $update_stmt->close();
                    }
                }
            }
        }
    } elseif (($_POST['action'] ?? '') === 'change_password') {
        $current_password = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $new_password = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirm_password = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

        if (!password_verify($current_password, $customer['password'])) {
            $message = 'Your current password is incorrect.';
            $message_type = 'error';
        } elseif (strlen($new_password) < 8 || !preg_match('/[A-Za-z]/', $new_password) || !preg_match('/[0-9]/', $new_password)) {
            $message = 'Your new password must be at least 8 characters and include at least one letter and one number.';
            $message_type = 'error';
        } elseif ($new_password !== $confirm_password) {
            $message = 'The new password and confirmation do not match.';
            $message_type = 'error';
        } else {
            $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $password_stmt = $conn->prepare('UPDATE customers SET password = ? WHERE id = ?');
            if (!$password_stmt) {
                $message = 'Unable to change your password right now.';
                $message_type = 'error';
            } else {
                $password_stmt->bind_param('si', $password_hash, $customer_id);
                if ($password_stmt->execute()) {
                    $customer['password'] = $password_hash;
                    $message = 'Your password has been changed.';
                    $message_type = 'success';
                } else {
                    $message = 'Your password could not be changed. Please try again.';
                    $message_type = 'error';
                }
                $password_stmt->close();
            }
        }
    } else {
        $message = 'Choose a valid account action.';
        $message_type = 'error';
    }
}

$stat_one_label = 'Orders';
$stat_one_value = 0;
$stat_two_label = 'Fee Records';
$stat_two_value = 0;

if ($is_admin_profile) {
    $stat_one_label = 'Products';
    $p_res = $conn->query("SELECT COUNT(*) AS c FROM products");
    $stat_one_value = $p_res ? (int) $p_res->fetch_assoc()['c'] : 0;

    $stat_two_label = 'Total Orders';
    $o_res = $conn->query("SELECT COUNT(*) AS c FROM orders");
    $stat_two_value = $o_res ? (int) $o_res->fetch_assoc()['c'] : 0;
} else {
    $o_stmt = $conn->prepare("SELECT COUNT(*) AS c FROM orders WHERE customer_id = ?");
    if ($o_stmt) {
        $o_stmt->bind_param('i', $customer_id);
        $o_stmt->execute();
        $stat_one_value = (int) $o_stmt->get_result()->fetch_assoc()['c'];
        $o_stmt->close();
    }

    $f_stmt = $conn->prepare("SELECT COUNT(*) AS c FROM school_fee_payments WHERE customer_id = ?");
    if ($f_stmt) {
        $f_stmt->bind_param('i', $customer_id);
        $f_stmt->execute();
        $stat_two_value = (int) $f_stmt->get_result()->fetch_assoc()['c'];
        $f_stmt->close();
    }
}

function escape_account_value($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$name_parts = preg_split('/\s+/', trim((string) $customer['full_name']));
$initials = '';
foreach (array_slice($name_parts, 0, 2) as $part) {
    if ($part !== '') {
        $initials .= strtoupper(substr($part, 0, 1));
    }
}
if ($initials === '') {
    $initials = 'A';
}

$swal_alert = $message !== ''
    ? [
        'icon' => $message_type === 'success' ? 'success' : 'error',
        'title' => $message_type === 'success' ? 'Profile Updated' : 'Account Error',
        'text' => $message,
    ]
    : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>
<body>
<?php require __DIR__ . '/includes/header.php'; ?>

<main class="account-container page-content">
    <div class="dashboard-brand-banner">
        <img src="assets/images/School%20Logo.png" alt="Camied Behills International School Logo" class="dashboard-logo-img" style="height: 58px; width: auto;">
        <div>
            <h1 style="color: var(--navy); margin-bottom: 2px;">My Profile</h1>
            <p class="payments-intro" style="margin-bottom: 0;">Camied Behills International School — Manage your personal details and account password.</p>
        </div>
    </div>

    <section class="profile-overview">
        <div class="profile-identity">
            <div class="profile-avatar"><?php echo escape_account_value($initials); ?></div>
            <div>
                <h2><?php echo escape_account_value($customer['full_name']); ?></h2>
                <p><?php echo escape_account_value($customer['email']); ?></p>
                <span class="profile-role-pill">
                    <?php echo $is_admin_profile ? 'Administrator' : 'Parent / Customer'; ?>
                    | Member since <?php echo escape_account_value(date('M Y', strtotime($customer['created_at']))); ?>
                </span>
            </div>
        </div>
        <div class="profile-stats">
            <div class="profile-stat-box">
                <strong><?php echo $stat_one_value; ?></strong>
                <span><?php echo escape_account_value($stat_one_label); ?></span>
            </div>
            <div class="profile-stat-box">
                <strong><?php echo $stat_two_value; ?></strong>
                <span><?php echo escape_account_value($stat_two_label); ?></span>
            </div>
        </div>
    </section>

    <?php if ($message !== ''): ?>
        <p class="account-message <?php echo escape_account_value($message_type); ?>" role="status"><?php echo escape_account_value($message); ?></p>
    <?php endif; ?>

    <section class="account-card">
        <h2 style="color: var(--navy); margin-bottom: 8px;">Personal Details</h2>
        <form method="post" action="my_account.php" class="form-stack js-confirm-profile-save">
            <input type="hidden" name="csrf_token" value="<?php echo escape_account_value($_SESSION['account_csrf_token']); ?>">
            <input type="hidden" name="action" value="update_profile">
            <label for="full_name">Full name</label>
            <input id="full_name" type="text" name="full_name" maxlength="255" value="<?php echo escape_account_value($customer['full_name']); ?>" required>
            <label for="email">Email address</label>
            <input id="email" type="email" name="email" maxlength="254" value="<?php echo escape_account_value($customer['email']); ?>" required>
            <label for="phone">Phone number</label>
            <input id="phone" type="tel" name="phone" maxlength="30" value="<?php echo escape_account_value($customer['phone']); ?>" required>
            <button type="submit" class="btn btn-primary" style="margin-top: 20px;">Save Details</button>
        </form>
    </section>

    <section class="account-card">
        <h2 style="color: var(--navy); margin-bottom: 8px;">Change Password</h2>
        <form method="post" action="my_account.php" class="form-stack js-confirm-password-change">
            <input type="hidden" name="csrf_token" value="<?php echo escape_account_value($_SESSION['account_csrf_token']); ?>">
            <input type="hidden" name="action" value="change_password">
            <label for="current_password">Current password</label>
            <input id="current_password" type="password" name="current_password" autocomplete="current-password" required>
            <label for="new_password">New password (min 8 characters)</label>
            <input id="new_password" type="password" name="new_password" minlength="8" autocomplete="new-password" required>
            <label for="confirm_password">Confirm new password</label>
            <input id="confirm_password" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
            <button type="submit" class="btn btn-primary" style="margin-top: 20px;">Change Password</button>
        </form>
    </section>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
