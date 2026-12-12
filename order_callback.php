<?php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/paystack.php';

if (!isset($_SESSION['customer_id']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin')) {
    header('Location: login.php');
    exit();
}

function escape_order_callback_value($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function order_callback_remove_paid_items_from_cart($conn, $order_id)
{
    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        return true;
    }

    $items_stmt = $conn->prepare(
        "SELECT product_id, quantity FROM order_items WHERE order_id = ?"
    );
    if (!$items_stmt) {
        return false;
    }
    $items_stmt->bind_param('i', $order_id);
    if (!$items_stmt->execute()) {
        $items_stmt->close();
        return false;
    }
    $items = $items_stmt->get_result();

    while ($item = $items->fetch_assoc()) {
        $product_id = (int) $item['product_id'];
        $quantity = (int) $item['quantity'];
        if (!isset($_SESSION['cart'][$product_id])) {
            continue;
        }

        $remaining = (int) $_SESSION['cart'][$product_id] - $quantity;
        if ($remaining > 0) {
            $_SESSION['cart'][$product_id] = $remaining;
        } else {
            unset($_SESSION['cart'][$product_id]);
        }
    }

    $items_stmt->close();
    return true;
}

$customer_id = filter_var($_SESSION['customer_id'], FILTER_VALIDATE_INT);
$reference = isset($_GET['reference']) && is_string($_GET['reference'])
    ? trim($_GET['reference'])
    : '';
$message = 'Payment could not be verified. Your order payment status has not been marked successful.';
$message_type = 'error';
$retry_order_id = null;

if ($customer_id && $reference !== '' && strlen($reference) <= 100 && paystack_test_configuration_is_valid()) {
    $order_stmt = $conn->prepare(
        "SELECT id, total_amount, payment_status, paystack_reference
         FROM orders
         WHERE customer_id = ? AND paystack_reference = ?
         LIMIT 1"
    );

    if ($order_stmt) {
        $order_stmt->bind_param('is', $customer_id, $reference);
        $order_stmt->execute();
        $order = $order_stmt->get_result()->fetch_assoc();
        $order_stmt->close();

        if ($order && hash_equals($order['paystack_reference'], $reference)) {
            $verification = paystack_api_request(
                'GET',
                '/transaction/verify/' . rawurlencode($reference)
            );
            $transaction = $verification['body']['data'] ?? null;

            if ($verification['ok'] && is_array($transaction)) {
                $verified_reference = $transaction['reference'] ?? '';
                $verified_amount = $transaction['amount'] ?? null;
                $verified_currency = $transaction['currency'] ?? '';
                $verified_status = $transaction['status'] ?? '';
                $expected_amount = paystack_amount_to_pesewas($order['total_amount']);
                $amount_is_integer = is_int($verified_amount)
                    || (is_string($verified_amount) && ctype_digit($verified_amount));
                $amount_matches = $expected_amount !== false
                    && $amount_is_integer
                    && (int) $verified_amount === $expected_amount;
                $reference_matches = is_string($verified_reference)
                    && hash_equals($reference, $verified_reference);
                $currency_matches = is_string($verified_currency)
                    && strtoupper($verified_currency) === 'GHS';

                if ($reference_matches && $amount_matches && $currency_matches) {
                    $order_id = (int) $order['id'];
                    if ($verified_status === 'success') {
                        $channel = isset($transaction['channel']) && is_string($transaction['channel'])
                            ? substr($transaction['channel'], 0, 50)
                            : null;
                        $update_stmt = $conn->prepare(
                            "UPDATE orders
                             SET payment_status = 'Successful', payment_channel = ?,
                                 paid_at = NOW(), paystack_authorization_url = NULL
                             WHERE id = ? AND customer_id = ? AND paystack_reference = ?
                               AND payment_status <> 'Successful'
                               AND status <> 'Cancelled'"
                        );

                        if ($update_stmt) {
                            $update_stmt->bind_param('siis', $channel, $order_id, $customer_id, $reference);
                            $updated = $update_stmt->execute();
                            $first_confirmation = $updated && $update_stmt->affected_rows === 1;
                            $update_stmt->close();

                            $status_stmt = $conn->prepare(
                                "SELECT payment_status, status FROM orders
                                 WHERE id = ? AND customer_id = ? AND paystack_reference = ?"
                            );
                            if ($status_stmt) {
                                $status_stmt->bind_param('iis', $order_id, $customer_id, $reference);
                                $current_order = $status_stmt->execute()
                                    ? $status_stmt->get_result()->fetch_assoc()
                                    : null;
                                $status_stmt->close();

                                if ($current_order && $current_order['status'] === 'Cancelled') {
                                    error_log(
                                        'Verified Paystack payment requires reconciliation for cancelled order id '
                                        . $order_id
                                    );
                                    $message = 'Paystack verified a successful transaction, but this order is cancelled. Contact the school office with your transaction reference for payment reconciliation.';
                                    $message_type = 'error';
                                } elseif ($updated && $current_order && $current_order['payment_status'] === 'Successful') {
                                    $cart_cleared = true;
                                    if (
                                        $first_confirmation
                                        || (int) ($_SESSION['active_shopping_order_id'] ?? 0) === $order_id
                                    ) {
                                        $cart_cleared = order_callback_remove_paid_items_from_cart($conn, $order_id);
                                        if ($cart_cleared && (int) ($_SESSION['active_shopping_order_id'] ?? 0) === $order_id) {
                                            unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);
                                        }
                                    }
                                    $message = $cart_cleared
                                        ? 'Payment Successful. Paystack verified this order payment.'
                                        : 'Payment Successful, but the cart could not be updated. Please refresh the cart or contact the school office.';
                                    $message_type = 'success';
                                }
                            }
                        }
                    } elseif (in_array($verified_status, ['failed', 'abandoned'], true)) {
                        $failed_stmt = $conn->prepare(
                            "UPDATE orders
                             SET payment_status = 'Failed', paystack_authorization_url = NULL
                             WHERE id = ? AND customer_id = ? AND paystack_reference = ?
                               AND payment_status = 'Pending'"
                        );
                        if ($failed_stmt) {
                            $failed_stmt->bind_param('iis', $order_id, $customer_id, $reference);
                            $failure_saved = $failed_stmt->execute();
                            $failed_stmt->close();
                            $message = $failure_saved
                                ? 'Paystack did not complete this payment. Your cart is unchanged; you can retry from My Orders.'
                                : 'Paystack did not complete this payment, but its status could not be saved. Your cart is unchanged.';
                        } else {
                            $message = 'Paystack did not complete this payment. Your cart is unchanged; contact the school office if needed.';
                        }
                        $message_type = 'error';
                        $retry_order_id = $order_id;
                    } else {
                        $message = 'Paystack has not confirmed successful payment. Your cart is unchanged and the order remains Pending.';
                        $retry_order_id = $order_id;
                    }
                } else {
                    $message = 'The verified transaction details do not match this order. No successful payment has been recorded.';
                }
            }
        }
    }
}
$swal_alert = [
    'icon' => $message_type === 'success' ? 'success' : 'error',
    'title' => $message_type === 'success' ? 'Payment Verified' : 'Payment Verification',
    'text' => $message,
];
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
<?php require __DIR__ . '/includes/header.php'; ?>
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
<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
