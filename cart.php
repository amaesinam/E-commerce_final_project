<?php
require_once __DIR__ . '/includes/security.php';
require_once "config/database.php";
require_once __DIR__ . '/includes/cart_helpers.php';

$cart_message = '';
$is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
$is_cart_post = $_SERVER['REQUEST_METHOD'] === 'POST'
    && (isset($_POST['add_to_cart']) || isset($_POST['update_cart']) || isset($_POST['remove_product']));

if ($is_cart_post) {
    if (!store_cart_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $cart_message = 'Your session expired. Reload the page and try again.';
        if ($is_ajax) {
            http_response_code(419);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => $cart_message]);
            exit();
        }
    } elseif (isset($_POST['add_to_cart'])) {
        $product_id = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
        if (!$product_id || !$quantity || $quantity < 1 || $quantity > 100000) {
            $cart_message = 'Choose a valid product quantity.';
        } else {
            $stmt = $conn->prepare("SELECT id FROM products WHERE id = ?");
            $stmt->bind_param('i', $product_id);
            $stmt->execute();
            $product_exists = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if (!$product_exists) {
                $cart_message = 'This product is no longer available.';
            } else {
                $current_quantity = (int) ($_SESSION['cart'][$product_id] ?? 0);
                if ($current_quantity + $quantity > 100000) {
                    $cart_message = 'That quantity exceeds the cart limit.';
                } else {
                    $_SESSION['cart'][$product_id] = $current_quantity + $quantity;
                    unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);
                    $_SESSION['shop_cart_flash'] = [
                        'success' => true,
                        'message' => 'Added to cart successfully!',
                    ];
                    header('Location: products.php', true, 303);
                    exit();
                }
            }
        }
    } elseif (isset($_POST['remove_product'])) {
        $product_id = filter_var($_POST['remove_product'], FILTER_VALIDATE_INT);
        if (!$product_id || !array_key_exists($product_id, $_SESSION['cart'])) {
            $cart_message = 'That cart item could not be found.';
        } else {
            unset($_SESSION['cart'][$product_id]);
            unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);
            $_SESSION['cart_flash'] = [
                'icon' => 'success',
                'title' => 'Item Removed',
                'text' => 'The product was removed from your shopping cart.',
            ];
            header('Location: cart.php', true, 303);
            exit();
        }
    } elseif (isset($_POST['update_cart'])) {
        $submitted_quantities = $_POST['quantities'] ?? null;
        $updated_quantities = [];
        if (!is_array($submitted_quantities)) {
            $cart_message = 'Cart quantities were not submitted correctly.';
        } else {
            foreach ($submitted_quantities as $raw_product_id => $raw_quantity) {
                $product_id = filter_var($raw_product_id, FILTER_VALIDATE_INT);
                $quantity = filter_var($raw_quantity, FILTER_VALIDATE_INT);
                if (
                    !$product_id
                    || !array_key_exists($product_id, $_SESSION['cart'])
                    || $quantity === false
                    || $quantity < 0
                    || $quantity > 100000
                ) {
                    $cart_message = 'One or more cart quantities are invalid.';
                    break;
                }
                $updated_quantities[$product_id] = $quantity;
            }

            if ($cart_message === '') {
                foreach ($updated_quantities as $product_id => $quantity) {
                    if ($quantity === 0) {
                        unset($_SESSION['cart'][$product_id]);
                    } else {
                        $_SESSION['cart'][$product_id] = $quantity;
                    }
                }
                unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);

                if ($is_ajax) {
                    $new_total = 0.0;
                    $item_subtotals = [];
                    $pids = array_keys($_SESSION['cart']);
                    if ($pids) {
                        $placeholders = implode(',', array_fill(0, count($pids), '?'));
                        $p_stmt = $conn->prepare("SELECT id, price FROM products WHERE id IN ($placeholders)");
                        if ($p_stmt) {
                            $types = str_repeat('i', count($pids));
                            $p_stmt->bind_param($types, ...$pids);
                            $p_stmt->execute();
                            $p_res = $p_stmt->get_result();
                            while ($prow = $p_res->fetch_assoc()) {
                                $pid = (int) $prow['id'];
                                $qty = (int) ($_SESSION['cart'][$pid] ?? 0);
                                $sub = (float) $prow['price'] * $qty;
                                $new_total += $sub;
                                $item_subtotals[$pid] = number_format($sub, 2);
                            }
                            $p_stmt->close();
                        }
                    }

                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode([
                        'success' => true,
                        'cart_count' => store_cart_total_quantity(),
                        'total_formatted' => number_format($new_total, 2),
                        'subtotals' => $item_subtotals,
                        'empty' => empty($_SESSION['cart']),
                    ]);
                    exit();
                }

                $_SESSION['cart_flash'] = [
                    'icon' => 'success',
                    'title' => 'Cart Updated',
                    'text' => 'Your shopping cart quantities have been updated.',
                ];
                header('Location: cart.php', true, 303);
                exit();
            } elseif ($is_ajax) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => $cart_message]);
                exit();
            }
        }
    }
}

// Retrieve cart products from database
$cart_products = [];
$total = 0;

if (!empty($_SESSION['cart'])) {

    $product_ids = array_map('intval', array_keys($_SESSION['cart']));
    $product_ids = array_values(array_filter($product_ids, function ($product_id) {
        return $product_id > 0;
    }));

    if ($product_ids) {

        $placeholders = implode(',', array_fill(0, count($product_ids), '?'));

        $stmt = $conn->prepare("SELECT * FROM products WHERE id IN ($placeholders)");

        $types = str_repeat('i', count($product_ids));
        $stmt->bind_param($types, ...$product_ids);

        $stmt->execute();

        $result = $stmt->get_result();

        while ($product = $result->fetch_assoc()) {

            $product['quantity'] = (int) ($_SESSION['cart'][$product['id']] ?? 0);

            $product['subtotal'] = $product['price'] * $product['quantity'];

            $total += $product['subtotal'];

            $cart_products[] = $product;
        }

        $stmt->close();
    }
}
$cart_flash = $_SESSION['cart_flash'] ?? null;
unset($_SESSION['cart_flash']);
if ($cart_message !== '') {
    $swal_alert = ['icon' => 'error', 'title' => 'Cart Notice', 'text' => $cart_message];
} elseif (is_array($cart_flash) && !empty($cart_flash['text'])) {
    $swal_alert = $cart_flash;
} else {
    $swal_alert = null;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Cart | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>

<body>

<?php require __DIR__ . '/includes/header.php'; ?>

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

<?php require __DIR__ . '/includes/footer.php'; ?>

</body>
</html>