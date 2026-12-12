<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('escape_admin_header_value')) {
    function escape_admin_header_value($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$current_admin_page = basename($_SERVER['PHP_SELF'] ?? '');
?>
<header class="site-header admin-site-header">
    <a href="dashboard.php" class="logo" aria-label="Camied Behills International School Admin Dashboard">
        <img src="../assets/images/School%20Logo.png" alt="Camied Behills International School Logo" class="brand-logo-img" style="height: 44px; width: auto;">
        <span class="brand-text">
            <strong>CAMIED BEHILLS</strong>
            <span>ADMIN PORTAL</span>
        </span>
    </a>

    <button type="button" class="nav-toggle" aria-label="Toggle admin navigation" aria-expanded="false" aria-controls="admin-navigation">
        <span></span>
        <span></span>
        <span></span>
    </button>

    <div class="header-collapse" id="admin-navigation">
        <nav aria-label="Admin navigation">
            <a href="dashboard.php" class="<?php echo $current_admin_page === 'dashboard.php' ? 'is-active' : ''; ?>">Dashboard</a>
            <a href="manage_products.php" class="<?php echo $current_admin_page === 'manage_products.php' ? 'is-active' : ''; ?>">Manage Products</a>
            <a href="customers_orders.php" class="<?php echo in_array($current_admin_page, ['customers_orders.php', 'manage_customers.php', 'manage_orders.php'], true) ? 'is-active' : ''; ?>">Customers &amp; Orders</a>
            <a href="sales_reports.php" class="<?php echo $current_admin_page === 'sales_reports.php' ? 'is-active' : ''; ?>">Sales Reports</a>
            <a href="../school_fees.php">Pay School Fees</a>
            <a href="../my_fee_payments.php">My Fee Payments</a>
            <a href="../my_account.php">My Profile</a>
            <a href="../products.php">View Store</a>
        </nav>

        <div class="nav-buttons">
            <span class="user-greeting">
                Admin: <strong><?php echo escape_admin_header_value($_SESSION['customer_name'] ?? ''); ?></strong>
            </span>
            <a href="../logout.php" class="btn-outline-nav js-confirm-logout">Logout</a>
        </div>
    </div>
</header>
