<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Fee Payments | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>

<body>

<?php require BASE_PATH . '/includes/header.php'; ?>

<main class="payments-container page-content">
    <div class="page-title-block">
        <h1>My Fee Payments</h1>
        <p class="payments-intro">
            View your school fee payment records and verified Paystack transaction details.
        </p>
    </div>

    <?php if ($result && $result->num_rows > 0): ?>
        <div class="table-wrapper">
            <table class="payments-table">
                <thead>
                    <tr>
                        <th>Student Name</th>
                        <th>School Level</th>
                        <th>Amount</th>
                        <th>Payment Status</th>
                        <th>Transaction Reference</th>
                        <th>Payment Date</th>
                        <th>Payment Method</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($payment = $result->fetch_assoc()): ?>
                        <?php
                        $status = strtolower($payment['payment_status']);
                        if (!in_array($status, ['pending', 'successful', 'failed'])) {
                            $status = 'pending';
                        }
                        ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($payment['student_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                            <td><?php echo htmlspecialchars($payment['school_level'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><strong>GH₵<?php echo number_format((float) $payment['amount'], 2); ?></strong></td>
                            <td>
                                <span class="status <?php echo $status; ?>">
                                    <?php echo htmlspecialchars(ucfirst($status), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($payment['paystack_reference'] ?: 'Not available', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo $payment['paid_at'] ? date("d M Y H:i", strtotime($payment['paid_at'])) : 'Not paid'; ?></td>
                            <td><?php echo htmlspecialchars($payment['payment_channel'] ?: 'Not available', ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>

        <div style="margin-top: 20px;">
            <a href="school_fees.php" class="payment-button">Submit Another Payment</a>
        </div>
    <?php else: ?>
        <div class="empty-payments">
            <h2>No Payment Records Yet</h2>
            <p>You have not submitted any school fee payment requests.</p>
            <a href="school_fees.php" class="payment-button">Submit School Fees</a>
        </div>
    <?php endif; ?>
</main>

<?php require BASE_PATH . '/includes/footer.php'; ?>

</body>
</html>
