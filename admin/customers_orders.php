<?php
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION['customer_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$allowed_statuses = ['Pending', 'Processing', 'Completed', 'Cancelled'];
function admin_request_string($value)
{
    return is_string($value) ? trim($value) : '';
}

$active_tab = admin_request_string($_GET['tab'] ?? 'customers');
if (!in_array($active_tab, ['customers', 'orders'], true)) {
    $active_tab = 'customers';
}

if (!isset($_SESSION['order_csrf_token']) || !is_string($_SESSION['order_csrf_token'])) {
    $_SESSION['order_csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['order_csrf_token'];
$message = '';
$message_type = '';

function escape_admin_value($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted_token = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted_token)) {
        $submitted_token = '';
    }
    $order_id = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
    $status = admin_request_string($_POST['status'] ?? '');

    if (!hash_equals($csrf_token, $submitted_token)) {
        $message = 'The form session expired. Please try again.';
        $message_type = 'error';
    } elseif (!$order_id) {
        $message = 'Invalid order selected.';
        $message_type = 'error';
    } elseif (!in_array($status, $allowed_statuses, true)) {
        $message = 'Invalid order status.';
        $message_type = 'error';
    } else {
        $update_stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
        $update_stmt->bind_param("si", $status, $order_id);

        if ($update_stmt->execute()) {
            $message = 'Order status updated successfully.';
            $message_type = 'success';
        } else {
            $message = 'Unable to update the order status.';
            $message_type = 'error';
        }

        $update_stmt->close();
    }

    $active_tab = 'orders';
}

$customer_search = admin_request_string($_GET['customer_search'] ?? ($active_tab === 'customers' ? ($_GET['search'] ?? '') : ''));
$order_search = admin_request_string($_GET['order_search'] ?? ($active_tab === 'orders' ? ($_GET['search'] ?? '') : ''));
$status_filter = admin_request_string($_GET['status'] ?? '');
$date_filter = admin_request_string($_GET['date'] ?? '');

if (!in_array($status_filter, $allowed_statuses, true)) {
    $status_filter = '';
}
if ($date_filter !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_filter)) {
    $date_filter = '';
}

$customer_view_id = filter_var(
    $_GET['customer_id'] ?? ($active_tab === 'customers' ? ($_GET['view'] ?? null) : null),
    FILTER_VALIDATE_INT
);
$order_view_id = filter_var(
    $_GET['order_id'] ?? ($active_tab === 'orders' ? ($_GET['view'] ?? null) : null),
    FILTER_VALIDATE_INT
);

$customer_detail = null;
$customer_history = null;
if ($customer_view_id) {
    $detail_stmt = $conn->prepare(
        "SELECT id, full_name, email, phone, role, created_at,
                (SELECT COUNT(*) FROM school_fee_payments sfp WHERE sfp.customer_id = customers.id) AS fee_count
         FROM customers WHERE id = ?"
    );
    $detail_stmt->bind_param("i", $customer_view_id);
    $detail_stmt->execute();
    $customer_detail = $detail_stmt->get_result()->fetch_assoc();
    $detail_stmt->close();

    if ($customer_detail) {
        $history_stmt = $conn->prepare(
            "SELECT id, total_amount, status, payment_status, paystack_reference, created_at
             FROM orders WHERE customer_id = ?
             ORDER BY created_at DESC"
        );
        $history_stmt->bind_param("i", $customer_view_id);
        $history_stmt->execute();
        $customer_history = $history_stmt->get_result();
    }
}

