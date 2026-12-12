<?php
if (!function_exists('escape_report_value')) {
    function escape_report_value($value)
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
    <title>Sales Reports &amp; Analytics | Camied Behills International School</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=20261212b">
</head>

<body>
<?php require BASE_PATH . '/includes/admin_header.php'; ?>

<main class="admin-container page-content">
    <div class="admin-heading">
        <h1>Sales Reports &amp; Analytics</h1>
        <p>Revenue includes only Paystack-verified successful payments; fulfilment status is tracked separately.</p>
    </div>

    <section class="filter-panel">
        <form method="GET" action="sales_reports.php" class="filter-form" id="report-filter">
            <div>
                <label for="period">Date Filter</label>
                <select id="period" name="period">
                    <option value="all" <?php echo $period === 'all' ? 'selected' : ''; ?>>All Time</option>
                    <option value="today" <?php echo $period === 'today' ? 'selected' : ''; ?>>Today</option>
                    <option value="week" <?php echo $period === 'week' ? 'selected' : ''; ?>>This Week</option>
                    <option value="month" <?php echo $period === 'month' ? 'selected' : ''; ?>>This Month</option>
                    <option value="custom" <?php echo $period === 'custom' ? 'selected' : ''; ?>>Custom Range</option>
                </select>
            </div>
            <div id="custom-range" class="custom-range <?php echo $period === 'custom' ? 'visible' : ''; ?>">
                <div>
                    <label for="from">From</label>
                    <input id="from" type="date" name="from" value="<?php echo escape_report_value($custom_from); ?>">
                </div>
                <div>
                    <label for="to">To</label>
                    <input id="to" type="date" name="to" value="<?php echo escape_report_value($custom_to); ?>">
                </div>
            </div>
            <button type="submit" class="admin-button">Apply Filter</button>
        </form>
    </section>

    <section class="summary-cards">
        <div class="summary-card"><h3>Total Orders</h3><h2><?php echo $summary['total_orders']; ?></h2></div>
        <div class="summary-card"><h3>Total Products Sold</h3><h2><?php echo $summary['total_products_sold']; ?></h2></div>
        <div class="summary-card successful-card"><h3>Verified Payment Revenue</h3><h2>GH₵<?php echo number_format($summary['total_revenue'], 2); ?></h2></div>
        <div class="summary-card pending-card"><h3>Pending Orders</h3><h2><?php echo $summary['pending_orders']; ?></h2></div>
        <div class="summary-card failed-card"><h3>Cancelled Orders</h3><h2><?php echo $summary['cancelled_orders']; ?></h2></div>
    </section>

    <section class="admin-panel">
        <h2 style="color: var(--navy); margin-bottom: 16px;">Verified Products Sold Report</h2>
        <div class="table-wrapper">
            <table class="admin-table">
                <thead><tr><th>Product Name</th><th>Quantity Sold</th><th>Revenue</th></tr></thead>
                <tbody>
                    <?php if ($product_report && $product_report->num_rows > 0): ?>
                        <?php while ($product = $product_report->fetch_assoc()): ?>
                            <tr>
                                <td><strong><?php echo escape_report_value($product['name']); ?></strong></td>
                                <td><?php echo (int) $product['quantity_sold']; ?></td>
                                <td><strong>GH₵<?php echo number_format((float) $product['product_revenue'], 2); ?></strong></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="3">No verified successful payments found for this date range.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="admin-panel">
        <h2 style="color: var(--navy); margin-bottom: 16px;">Sales History</h2>
        <div class="table-wrapper">
            <table class="admin-table">
                <thead><tr><th>Order</th><th>Customer</th><th>Date</th><th>Products</th><th>Total</th><th>Payment Status</th><th>Order Status</th></tr></thead>
                <tbody>
                    <?php if ($sales_history && $sales_history->num_rows > 0): ?>
                        <?php while ($order = $sales_history->fetch_assoc()): ?>
                            <tr>
                                <td><strong>#<?php echo (int) $order['id']; ?></strong></td>
                                <td><?php echo escape_report_value($order['full_name']); ?></td>
                                <td><?php echo date("d M Y H:i", strtotime($order['created_at'])); ?></td>
                                <td><?php echo escape_report_value($order['products'] ?: 'No items'); ?></td>
                                <td><strong>GH₵<?php echo number_format((float) $order['total_amount'], 2); ?></strong></td>
                                <td><?php echo escape_report_value($order['payment_status'] ?: 'Not tracked'); ?></td>
                                <td><?php echo escape_report_value($order['status']); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="7">No orders found for this date range.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<?php require BASE_PATH . '/includes/footer.php'; ?>
</body>
</html>
