<?php
if (!function_exists('escape_account_value')) {
    function escape_account_value($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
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
<?php require BASE_PATH . '/includes/header.php'; ?>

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

<?php require BASE_PATH . '/includes/footer.php'; ?>
</body>
</html>
