<?php
if (!function_exists('escape_order_callback_value')) {
    function escape_order_callback_value($value)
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
    <title>Order Payment Result | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>
<body>
<?php require BASE_PATH . '/includes/header.php'; ?>
<main class="page-content">
    <div class="result-container">
        <h1>Order Payment</h1>
        <p class="result-message <?php echo escape_order_callback_value($message_type); ?>"><?php echo escape_order_callback_value($message); ?></p>
        <div class="result-links" style="justify-content: center;">
            <?php if ($retry_order_id): ?>
                <a class="btn btn-gold" href="checkout.php?order_id=<?php echo (int) $retry_order_id; ?>">Retry / Continue Payment</a>
            <?php endif; ?>
            <a class="btn btn-primary" href="my_orders.php">View My Orders</a>
            <a class="btn btn-secondary" href="cart.php">View My Cart</a>
        </div>
    </div>
</main>
<?php require BASE_PATH . '/includes/footer.php'; ?>
</body>
</html>
