<?php
require_once __DIR__ . '/cart_helpers.php';

if (!function_exists('escape_customer_header_value')) {
    function escape_customer_header_value($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$is_admin_header = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
$current_page = basename($_SERVER['PHP_SELF'] ?? '');
?>
<header class="site-header customer-site-header">
    <a href="index.php" class="logo" aria-label="Camied Behills International School Home">
        <img src="assets/images/School%20Logo.png" alt="Camied Behills International School Logo" class="brand-logo-img" style="height: 44px; width: auto;">
        <span class="brand-text">
            <strong>CAMIED BEHILLS</strong>
            <span>INTERNATIONAL SCHOOL</span>
        </span>
    </a>

    <button type="button" class="nav-toggle" aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="primary-navigation">
        <span></span>
        <span></span>
        <span></span>
    </button>

    <div class="header-collapse" id="primary-navigation">
        <nav aria-label="Main navigation">
            <a href="index.php" class="<?php echo $current_page === 'index.php' ? 'is-active' : ''; ?>">Home</a>
            <a href="products.php" class="<?php echo $current_page === 'products.php' ? 'is-active' : ''; ?>">Shop</a>
            <a href="school_fees.php" class="<?php echo $current_page === 'school_fees.php' ? 'is-active' : ''; ?>">School Fees</a>
            <?php if ($is_admin_header): ?>
                <a href="admin/dashboard.php">Admin Dashboard</a>
                <a href="my_fee_payments.php" class="<?php echo $current_page === 'my_fee_payments.php' ? 'is-active' : ''; ?>">Fee History</a>
                <a href="my_account.php" class="<?php echo $current_page === 'my_account.php' ? 'is-active' : ''; ?>">My Profile</a>
            <?php else: ?>
                <a href="cart.php" class="<?php echo $current_page === 'cart.php' ? 'is-active' : ''; ?>">
                    My Cart (<span class="cart-count" data-cart-count><?php echo store_cart_total_quantity(); ?></span>)
                </a>
                <?php if (isset($_SESSION['customer_id'])): ?>
                    <a href="my_orders.php" class="<?php echo $current_page === 'my_orders.php' ? 'is-active' : ''; ?>">My Orders</a>
                    <a href="my_fee_payments.php" class="<?php echo $current_page === 'my_fee_payments.php' ? 'is-active' : ''; ?>">Fee History</a>
                    <a href="my_account.php" class="<?php echo $current_page === 'my_account.php' ? 'is-active' : ''; ?>">My Profile</a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>

        <div class="nav-buttons">
            <?php if (isset($_SESSION['customer_id'])): ?>
                <span class="user-greeting">
                    <?php echo $is_admin_header ? 'Admin: ' : 'Hi, '; ?>
                    <strong><?php echo escape_customer_header_value($_SESSION['customer_name'] ?? ''); ?></strong>
                </span>
                <a href="logout.php" class="btn-outline-nav js-confirm-logout">Logout</a>
            <?php else: ?>
                <a href="login.php" class="btn-outline-nav <?php echo $current_page === 'login.php' ? 'is-active' : ''; ?>">Login</a>
                <a href="register.php" class="btn-solid-nav">Get Started</a>
            <?php endif; ?>
        </div>
    </div>
</header>
