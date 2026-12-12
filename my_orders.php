<?php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['customer_id']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin')) {
    header('Location: login.php');
    exit();
}

$customer_id = filter_var($_SESSION['customer_id'], FILTER_VALIDATE_INT);
if (!$customer_id) {
    header('Location: login.php');
    exit();
}

function escape_my_order_value($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$orders_stmt = $conn->prepare(
    "SELECT id, total_amount, status, payment_status, paystack_reference,
            payment_channel, paid_at, created_at
     FROM orders
     WHERE customer_id = ?
     ORDER BY created_at DESC"
);
$orders_stmt->bind_param('i', $customer_id);
$orders_stmt->execute();
$orders = $orders_stmt->get_result();
$items_stmt = $conn->prepare(
    "SELECT oi.quantity, oi.price, p.name, p.image
     FROM order_items oi
     LEFT JOIN products p ON p.id = oi.product_id
     WHERE oi.order_id = ?
     ORDER BY oi.id"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Orders | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>
<body>
<?php require __DIR__ . '/includes/header.php'; ?>
<main class="orders-container page-content">
    <div class="page-title-block">
        <h1>My Orders</h1>
        <p class="payments-intro">Review your previous purchases, quantities, totals, and payment status.</p>
    </div>

    <?php if ($orders->num_rows > 0): ?>
        <?php while ($order = $orders->fetch_assoc()): ?>
            <?php
            $payment_status = strtolower((string) $order['payment_status']);
            $payment_status_label = in_array($payment_status, ['pending', 'successful', 'failed'], true)
                ? ucfirst($payment_status)
                : 'Not tracked';
            $payment_status_class = in_array($payment_status, ['pending', 'successful', 'failed'], true)
                ? $payment_status
                : 'not-tracked';
            $order_status = strtolower((string) $order['status']);
            if (!in_array($order_status, ['pending', 'processing', 'completed', 'cancelled'], true)) {
                $order_status = 'pending';
            }
            $items_stmt->bind_param('i', $order['id']);
            $items_stmt->execute();
            $order_items = $items_stmt->get_result();
            ?>
            <section class="order-card">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                    <h2 style="color: var(--navy);">Order #<?php echo (int) $order['id']; ?></h2>
                    <span class="status <?php echo $order_status; ?>">Order: <?php echo escape_my_order_value(ucfirst($order_status)); ?></span>
                </div>
                <div class="order-summary">
                    <div><strong>Order Date:</strong><br><?php echo escape_my_order_value(date('d M Y H:i', strtotime($order['created_at']))); ?></div>
                    <div><strong>Total:</strong><br>GH₵<?php echo number_format((float) $order['total_amount'], 2); ?></div>
                    <div><strong>Payment Status:</strong><br><span class="status <?php echo $payment_status_class; ?>"><?php echo escape_my_order_value($payment_status_label); ?></span></div>
                    <div><strong>Transaction Reference:</strong><br><?php echo escape_my_order_value($order['paystack_reference'] ?: 'Not available'); ?></div>
                    <div><strong>Payment Channel:</strong><br><?php echo escape_my_order_value($order['payment_channel'] ?: 'Not available'); ?></div>
                    <div><strong>Payment Date:</strong><br><?php echo $order['paid_at'] ? escape_my_order_value(date('d M Y H:i', strtotime($order['paid_at']))) : 'Not paid'; ?></div>
                </div>
                <div class="order-items-wrap">
                    <table class="order-items">
                        <thead><tr><th>Product</th><th>Unit Price</th><th>Quantity</th><th>Subtotal</th></tr></thead>
                        <tbody>
                        <?php if ($order_items->num_rows > 0): ?>
                            <?php while ($item = $order_items->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <?php if (!empty($item['image'])): ?>
                                                <img class="order-image" src="assets/images/<?php echo rawurlencode((string) $item['image']); ?>" alt="">
                                            <?php endif; ?>
                                            <span><?php echo escape_my_order_value($item['name'] ?: 'Product unavailable'); ?></span>
                                        </div>
                                    </td>
                                    <td>GH₵<?php echo number_format((float) $item['price'], 2); ?></td>
                                    <td><?php echo (int) $item['quantity']; ?></td>
                                    <td><strong>GH₵<?php echo number_format((float) $item['price'] * (int) $item['quantity'], 2); ?></strong></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="4">No products were found for this order.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (in_array($payment_status, ['pending', 'failed'], true) && $order_status !== 'cancelled'): ?>
                    <a class="order-button" style="margin-top: 16px;" href="checkout.php?order_id=<?php echo (int) $order['id']; ?>">
                        <?php echo $payment_status === 'failed' ? 'Retry Payment' : 'Continue Payment'; ?>
                    </a>
                <?php endif; ?>
            </section>
        <?php endwhile; ?>
    <?php else: ?>
        <div class="empty-orders">
            <h2>No orders yet</h2>
            <p>Your completed checkouts will appear here.</p>
            <a class="order-button" href="products.php">Browse Products</a>
        </div>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
<?php
$items_stmt->close();
$orders_stmt->close();
?>
