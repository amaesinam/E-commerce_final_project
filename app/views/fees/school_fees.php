<?php
if (!function_exists('escape_school_fee_value')) {
    function escape_school_fee_value($value)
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
    <title>School Fees | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>

<body>

<?php require BASE_PATH . '/includes/header.php'; ?>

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

<?php require BASE_PATH . '/includes/footer.php'; ?>

</body>
</html>
