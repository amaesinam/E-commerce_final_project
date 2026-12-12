<?php
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION['customer_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

function escape_report_value($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$period = $_GET['period'] ?? 'all';
$custom_from = trim($_GET['from'] ?? '');
$custom_to = trim($_GET['to'] ?? '');

$valid_periods = ['all', 'today', 'week', 'month', 'custom'];
if (!in_array($period, $valid_periods, true)) {
    $period = 'all';
}

$date_condition = "";
$date_type = "";
$date_params = [];

if ($period === 'today') {
    $date_condition = "WHERE DATE(o.created_at) = CURDATE()";
} elseif ($period === 'week') {
    $date_condition = "WHERE o.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                        AND o.created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)";
} elseif ($period === 'month') {
    $date_condition = "WHERE o.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                        AND o.created_at < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)";
} elseif ($period === 'custom'
    && preg_match('/^\d{4}-\d{2}-\d{2}$/', $custom_from)
    && preg_match('/^\d{4}-\d{2}-\d{2}$/', $custom_to)
    && $custom_from <= $custom_to) {
    $date_condition = "WHERE o.created_at >= ?
                        AND o.created_at < DATE_ADD(?, INTERVAL 1 DAY)";
    $date_type = "ss";
    $date_params = [$custom_from, $custom_to];
} else {
    $custom_from = "";
    $custom_to = "";
    $period = 'all';
}

$summary = [
    'total_orders' => 0,
    'total_products_sold' => 0,
    'total_revenue' => 0,
    'pending_orders' => 0,
    'cancelled_orders' => 0
];

$summary_sql =
    "SELECT
        COUNT(DISTINCT o.id) AS total_orders,
        COALESCE(SUM(CASE WHEN o.payment_status = 'Successful'
                               AND o.paystack_reference IS NOT NULL
                               AND o.paid_at IS NOT NULL
                          THEN oi.quantity ELSE 0 END), 0) AS total_products_sold,
        COALESCE(SUM(CASE WHEN o.payment_status = 'Successful'
                               AND o.paystack_reference IS NOT NULL
                               AND o.paid_at IS NOT NULL
                          THEN oi.price * oi.quantity ELSE 0 END), 0) AS total_revenue,
        COUNT(DISTINCT CASE WHEN o.status = 'Pending' THEN o.id END) AS pending_orders,
        COUNT(DISTINCT CASE WHEN o.status = 'Cancelled' THEN o.id END) AS cancelled_orders
     FROM orders o
     LEFT JOIN order_items oi ON oi.order_id = o.id";

$summary_sql .= $date_condition ? " " . $date_condition : "";
$summary_stmt = $conn->prepare($summary_sql);

if ($date_params) {
    $summary_stmt->bind_param($date_type, ...$date_params);
}

$summary_stmt->execute();
$summary_row = $summary_stmt->get_result()->fetch_assoc();
$summary_stmt->close();

if ($summary_row) {
    $summary = [
        'total_orders' => (int) $summary_row['total_orders'],
        'total_products_sold' => (int) $summary_row['total_products_sold'],
        'total_revenue' => (float) $summary_row['total_revenue'],
        'pending_orders' => (int) $summary_row['pending_orders'],
        'cancelled_orders' => (int) $summary_row['cancelled_orders']
    ];
}

$product_sql =
    "SELECT p.id, p.name,
            SUM(oi.quantity) AS quantity_sold,
            SUM(oi.price * oi.quantity) AS product_revenue
     FROM order_items oi
     INNER JOIN orders o ON o.id = oi.order_id
     INNER JOIN products p ON p.id = oi.product_id
     WHERE o.payment_status = 'Successful'
       AND o.paystack_reference IS NOT NULL
       AND o.paid_at IS NOT NULL";

if ($period === 'today') {
    $product_sql .= " AND DATE(o.created_at) = CURDATE()";
} elseif ($period === 'week') {
    $product_sql .= " AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                      AND o.created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)";
} elseif ($period === 'month') {
    $product_sql .= " AND o.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                      AND o.created_at < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)";
} elseif ($period === 'custom' && $custom_from !== "" && $custom_to !== "") {
    $product_sql .= " AND o.created_at >= ? AND o.created_at < DATE_ADD(?, INTERVAL 1 DAY)";
}

$product_sql .= " GROUP BY p.id, p.name ORDER BY quantity_sold DESC, p.name ASC";
$product_stmt = $conn->prepare($product_sql);

if ($period === 'custom' && $custom_from !== "" && $custom_to !== "") {
    $product_stmt->bind_param("ss", $custom_from, $custom_to);
}

$product_stmt->execute();
$product_report = $product_stmt->get_result();

$history_sql =
    "SELECT o.id, o.total_amount, o.status, o.payment_status, o.created_at, c.full_name,
            GROUP_CONCAT(CONCAT(p.name, ' (', oi.quantity, ')') SEPARATOR ', ') AS products
     FROM orders o
     INNER JOIN customers c ON c.id = o.customer_id
     LEFT JOIN order_items oi ON oi.order_id = o.id
     LEFT JOIN products p ON p.id = oi.product_id";

if ($period === 'today') {
    $history_sql .= " WHERE DATE(o.created_at) = CURDATE()";
} elseif ($period === 'week') {
    $history_sql .= " WHERE o.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                      AND o.created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)";
} elseif ($period === 'month') {
    $history_sql .= " WHERE o.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                      AND o.created_at < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)";
} elseif ($period === 'custom' && $custom_from !== "" && $custom_to !== "") {
    $history_sql .= " WHERE o.created_at >= ? AND o.created_at < DATE_ADD(?, INTERVAL 1 DAY)";
}

$history_sql .= " GROUP BY o.id, o.total_amount, o.status, o.payment_status, o.created_at, c.full_name
                  ORDER BY o.created_at DESC";
$history_stmt = $conn->prepare($history_sql);

if ($period === 'custom' && $custom_from !== "" && $custom_to !== "") {
    $history_stmt->bind_param("ss", $custom_from, $custom_to);
}

$history_stmt->execute();
$sales_history = $history_stmt->get_result();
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
<?php require __DIR__ . '/../includes/admin_header.php'; ?>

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

<?php require __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
