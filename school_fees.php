<?php
/*
 * AI Contribution: 25%
 * Independent Contribution: 75%
 * Shared Declaration: School Fees Payment Module (school_fees.php, school_fee_callback.php, my_fee_payments.php)
 *
 * AI-assisted sections:
 * - Initial suggestions for input validation, CSRF protection, and SweetAlert2 payment confirmation.
 * - Paystack transaction verification checks and admin access adjustment for fee payments.
 *
 * Independently developed:
 * - School fee form structure, school level options, and styling.
 * - Database integration (school_fee_payments) and receipt history tracking.
 */
require_once __DIR__ . '/includes/security.php';
require_once "config/database.php";
require_once "config/paystack.php";

$message = "";
$messageType = "";

if (!isset($_SESSION['school_fee_csrf_token'])) {
    $_SESSION['school_fee_csrf_token'] = bin2hex(random_bytes(32));
}

function escape_school_fee_value($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_SESSION['customer_id'])) {
        header("Location: login.php");
        exit();
    }

    $submitted_token = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted_token) || !hash_equals($_SESSION['school_fee_csrf_token'], $submitted_token)) {
        $message = "Your form session expired. Please reload the page and try again.";
        $messageType = "error";
    } else {
        $student_name = isset($_POST['student_name']) && is_string($_POST['student_name'])
            ? trim($_POST['student_name'])
            : '';
        $school_level = isset($_POST['school_level']) && is_string($_POST['school_level'])
            ? trim($_POST['school_level'])
            : '';
        $amount_input = isset($_POST['amount']) && is_string($_POST['amount'])
            ? trim($_POST['amount'])
            : '';
        $levels = ['Creche', 'Nursery', 'Kindergarten', 'Primary', 'JHS'];
        $amount_pesewas = paystack_amount_to_pesewas($amount_input);

        if (
            $student_name === ''
            || strlen($student_name) > 150
            || !in_array($school_level, $levels, true)
            || $amount_pesewas === false
        ) {
            $message = "Please complete all fields correctly. Amounts must be positive and have no more than two decimal places.";
            $messageType = "error";
        } elseif (!paystack_test_configuration_is_valid()) {
            $message = "Paystack test mode is not configured. Please contact the site administrator.";
            $messageType = "error";
        } else {
            $customer_id = filter_var($_SESSION['customer_id'], FILTER_VALIDATE_INT);
            $email_stmt = $conn->prepare("SELECT email FROM customers WHERE id = ?");
            if (!$customer_id || !$email_stmt) {
                $message = "Unable to start the payment. Please try again later.";
                $messageType = "error";
            } else {
                $email_stmt->bind_param("i", $customer_id);
                $email_stmt->execute();
                $customer = $email_stmt->get_result()->fetch_assoc();
                $email_stmt->close();

                if (!$customer || !filter_var($customer['email'], FILTER_VALIDATE_EMAIL)) {
                    $message = "Your account email could not be verified. Please update your account and try again.";
                    $messageType = "error";
                } else {
                    $amount_whole = intdiv($amount_pesewas, 100);
                    $amount_fraction = $amount_pesewas % 100;
                    $amount = sprintf('%d.%02d', $amount_whole, $amount_fraction);
                    $reference = 'SFS-' . strtoupper(bin2hex(random_bytes(16)));
                    $insert_stmt = $conn->prepare(
                        "INSERT INTO school_fee_payments
                         (customer_id, student_name, school_level, amount, payment_status, paystack_reference)
                         VALUES (?, ?, ?, ?, 'Pending', ?)"
                    );

                    if (!$insert_stmt) {
                        $message = "Unable to create the payment record. Please try again later.";
                        $messageType = "error";
                    } else {
                        $insert_stmt->bind_param(
                            "issss",
                            $customer_id,
                            $student_name,
                            $school_level,
                            $amount,
                            $reference
                        );

                        if (!$insert_stmt->execute()) {
                            $message = "Unable to create the payment record. Please try again later.";
                            $messageType = "error";
                            $insert_stmt->close();
                        } else {
                            $payment_id = $insert_stmt->insert_id;
                            $insert_stmt->close();
                            $initialize_result = paystack_api_request('POST', '/transaction/initialize', [
                                'email' => $customer['email'],
                                'amount' => (string) $amount_pesewas,
                                'currency' => 'GHS',
                                'reference' => $reference,
                                'callback_url' => PAYSTACK_CALLBACK_URL,
                                'metadata' => [
                                    'school_fee_payment_id' => $payment_id,
                                    'customer_id' => $customer_id,
                                    'purpose' => 'school_fee',
                                ],
                            ]);

                            $authorization_url = $initialize_result['body']['data']['authorization_url'] ?? '';
                            $returned_reference = $initialize_result['body']['data']['reference'] ?? '';
                            $authorization_host = is_string($authorization_url)
                                ? parse_url($authorization_url, PHP_URL_HOST)
                                : false;

                            if (
                                $initialize_result['ok']
                                && is_string($authorization_url)
                                && parse_url($authorization_url, PHP_URL_SCHEME) === 'https'
                                && $authorization_host === 'checkout.paystack.com'
                                && is_string($returned_reference)
                                && hash_equals($reference, $returned_reference)
                            ) {
                                header('Location: ' . $authorization_url, true, 303);
                                exit();
                            }

                            $message = "A Pending payment record was created, but Paystack checkout could not be started. Please check My Fee Payments before trying again.";
                            $messageType = "error";
                        }
                    }
                }
            }
        }
    }
}
$swal_alert = $message !== ''
    ? [
        'icon' => $messageType === 'success' ? 'success' : 'error',
        'title' => $messageType === 'success' ? 'Fee Payment Update' : 'School Fee Notice',
        'text' => $message,
    ]
    : null;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Fees | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>

<body>

<?php require __DIR__ . '/includes/header.php'; ?>

<main class="page-content">
    <div class="fees-container">
        <h1>School Fee Payment</h1>
        <p>Submit your child's school fee details below to pay securely with Paystack.</p>

        <?php if (!empty($message)): ?>
            <div class="message <?php echo escape_school_fee_value($messageType); ?>" role="status">
                <?php echo escape_school_fee_value($message); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['customer_id'])): ?>
            <form method="POST" action="school_fees.php" class="form-stack js-confirm-school-fee">
                <input type="hidden" name="csrf_token" value="<?php echo escape_school_fee_value($_SESSION['school_fee_csrf_token']); ?>">

                <label for="student-name">Student's Full Name</label>
                <input id="student-name" type="text" name="student_name" maxlength="150" placeholder="e.g. Kwame Mensah" required>

                <label for="school-level">School Level</label>
                <select id="school-level" name="school_level" required>
                    <option value="">Select School Level</option>
                    <option value="Creche">Creche</option>
                    <option value="Nursery">Nursery</option>
                    <option value="Kindergarten">Kindergarten</option>
                    <option value="Primary">Primary</option>
                    <option value="JHS">JHS</option>
                </select>

                <label for="fee-amount">Amount (GH₵)</label>
                <input
                    id="fee-amount"
                    type="number"
                    name="amount"
                    min="0.01"
                    step="0.01"
                    placeholder="e.g. 850.00"
                    required
                >

                <button type="submit">Proceed to Paystack Payment</button>
                <a href="my_fee_payments.php" class="btn btn-secondary" style="width: 100%; margin-top: 12px;">
                    View My Fee Payments
                </a>
            </form>
        <?php else: ?>
            <div class="login-notice">
                <p>Please log in to submit a school fee payment and track verified receipts.</p>
                <a href="login.php" class="btn btn-primary">Login to Continue</a>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>

</body>
</html>