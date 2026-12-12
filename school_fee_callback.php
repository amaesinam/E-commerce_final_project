<?php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/paystack.php';

if (!isset($_SESSION['customer_id'])) {
    header('Location: login.php');
    exit();
}

function escape_fee_callback_value($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$customer_id = filter_var($_SESSION['customer_id'], FILTER_VALIDATE_INT);
$reference = isset($_GET['reference']) && is_string($_GET['reference'])
    ? trim($_GET['reference'])
    : '';
$message = 'Payment could not be verified. No successful payment has been recorded.';
$message_type = 'error';

if ($customer_id && $reference !== '' && strlen($reference) <= 100 && paystack_test_configuration_is_valid()) {
    $payment_stmt = $conn->prepare(
        "SELECT id, amount, payment_status, paystack_reference
         FROM school_fee_payments
         WHERE customer_id = ? AND paystack_reference = ?
         LIMIT 1"
    );

    if ($payment_stmt) {
        $payment_stmt->bind_param('is', $customer_id, $reference);
        $payment_stmt->execute();
        $payment = $payment_stmt->get_result()->fetch_assoc();
        $payment_stmt->close();

        if ($payment && hash_equals($payment['paystack_reference'], $reference)) {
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
                $stored_amount = paystack_amount_to_pesewas($payment['amount']);
                $amount_is_integer = is_int($verified_amount)
                    || (is_string($verified_amount) && ctype_digit($verified_amount));
                $amount_matches = $stored_amount !== false
                    && $amount_is_integer
                    && (int) $verified_amount === $stored_amount;
                $reference_matches = is_string($verified_reference)
                    && hash_equals($reference, $verified_reference);
                $currency_matches = is_string($verified_currency)
                    && strtoupper($verified_currency) === 'GHS';

                if ($reference_matches && $amount_matches && $currency_matches) {
                    if ($verified_status === 'success') {
                        $channel = isset($transaction['channel']) && is_string($transaction['channel'])
                            ? substr($transaction['channel'], 0, 50)
                            : null;
                        $update_stmt = $conn->prepare(
                            "UPDATE school_fee_payments
                             SET payment_status = 'Successful', payment_channel = ?, paid_at = NOW()
                             WHERE id = ? AND customer_id = ? AND paystack_reference = ?
                               AND payment_status <> 'Successful'"
                        );

                        if ($update_stmt) {
                            $payment_id = (int) $payment['id'];
                            $update_stmt->bind_param('siis', $channel, $payment_id, $customer_id, $reference);
                            $updated = $update_stmt->execute();
                            $update_stmt->close();

                            $status_stmt = $conn->prepare(
                                "SELECT payment_status FROM school_fee_payments
                                 WHERE id = ? AND customer_id = ? AND paystack_reference = ?"
                            );
                            if ($status_stmt) {
                                $status_stmt->bind_param('iis', $payment_id, $customer_id, $reference);
                                $status_stmt->execute();
                                $current_payment = $status_stmt->get_result()->fetch_assoc();
                                $status_stmt->close();

                                if ($updated && $current_payment && $current_payment['payment_status'] === 'Successful') {
                                    $message = 'Payment Successful. Paystack verified this transaction.';
                                    $message_type = 'success';
                                }
                            }
                        }
                    } elseif ($verified_status === 'failed' && $payment['payment_status'] === 'Pending') {
                        $failed_stmt = $conn->prepare(
                            "UPDATE school_fee_payments
                             SET payment_status = 'Failed'
                             WHERE id = ? AND customer_id = ? AND paystack_reference = ?
                               AND payment_status = 'Pending'"
                        );
                        if ($failed_stmt) {
                            $payment_id = (int) $payment['id'];
                            $failed_stmt->bind_param('iis', $payment_id, $customer_id, $reference);
                            $failure_saved = $failed_stmt->execute();
                            $failed_stmt->close();
                            $message = $failure_saved
                                ? 'Paystack verified that this payment failed. No successful payment has been recorded.'
                                : 'Paystack verified that this payment failed, but the status could not be saved. Please contact the school office.';
                        } else {
                            $message = 'Paystack verified that this payment failed, but the status could not be saved. Please contact the school office.';
                        }
                    } else {
                        $message = 'Paystack has not confirmed a successful payment. Your payment remains Pending.';
                    }
                } else {
                    $message = 'The verified transaction details do not match this school-fee payment. No successful payment has been recorded.';
                }
            }
        }
    }
}
$swal_alert = [
    'icon' => $message_type === 'success' ? 'success' : 'error',
    'title' => $message_type === 'success' ? 'Fee Payment Verified' : 'Payment Verification',
    'text' => $message,
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Fee Payment Result | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>
<body>
<?php require __DIR__ . '/includes/header.php'; ?>
<main class="page-content">
    <div class="result-container">
        <h1>School Fee Payment</h1>
        <p class="result-message <?php echo escape_fee_callback_value($message_type); ?>">
            <?php echo escape_fee_callback_value($message); ?>
        </p>
        <div class="result-links" style="justify-content: center;">
            <a class="btn btn-primary" href="my_fee_payments.php">View My Fee Payments</a>
            <a class="btn btn-secondary" href="school_fees.php">Return to School Fees</a>
        </div>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