$customer_sql =
    "SELECT c.id, c.full_name, c.email, c.phone, c.created_at,
            (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count
     FROM customers c";
$customer_types = '';
$customer_params = [];
if ($customer_search !== '') {
    $search_pattern = '%' . $customer_search . '%';
    $customer_sql .= " WHERE c.full_name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?";
    $customer_types = 'sss';
    $customer_params = [$search_pattern, $search_pattern, $search_pattern];
}
$customer_sql .= " ORDER BY c.created_at DESC";
$customers_stmt = $conn->prepare($customer_sql);
if ($customer_params) {
    $customers_stmt->bind_param($customer_types, ...$customer_params);
}
$customers_stmt->execute();
$customers = $customers_stmt->get_result();

$order_sql =
    "SELECT o.id, o.total_amount, o.status, o.payment_status,
            o.paystack_reference, o.payment_channel, o.paid_at, o.created_at,
            c.full_name, c.email
     FROM orders o
     INNER JOIN customers c ON c.id = o.customer_id";
$order_where = [];
$order_types = '';
$order_params = [];
if ($order_search !== '') {
    $order_where[] = "(CAST(o.id AS CHAR) LIKE ? OR c.full_name LIKE ? OR c.email LIKE ?)";
    $search_pattern = '%' . $order_search . '%';
    $order_types .= 'sss';
    $order_params[] = $search_pattern;
    $order_params[] = $search_pattern;
    $order_params[] = $search_pattern;
}
if ($status_filter !== '') {
    $order_where[] = "o.status = ?";
    $order_types .= 's';
    $order_params[] = $status_filter;
}
if ($date_filter !== '') {
    $order_where[] = "DATE(o.created_at) = ?";
    $order_types .= 's';
    $order_params[] = $date_filter;
}
if ($order_where) {
    $order_sql .= " WHERE " . implode(" AND ", $order_where);
}
$order_sql .= " ORDER BY o.created_at DESC";
$orders_stmt = $conn->prepare($order_sql);
if ($order_params) {
    $orders_stmt->bind_param($order_types, ...$order_params);
}
$orders_stmt->execute();
$orders = $orders_stmt->get_result();

$selected_order = null;
$selected_items = null;
if ($order_view_id) {
    $selected_stmt = $conn->prepare(
        "SELECT o.id, o.total_amount, o.status, o.payment_status,
                o.paystack_reference, o.payment_channel, o.paid_at, o.created_at,
                c.full_name, c.email, c.phone
         FROM orders o
         INNER JOIN customers c ON c.id = o.customer_id
         WHERE o.id = ?"
    );
    $selected_stmt->bind_param("i", $order_view_id);
    $selected_stmt->execute();
    $selected_order = $selected_stmt->get_result()->fetch_assoc();
    $selected_stmt->close();

    if ($selected_order) {
        $items_stmt = $conn->prepare(
            "SELECT oi.quantity, oi.price, p.name, p.image
             FROM order_items oi
             INNER JOIN products p ON p.id = oi.product_id
             WHERE oi.order_id = ?"
        );
        $items_stmt->bind_param("i", $order_view_id);
        $items_stmt->execute();
        $selected_items = $items_stmt->get_result();
    }
}
$swal_alert = $message !== ''
    ? [
        'icon' => $message_type === 'success' ? 'success' : 'error',
        'title' => $message_type === 'success' ? 'Order Updated' : 'Update Error',
        'text' => $message,
    ]
    : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers &amp; Orders | Camied Behills International School</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=20261212b">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_header.php'; ?>

<main class="admin-container page-content">
    <div class="admin-heading">
        <h1>Customers &amp; Orders</h1>
        <p>View customer accounts and manage order fulfilment statuses.</p>
    </div>

    <?php if ($message !== ''): ?>
        <div class="message <?php echo escape_admin_value($message_type); ?>"><?php echo escape_admin_value($message); ?></div>
    <?php endif; ?>

    <nav class="admin-tabs" aria-label="Customers and orders">
        <a class="admin-tab <?php echo $active_tab === 'customers' ? 'active' : ''; ?>"
           href="customers_orders.php?tab=customers" <?php echo $active_tab === 'customers' ? 'aria-current="page"' : ''; ?>>Customers</a>
        <a class="admin-tab <?php echo $active_tab === 'orders' ? 'active' : ''; ?>"
           href="customers_orders.php?tab=orders" <?php echo $active_tab === 'orders' ? 'aria-current="page"' : ''; ?>>Orders</a>
    </nav>

    <?php if ($active_tab === 'customers'): ?>
        <?php if ($customer_detail): ?>
            <section class="admin-panel">
                <h2 style="color: var(--navy); margin-bottom: 14px;"><?php echo escape_admin_value($customer_detail['full_name']); ?> - Order History</h2>
                <div class="detail-grid">
                    <div class="detail-item"><strong>Email:</strong><br><?php echo escape_admin_value($customer_detail['email']); ?></div>
                    <div class="detail-item"><strong>Phone:</strong><br><?php echo escape_admin_value($customer_detail['phone'] ?: 'Not provided'); ?></div>
                    <div class="detail-item"><strong>Role:</strong><br><?php echo escape_admin_value($customer_detail['role']); ?></div>
                    <div class="detail-item"><strong>Registration Date:</strong><br><?php echo escape_admin_value(date('d M Y H:i', strtotime($customer_detail['created_at']))); ?></div>
                    <div class="detail-item"><strong>Orders Placed:</strong><br><?php echo (int) $customer_history->num_rows; ?></div>
                    <div class="detail-item"><strong>Fee Payment Requests:</strong><br><?php echo (int) $customer_detail['fee_count']; ?></div>
                </div>
                <div class="table-wrapper">
                    <table class="admin-table">
                        <thead><tr><th>Order ID</th><th>Date</th><th>Total</th><th>Payment</th><th>Reference</th><th>Order Status</th><th>Action</th></tr></thead>
                        <tbody>
                        <?php if ($customer_history->num_rows > 0): ?>
                            <?php while ($history_order = $customer_history->fetch_assoc()): ?>
                                <tr>
                                    <td>#<?php echo (int) $history_order['id']; ?></td>
                                    <td><?php echo escape_admin_value(date('d M Y H:i', strtotime($history_order['created_at']))); ?></td>
                                    <td><strong>GH₵<?php echo number_format((float) $history_order['total_amount'], 2); ?></strong></td>
                                    <td><?php echo escape_admin_value($history_order['payment_status'] ?: 'Not tracked'); ?></td>
                                    <td><?php echo escape_admin_value($history_order['paystack_reference'] ?: 'Not available'); ?></td>
                                    <td><?php echo escape_admin_value($history_order['status']); ?></td>
                                    <td><a class="admin-button" href="customers_orders.php?tab=orders&amp;order_id=<?php echo (int) $history_order['id']; ?>">View Order</a></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="7">This customer has not placed any orders.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <p style="margin-top: 16px;"><a class="btn btn-secondary" href="customers_orders.php?tab=customers">Back to Customers</a></p>
            </section>
        <?php endif; ?>

        <section class="admin-panel">
            <form method="GET" action="customers_orders.php" class="filter-form">
                <input type="hidden" name="tab" value="customers">
                <div>
                    <label for="customer-search">Search customers</label>
                    <input id="customer-search" type="search" name="customer_search" maxlength="150"
                           value="<?php echo escape_admin_value($customer_search); ?>"
                           placeholder="Name, email or phone">
                </div>
                <button type="submit" class="admin-button">Search</button>
                <?php if ($customer_search !== ''): ?><a class="btn btn-secondary" href="customers_orders.php?tab=customers">Clear</a><?php endif; ?>
            </form>
            <div class="table-wrapper">
                <table class="admin-table">
                    <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Registration Date</th><th>Orders</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php if ($customers->num_rows > 0): ?>
                        <?php while ($customer = $customers->fetch_assoc()): ?>
                            <tr>
                                <td><strong><?php echo escape_admin_value($customer['full_name']); ?></strong></td>
                                <td><?php echo escape_admin_value($customer['email']); ?></td>
                                <td><?php echo escape_admin_value($customer['phone'] ?: 'Not provided'); ?></td>
                                <td><?php echo escape_admin_value(date('d M Y', strtotime($customer['created_at']))); ?></td>
                                <td><?php echo (int) $customer['order_count']; ?></td>
                                <td><a class="admin-button" href="customers_orders.php?tab=customers&amp;customer_id=<?php echo (int) $customer['id']; ?>">Order History</a></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="6">No customers found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php else: ?>
        <?php if ($selected_order): ?>
            <section class="admin-panel">
                <h2 style="color: var(--navy); margin-bottom: 14px;">Order #<?php echo (int) $selected_order['id']; ?> Details</h2>
                <div class="detail-grid">
                    <div class="detail-item"><strong>Customer:</strong> <?php echo escape_admin_value($selected_order['full_name']); ?></div>
                    <div class="detail-item"><strong>Email:</strong> <?php echo escape_admin_value($selected_order['email']); ?></div>
                    <div class="detail-item"><strong>Phone:</strong> <?php echo escape_admin_value($selected_order['phone'] ?: 'Not provided'); ?></div>
                    <div class="detail-item"><strong>Order Fulfilment Status:</strong> <?php echo escape_admin_value($selected_order['status']); ?></div>
                    <div class="detail-item"><strong>Payment Status:</strong> <?php echo escape_admin_value($selected_order['payment_status'] ?: 'Not tracked'); ?></div>
                    <div class="detail-item"><strong>Transaction Reference:</strong> <?php echo escape_admin_value($selected_order['paystack_reference'] ?: 'Not available'); ?></div>
                    <div class="detail-item"><strong>Payment Channel:</strong> <?php echo escape_admin_value($selected_order['payment_channel'] ?: 'Not available'); ?></div>
                    <div class="detail-item"><strong>Payment Date:</strong> <?php echo $selected_order['paid_at'] ? escape_admin_value(date('d M Y H:i', strtotime($selected_order['paid_at']))) : 'Not paid'; ?></div>
                    <div class="detail-item"><strong>Date:</strong> <?php echo escape_admin_value(date('d M Y H:i', strtotime($selected_order['created_at']))); ?></div>
                    <div class="detail-item"><strong>Total:</strong> GH₵<?php echo number_format((float) $selected_order['total_amount'], 2); ?></div>
                </div>
                <h3 style="margin: 20px 0 12px; color: var(--navy);">Purchased Products</h3>
                <div class="table-wrapper">
                    <table class="admin-table">
                        <thead><tr><th>Image</th><th>Product</th><th>Quantity</th><th>Unit Price</th><th>Subtotal</th></tr></thead>
                        <tbody>
                        <?php if ($selected_items && $selected_items->num_rows > 0): ?>
                            <?php while ($item = $selected_items->fetch_assoc()): ?>
                                <tr>
                                    <td><?php if ($item['image']): ?><img class="item-thumbnail" src="../assets/images/<?php echo rawurlencode((string) $item['image']); ?>" alt=""><?php endif; ?></td>
                                    <td><?php echo escape_admin_value($item['name']); ?></td>
                                    <td><?php echo (int) $item['quantity']; ?></td>
                                    <td>GH₵<?php echo number_format((float) $item['price'], 2); ?></td>
                                    <td><strong>GH₵<?php echo number_format((float) $item['price'] * (int) $item['quantity'], 2); ?></strong></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="5">No products found for this order.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <p style="margin-top: 16px;"><a class="btn btn-secondary" href="customers_orders.php?tab=orders">Back to Orders</a></p>
            </section>
        <?php endif; ?>

        <section class="admin-panel">
            <form method="GET" action="customers_orders.php" class="filter-form">
                <input type="hidden" name="tab" value="orders">
                <div>
                    <label for="order-search">Search orders</label>
                    <input id="order-search" type="search" name="order_search" maxlength="150"
                           value="<?php echo escape_admin_value($order_search); ?>"
                           placeholder="Order ID, customer or email">
                </div>
                <div>
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="">All statuses</option>
                        <?php foreach ($allowed_statuses as $status): ?>
                            <option value="<?php echo escape_admin_value($status); ?>" <?php echo $status_filter === $status ? 'selected' : ''; ?>><?php echo escape_admin_value($status); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="date">Order date</label>
                    <input id="date" type="date" name="date" value="<?php echo escape_admin_value($date_filter); ?>">
                </div>
                <button type="submit" class="admin-button">Search / Filter</button>
                <a class="btn btn-secondary" href="customers_orders.php?tab=orders">Clear</a>
            </form>
            <div class="table-wrapper">
                <table class="admin-table">
                    <thead><tr><th>Order ID</th><th>Customer</th><th>Date</th><th>Total</th><th>Payment Status</th><th>Reference</th><th>Order Status</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php if ($orders->num_rows > 0): ?>
                        <?php while ($order = $orders->fetch_assoc()): ?>
                            <tr>
                                <td><strong>#<?php echo (int) $order['id']; ?></strong></td>
                                <td><?php echo escape_admin_value($order['full_name']); ?><br><small><?php echo escape_admin_value($order['email']); ?></small></td>
                                <td><?php echo escape_admin_value(date('d M Y H:i', strtotime($order['created_at']))); ?></td>
                                <td><strong>GH₵<?php echo number_format((float) $order['total_amount'], 2); ?></strong></td>
                                <td><?php echo escape_admin_value($order['payment_status'] ?: 'Not tracked'); ?></td>
                                <td><?php echo escape_admin_value($order['paystack_reference'] ?: 'Not available'); ?></td>
                                <td>
                                    <form method="POST" action="customers_orders.php?tab=orders" class="status-form js-confirm-order-status" data-order-id="<?php echo (int) $order['id']; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo escape_admin_value($csrf_token); ?>">
                                        <input type="hidden" name="order_id" value="<?php echo (int) $order['id']; ?>">
                                        <select name="status" aria-label="Order status">
                                            <?php foreach ($allowed_statuses as $status): ?>
                                                <option value="<?php echo escape_admin_value($status); ?>" <?php echo $order['status'] === $status ? 'selected' : ''; ?>><?php echo escape_admin_value($status); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit">Update</button>
                                    </form>
                                </td>
                                <td><a class="admin-button" href="customers_orders.php?tab=orders&amp;order_id=<?php echo (int) $order['id']; ?>">View</a></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="8">No orders found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
