<?php
if (!function_exists('escape_checkout_value')) {
    function escape_checkout_value($value)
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
    <title>Checkout | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>
<body>
<?php require BASE_PATH . '/includes/header.php'; ?>

<main class="checkout-container page-content">
    <div class="page-title-block">
        <h1>Review Your Order</h1>
        <p class="payments-intro">Check your items and total before continuing to secure Paystack checkout.</p>
    </div>

    <?php if ($message !== ''): ?>
        <div class="checkout-message <?php echo escape_checkout_value($message_type); ?>"><?php echo escape_checkout_value($message); ?></div>
    <?php endif; ?>

    <?php if ($current_order): ?>
        <section class="checkout-panel">
            <h2 style="color: var(--navy); margin-bottom: 8px;">Order #<?php echo (int) $current_order['id']; ?></h2>
            <p class="payments-intro" style="margin-bottom: 18px;">
                Payment: <strong><?php echo escape_checkout_value($current_order['payment_status'] ?: 'Not tracked'); ?></strong>
                &nbsp; | &nbsp; Order: <strong><?php echo escape_checkout_value($current_order['status']); ?></strong>
            </p>
            <div class="checkout-table-wrap">
                <table class="checkout-table">
                    <thead><tr><th>Product</th><th>Unit Price</th><th>Quantity</th><th>Subtotal</th></tr></thead>
                    <tbody>
                    <?php foreach ($current_order['items'] as $item): ?>
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <?php if (!empty($item['image'])): ?>
                                        <img class="checkout-image" src="assets/images/<?php echo rawurlencode((string) $item['image']); ?>" alt="">
                                    <?php endif; ?>
                                    <span><?php echo escape_checkout_value($item['name'] ?: 'Product unavailable'); ?></span>
                                </div>
                            </td>
                            <td>GH₵<?php echo CheckoutController::formatPesewas($item['price_pesewas'] === false ? 0 : $item['price_pesewas']); ?></td>
                            <td><?php echo (int) $item['quantity']; ?></td>
                            <td><strong>GH₵<?php echo CheckoutController::formatPesewas($item['subtotal_pesewas']); ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php $order_total_text = 'GH₵' . CheckoutController::formatPesewas($current_order['total_pesewas'] === false ? 0 : $current_order['total_pesewas']); ?>
            <div class="checkout-total">Grand Total: <?php echo $order_total_text; ?></div>

            <div class="checkout-actions">
                <?php if ($current_order['payment_status'] === 'Successful'): ?>
                    <a class="checkout-button" href="my_orders.php">Payment complete — view orders</a>
                <?php elseif (
                    in_array($current_order['payment_status'], ['Pending', 'Failed'], true)
                    && $current_order['status'] !== 'Cancelled'
                ): ?>
                    <form method="POST" action="checkout.php" class="js-confirm-paystack-order" data-order-total="<?php echo escape_checkout_value($order_total_text); ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo escape_checkout_value($_SESSION['shopping_checkout_csrf_token']); ?>">
                        <input type="hidden" name="order_id" value="<?php echo (int) $current_order['id']; ?>">
                        <button class="btn btn-gold" type="submit">
                            <?php echo $current_order['payment_status'] === 'Failed' ? 'Retry Payment' : 'Proceed to Payment'; ?>
                        </button>
                    </form>
                <?php else: ?>
                    <p>
                        <?php echo $current_order['status'] === 'Cancelled'
                            ? 'This order was cancelled and cannot be paid.'
                            : 'Payment is not enabled for this older order.'; ?>
                    </p>
                <?php endif; ?>
                <a class="btn btn-secondary" href="cart.php">Return to Cart</a>
                <a class="btn btn-secondary" href="my_orders.php">My Orders</a>
            </div>
        </section>
    <?php elseif ($cart_summary && $cart_summary['error'] === ''): ?>
        <section class="checkout-panel">
            <div class="checkout-table-wrap">
                <table class="checkout-table">
                    <thead><tr><th>Product</th><th>Unit Price</th><th>Quantity</th><th>Subtotal</th></tr></thead>
                    <tbody>
                    <?php foreach ($cart_summary['items'] as $item): ?>
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <?php if (!empty($item['image'])): ?>
                                        <img class="checkout-image" src="assets/images/<?php echo rawurlencode((string) $item['image']); ?>" alt="">
                                    <?php endif; ?>
                                    <span><?php echo escape_checkout_value($item['name']); ?></span>
                                </div>
                            </td>
                            <td>GH₵<?php echo CheckoutController::formatPesewas($item['price_pesewas']); ?></td>
                            <td><?php echo (int) $item['quantity']; ?></td>
                            <td><strong>GH₵<?php echo CheckoutController::formatPesewas($item['subtotal_pesewas']); ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php $cart_total_text = 'GH₵' . CheckoutController::formatPesewas($cart_summary['total']); ?>
            <div class="checkout-total">Grand Total: <?php echo $cart_total_text; ?></div>
            <div class="checkout-actions">
                <form method="POST" action="checkout.php" class="js-confirm-paystack-order" data-order-total="<?php echo escape_checkout_value($cart_total_text); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo escape_checkout_value($_SESSION['shopping_checkout_csrf_token']); ?>">
                    <button class="btn btn-gold" type="submit">Proceed to Payment</button>
                </form>
                <a class="btn btn-secondary" href="cart.php">Return to Cart</a>
            </div>
        </section>
    <?php else: ?>
        <section class="checkout-panel">
            <p>Your cart has no items to check out.</p>
            <div class="checkout-actions">
                <a class="checkout-button" href="cart.php">Return to Cart</a>
                <a class="btn btn-secondary" href="products.php">Continue Shopping</a>
            </div>
        </section>
    <?php endif; ?>
</main>

<?php require BASE_PATH . '/includes/footer.php'; ?>
</body>
</html>
