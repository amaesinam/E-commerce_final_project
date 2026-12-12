<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Cart | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>

<body>

<?php require BASE_PATH . '/includes/header.php'; ?>

<main class="page-content">
    <div class="cart-container">
        <div class="page-title-block">
            <h1>My Shopping Cart</h1>
            <p class="payments-intro">Review quantities before proceeding to Paystack checkout.</p>
        </div>

        <?php if ($cart_message !== ''): ?>
            <p class="cart-feedback" role="alert"><?php echo htmlspecialchars($cart_message, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <?php if (empty($cart_products)): ?>
            <div class="empty-cart">
                <h2>Your cart is empty.</h2>
                <p>Browse our school essentials and add products to your cart.</p>
                <a href="products.php" class="cart-button">Continue Shopping</a>
            </div>
        <?php else: ?>
            <form method="POST" action="cart.php" class="js-cart-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['cart_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                <div class="table-wrapper">
                    <table class="cart-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Price</th>
                                <th>Quantity</th>
                                <th>Subtotal</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cart_products as $product): ?>
                                <tr
                                    data-cart-row
                                    data-product-id="<?php echo (int) $product['id']; ?>"
                                    data-unit-price="<?php echo htmlspecialchars((string) $product['price'], ENT_QUOTES, 'UTF-8'); ?>"
                                >
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 12px;">
                                            <img
                                                class="cart-image"
                                                src="assets/images/<?php echo rawurlencode((string) $product['image']); ?>"
                                                alt="<?php echo htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                            >
                                            <strong><?php echo htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                        </div>
                                    </td>
                                    <td>GH₵<?php echo number_format((float) $product['price'], 2); ?></td>
                                    <td>
                                        <div class="qty-stepper">
                                            <button type="button" class="qty-btn js-qty-minus" aria-label="Decrease quantity for <?php echo htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8'); ?>">-</button>
                                            <input
                                                type="number"
                                                class="js-cart-qty-input"
                                                name="quantities[<?php echo (int) $product['id']; ?>]"
                                                value="<?php echo (int) $product['quantity']; ?>"
                                                min="0"
                                                max="100000"
                                                aria-label="Quantity for <?php echo htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                            >
                                            <button type="button" class="qty-btn js-qty-plus" aria-label="Increase quantity for <?php echo htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8'); ?>">+</button>
                                        </div>
                                    </td>
                                    <td><strong>GH₵<span id="cart-subtotal-<?php echo (int) $product['id']; ?>"><?php echo number_format((float) $product['subtotal'], 2); ?></span></strong></td>
                                    <td>
                                        <button
                                            type="submit"
                                            name="remove_product"
                                            value="<?php echo (int) $product['id']; ?>"
                                            class="remove-link js-remove-cart-item"
                                            data-product-name="<?php echo htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                        >Remove</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cart-actions">
                    <a href="products.php" class="btn btn-secondary">Continue Shopping</a>
                    <button type="submit" name="update_cart" class="cart-button">Update Cart</button>
                </div>
            </form>

            <div class="cart-total">
                Total: GH₵<span id="cart-grand-total"><?php echo number_format((float) $total, 2); ?></span>
            </div>

            <div style="display: flex; justify-content: flex-end; margin-top: 14px;">
                <a href="checkout.php" class="btn btn-gold js-proceed-checkout">Proceed to Checkout</a>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require BASE_PATH . '/includes/footer.php'; ?>

</body>
</html>
