<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 * Shared Declaration: Storefront, Cart & Order Checkout Module (products.php, cart.php, checkout.php, order_callback.php, my_orders.php)
 *
 * AI-assisted sections:
 * - Transactional order creation, decimal total formatting fix, and active cart vs pending order sync.
 * - Server-side Paystack transaction verification checks (reference, amount in pesewas, currency, status).
 *
 * Independently developed:
 * - Product catalog structure, shopping cart rules, and Paystack GHS checkout business logic.
 * - Order line-item schema, customer order history layout, and school pickup workflow.
 */
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/paystack.php';

if (!isset($_SESSION['customer_id']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin')) {
    header('Location: login.php');
    exit();
}

$customer_id = filter_var($_SESSION['customer_id'], FILTER_VALIDATE_INT);
if (!$customer_id) {
    header('Location: login.php');
    exit();
}

if (!isset($_SESSION['shopping_checkout_csrf_token'])) {
    $_SESSION['shopping_checkout_csrf_token'] = bin2hex(random_bytes(32));
}

function escape_checkout_value($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function checkout_format_pesewas($amount)
{
    return number_format(intdiv((int) $amount, 100), 0, '.', ',')
        . '.'
        . str_pad((string) ((int) $amount % 100), 2, '0', STR_PAD_LEFT);
}

function checkout_load_cart($conn, $cart)
{
    if (!is_array($cart)) {
        return ['items' => [], 'total' => 0, 'error' => 'Your cart data is invalid. Please return to your cart.'];
    }

    $cart_quantities = [];
    foreach ($cart as $raw_product_id => $raw_quantity) {
        $product_id = filter_var($raw_product_id, FILTER_VALIDATE_INT);
        $quantity = filter_var($raw_quantity, FILTER_VALIDATE_INT);
        if (!$product_id || !$quantity || $quantity < 1 || $quantity > 100000) {
            return ['items' => [], 'total' => 0, 'error' => 'Your cart contains an invalid quantity. Please update your cart.'];
        }
        $cart_quantities[$product_id] = $quantity;
    }

    if (!$cart_quantities) {
        return ['items' => [], 'total' => 0, 'error' => 'Your cart is empty.'];
    }

    $product_ids = array_keys($cart_quantities);
    $placeholders = implode(',', array_fill(0, count($product_ids), '?'));
    $stmt = $conn->prepare(
        "SELECT id, name, image, price FROM products WHERE id IN ($placeholders)"
    );
    if (!$stmt) {
        return ['items' => [], 'total' => 0, 'error' => 'Unable to load your cart. Please try again.'];
    }

    $types = str_repeat('i', count($product_ids));
    $stmt->bind_param($types, ...$product_ids);
    $stmt->execute();
    $result = $stmt->get_result();
    $products = [];
    while ($product = $result->fetch_assoc()) {
        $products[(int) $product['id']] = $product;
    }
    $stmt->close();

    if (count($products) !== count($cart_quantities)) {
        return ['items' => [], 'total' => 0, 'error' => 'One or more products in your cart are no longer available. Please review your cart.'];
    }

    $items = [];
    $total_pesewas = 0;
    $maximum_pesewas = 9999999999;
    foreach ($cart_quantities as $product_id => $quantity) {
        $product = $products[$product_id];
        $price_pesewas = paystack_amount_to_pesewas($product['price']);
        if ($price_pesewas === false || $price_pesewas > intdiv($maximum_pesewas - $total_pesewas, $quantity)) {
            return ['items' => [], 'total' => 0, 'error' => 'The cart total is invalid or exceeds the supported payment amount.'];
        }

        $subtotal = $price_pesewas * $quantity;
        $total_pesewas += $subtotal;
        $product['quantity'] = $quantity;
        $product['price_pesewas'] = $price_pesewas;
        $product['subtotal_pesewas'] = $subtotal;
        $items[] = $product;
    }

    return ['items' => $items, 'total' => $total_pesewas, 'error' => ''];
}

function checkout_load_order($conn, $order_id, $customer_id)
{
    $stmt = $conn->prepare(
        "SELECT id, customer_id, total_amount, status, payment_status,
                paystack_reference, payment_channel, paid_at, paystack_authorization_url, created_at
         FROM orders
         WHERE id = ? AND customer_id = ?
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('ii', $order_id, $customer_id);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        return null;
    }

    $items_stmt = $conn->prepare(
        "SELECT oi.product_id, oi.quantity, oi.price, p.name, p.image
         FROM order_items oi
         LEFT JOIN products p ON p.id = oi.product_id
         WHERE oi.order_id = ?
         ORDER BY oi.id"
    );
    if (!$items_stmt) {
        return null;
    }
    $items_stmt->bind_param('i', $order_id);
    $items_stmt->execute();
    $items_result = $items_stmt->get_result();
    $items = [];
    while ($item = $items_result->fetch_assoc()) {
        $item['price_pesewas'] = paystack_amount_to_pesewas($item['price']);
        $item['subtotal_pesewas'] = $item['price_pesewas'] === false
            ? 0
            : $item['price_pesewas'] * (int) $item['quantity'];
        $items[] = $item;
    }
    $items_stmt->close();
    $order['items'] = $items;
    $order['total_pesewas'] = paystack_amount_to_pesewas($order['total_amount']);
    return $order;
}

function checkout_find_pending_order($conn, $customer_id)
{
    $stmt = $conn->prepare(
        "SELECT id FROM orders
         WHERE customer_id = ? AND payment_status = 'Pending' AND status <> 'Cancelled'
         ORDER BY id DESC LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $customer_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int) $row['id'] : null;
}

function checkout_create_order($conn, $customer_id, $cart_summary, $reference)
{
    try {
        if (!$conn->begin_transaction()) {
            return null;
        }

        $customer_lock = $conn->prepare("SELECT id FROM customers WHERE id = ? FOR UPDATE");
        if (!$customer_lock) {
            $conn->rollback();
            return null;
        }
        $customer_lock->bind_param('i', $customer_id);
        $customer_lock->execute();
        $locked_customer = $customer_lock->get_result()->fetch_assoc();
        $customer_lock->close();
        if (!$locked_customer) {
            $conn->rollback();
            return null;
        }

        $total = sprintf(
            '%d.%02d',
            intdiv((int) $cart_summary['total'], 100),
            (int) $cart_summary['total'] % 100
        );
        $order_stmt = $conn->prepare(
            "INSERT INTO orders (customer_id, total_amount, status, payment_status, paystack_reference)
             VALUES (?, ?, 'Pending', 'Pending', ?)"
        );
        if (!$order_stmt) {
            $conn->rollback();
            return null;
        }
        $order_stmt->bind_param('iss', $customer_id, $total, $reference);
        if (!$order_stmt->execute()) {
            $order_stmt->close();
            $conn->rollback();
            return null;
        }
        $order_id = (int) $order_stmt->insert_id;
        $order_stmt->close();

        $item_stmt = $conn->prepare(
            "INSERT INTO order_items (order_id, product_id, quantity, price)
             VALUES (?, ?, ?, ?)"
        );
        if (!$item_stmt) {
            $conn->rollback();
            return null;
        }

        foreach ($cart_summary['items'] as $item) {
            $product_id = (int) $item['id'];
            $quantity = (int) $item['quantity'];
            $price = sprintf(
                '%d.%02d',
                intdiv((int) $item['price_pesewas'], 100),
                (int) $item['price_pesewas'] % 100
            );
            $item_stmt->bind_param('iiis', $order_id, $product_id, $quantity, $price);
            if (!$item_stmt->execute()) {
                $item_stmt->close();
                $conn->rollback();
                return null;
            }
        }
        $item_stmt->close();

        if (!$conn->commit()) {
            $conn->rollback();
            return null;
        }

        return $order_id;
    } catch (mysqli_sql_exception $exception) {
        $conn->rollback();
        return null;
    }
}

function checkout_initialize_order($conn, $order, $customer_id)
{
    if (!paystack_test_configuration_is_valid()) {
        return ['url' => '', 'error' => 'Paystack test mode is not configured. Please contact the site administrator.'];
    }

    $amount_pesewas = paystack_amount_to_pesewas($order['total_amount']);
    if ($amount_pesewas === false || empty($order['paystack_reference'])) {
        return ['url' => '', 'error' => 'This order cannot be sent for payment. Please contact the school office.'];
    }

    $email_stmt = $conn->prepare("SELECT email FROM customers WHERE id = ?");
    if (!$email_stmt) {
        return ['url' => '', 'error' => 'Unable to load your account details. Please try again.'];
    }
    $email_stmt->bind_param('i', $customer_id);
    $email_stmt->execute();
    $customer = $email_stmt->get_result()->fetch_assoc();
    $email_stmt->close();
    if (!$customer || !filter_var($customer['email'], FILTER_VALIDATE_EMAIL)) {
        return ['url' => '', 'error' => 'Your account email could not be verified. Please update your account and retry.'];
    }

    $response = paystack_api_request('POST', '/transaction/initialize', [
        'email' => $customer['email'],
        'amount' => (string) $amount_pesewas,
        'currency' => 'GHS',
        'reference' => $order['paystack_reference'],
        'callback_url' => PAYSTACK_ORDER_CALLBACK_URL,
        'metadata' => [
            'order_id' => (int) $order['id'],
            'customer_id' => $customer_id,
            'purpose' => 'shopping_order',
        ],
    ]);

    $url = $response['body']['data']['authorization_url'] ?? '';
    $returned_reference = $response['body']['data']['reference'] ?? '';
    if (
        !$response['ok']
        || !is_string($url)
        || parse_url($url, PHP_URL_SCHEME) !== 'https'
        || parse_url($url, PHP_URL_HOST) !== 'checkout.paystack.com'
        || !is_string($returned_reference)
        || !hash_equals($order['paystack_reference'], $returned_reference)
    ) {
        return ['url' => '', 'error' => 'Paystack checkout could not be started. Your order is saved and can be retried from My Orders.'];
    }

    $url_stmt = $conn->prepare(
        "UPDATE orders SET paystack_authorization_url = ?
         WHERE id = ? AND customer_id = ? AND paystack_reference = ? AND payment_status = 'Pending'"
    );
    if (!$url_stmt) {
        return ['url' => '', 'error' => 'The checkout link could not be saved. Please try again from My Orders.'];
    }
    $order_id = (int) $order['id'];
    $reference = $order['paystack_reference'];
    $url_stmt->bind_param('siis', $url, $order_id, $customer_id, $reference);
    $saved = $url_stmt->execute() && $url_stmt->affected_rows === 1;
    $url_stmt->close();
    if (!$saved) {
        return ['url' => '', 'error' => 'The checkout link could not be saved. Please try again from My Orders.'];
    }

    return ['url' => $url, 'error' => ''];
}

$message = '';
$message_type = '';
$current_order = null;
$requested_order_id = filter_var($_GET['order_id'] ?? null, FILTER_VALIDATE_INT);
$session_order_id = filter_var($_SESSION['active_shopping_order_id'] ?? null, FILTER_VALIDATE_INT);

if ($requested_order_id) {
    $current_order = checkout_load_order($conn, $requested_order_id, $customer_id);
    if (!$current_order) {
        $message = 'That order could not be found in your account.';
        $message_type = 'error';
    }
} elseif ($session_order_id) {
    $current_order = checkout_load_order($conn, $session_order_id, $customer_id);
    if (!$current_order) {
        unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);
    }
}

if (!$current_order && !$requested_order_id && !$session_order_id && empty($_SESSION['cart'])) {
    $pending_order_id = checkout_find_pending_order($conn, $customer_id);
    if ($pending_order_id) {
        $current_order = checkout_load_order($conn, $pending_order_id, $customer_id);
    }
}

if (
    $current_order
    && in_array($current_order['payment_status'], ['Pending', 'Failed'], true)
) {
    $_SESSION['active_shopping_order_id'] = (int) $current_order['id'];
} elseif ($current_order && $current_order['payment_status'] === 'Successful') {
    if ((int) ($_SESSION['active_shopping_order_id'] ?? 0) === (int) $current_order['id']) {
        unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted_token = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted_token) || !hash_equals($_SESSION['shopping_checkout_csrf_token'], $submitted_token)) {
        $message = 'Your checkout session expired. Reload the page and try again.';
        $message_type = 'error';
    } else {
        $posted_order_id = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
        $order = null;

        if ($posted_order_id) {
            $order = checkout_load_order($conn, $posted_order_id, $customer_id);
        } elseif ($session_order_id) {
            $order = checkout_load_order($conn, $session_order_id, $customer_id);
        }

        if ($posted_order_id && !$order) {
            $message = 'That order could not be found in your account.';
            $message_type = 'error';
        } elseif ($order && $order['payment_status'] === 'Successful') {
            $message = 'This order has already been paid. You cannot pay for it again.';
            $message_type = 'error';
        } elseif ($order && !in_array($order['payment_status'], ['Pending', 'Failed'], true)) {
            $message = 'Payment is not enabled for this older order. Please start a new checkout from your cart.';
            $message_type = 'error';
        } elseif ($order && $order['status'] === 'Cancelled') {
            $message = 'This order was cancelled and cannot be paid.';
            $message_type = 'error';
        } else {
            if (!$order) {
                $cart_summary = checkout_load_cart($conn, $_SESSION['cart'] ?? []);
                if ($cart_summary['error'] !== '') {
                    $message = $cart_summary['error'];
                    $message_type = 'error';
                } elseif (!paystack_test_configuration_is_valid()) {
                    $message = 'Paystack test mode is not configured. Please contact the site administrator.';
                    $message_type = 'error';
                } else {
                    $reference = 'SHOP-' . strtoupper(bin2hex(random_bytes(16)));
                    $created_order_id = checkout_create_order($conn, $customer_id, $cart_summary, $reference);
                    if (!$created_order_id) {
                        $message = 'Unable to create your order. Your cart has been kept; please try again.';
                        $message_type = 'error';
                    } else {
                        $_SESSION['active_shopping_order_id'] = $created_order_id;
                        $order = checkout_load_order($conn, $created_order_id, $customer_id);
                    }
                }
            }

            if (
                $order
                && $order['payment_status'] === 'Failed'
                && !paystack_test_configuration_is_valid()
            ) {
                $message = 'Paystack test mode is not configured. Please contact the site administrator.';
                $message_type = 'error';
                $order = null;
            }

            if ($order && $order['payment_status'] === 'Failed') {
                $new_reference = 'SHOP-' . strtoupper(bin2hex(random_bytes(16)));
                $retry_stmt = $conn->prepare(
                    "UPDATE orders
                     SET payment_status = 'Pending', paystack_reference = ?,
                         payment_channel = NULL, paid_at = NULL, paystack_authorization_url = NULL
                     WHERE id = ? AND customer_id = ? AND payment_status = 'Failed'
                       AND status <> 'Cancelled'"
                );
                if ($retry_stmt) {
                    $order_id = (int) $order['id'];
                    $retry_stmt->bind_param('sii', $new_reference, $order_id, $customer_id);
                    $retried = $retry_stmt->execute() && $retry_stmt->affected_rows === 1;
                    $retry_stmt->close();
                    if ($retried) {
                        $order = checkout_load_order($conn, $order_id, $customer_id);
                    } else {
                        $message = 'Unable to restart this payment. Please reload your orders and try again.';
                        $message_type = 'error';
                        $order = null;
                    }
                } else {
                    $message = 'Unable to restart this payment. Please try again later.';
                    $message_type = 'error';
                    $order = null;
                }
            }

            if ($order && $order['payment_status'] === 'Pending' && $order['paystack_authorization_url'] !== null && $order['paystack_authorization_url'] !== '') {
                $url = $order['paystack_authorization_url'];
                if (
                    parse_url($url, PHP_URL_SCHEME) === 'https'
                    && parse_url($url, PHP_URL_HOST) === 'checkout.paystack.com'
                ) {
                    $_SESSION['active_shopping_order_id'] = (int) $order['id'];
                    $_SESSION['active_shopping_checkout_url'] = $url;
                    header('Location: ' . $url, true, 303);
                    exit();
                }
            }

            if ($order && $order['payment_status'] === 'Pending' && !$order['paystack_reference']) {
                $new_reference = 'SHOP-' . strtoupper(bin2hex(random_bytes(16)));
                $reference_stmt = $conn->prepare(
                    "UPDATE orders SET paystack_reference = ?
                     WHERE id = ? AND customer_id = ? AND payment_status = 'Pending'
                       AND (paystack_reference IS NULL OR paystack_reference = '')"
                );
                if ($reference_stmt) {
                    $order_id = (int) $order['id'];
                    $reference_stmt->bind_param('sii', $new_reference, $order_id, $customer_id);
                    $reference_saved = $reference_stmt->execute();
                    $reference_stmt->close();
                    if ($reference_saved) {
                        $order = checkout_load_order($conn, $order_id, $customer_id);
                    } else {
                        $message = 'Unable to prepare the order for payment. Please try again.';
                        $message_type = 'error';
                        $order = null;
                    }
                }
            }

            if ($order && $order['payment_status'] === 'Pending') {
                $initialized = checkout_initialize_order($conn, $order, $customer_id);
                if ($initialized['url'] !== '') {
                    $_SESSION['active_shopping_order_id'] = (int) $order['id'];
                    $_SESSION['active_shopping_checkout_url'] = $initialized['url'];
                    header('Location: ' . $initialized['url'], true, 303);
                    exit();
                }
                $message = $initialized['error'];
                $message_type = 'error';
            }
        }
    }

    if ($order ?? false) {
        $current_order = checkout_load_order($conn, (int) $order['id'], $customer_id);
    }
}

