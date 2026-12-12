<?php
if (!function_exists('escape_fee_callback_value')) {
    function escape_fee_callback_value($value)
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
    <title>School Fee Payment Result | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>
<body>
<?php require BASE_PATH . '/includes/header.php'; ?>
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
<?php require BASE_PATH . '/includes/footer.php'; ?>
</body>
</html>