$cart_summary = null;
if (!$current_order) {
    $cart_summary = checkout_load_cart($conn, $_SESSION['cart'] ?? []);
    if ($cart_summary['error'] !== '' && $message === '') {
        $message = $cart_summary['error'];
        $message_type = 'error';
    }
}
$swal_alert = $message !== ''
    ? [
        'icon' => $message_type === 'success' ? 'success' : 'error',
        'title' => $message_type === 'success' ? 'Checkout Update' : 'Checkout Notice',
        'text' => $message,
    ]
    : null;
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
<?php require __DIR__ . '/includes/header.php'; ?>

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
                            <td>GH₵<?php echo checkout_format_pesewas($item['price_pesewas'] === false ? 0 : $item['price_pesewas']); ?></td>
                            <td><?php echo (int) $item['quantity']; ?></td>
                            <td><strong>GH₵<?php echo checkout_format_pesewas($item['subtotal_pesewas']); ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php $order_total_text = 'GH₵' . checkout_format_pesewas($current_order['total_pesewas'] === false ? 0 : $current_order['total_pesewas']); ?>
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
                            <td>GH₵<?php echo checkout_format_pesewas($item['price_pesewas']); ?></td>
                            <td><?php echo (int) $item['quantity']; ?></td>
                            <td><strong>GH₵<?php echo checkout_format_pesewas($item['subtotal_pesewas']); ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php $cart_total_text = 'GH₵' . checkout_format_pesewas($cart_summary['total']); ?>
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

<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
