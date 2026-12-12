<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Camied Behills International School</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=20261212b">
</head>

<body>

<?php require BASE_PATH . '/includes/admin_header.php'; ?>

<main class="admin-container page-content">
    <div class="dashboard-brand-banner">
        <img src="../assets/images/School%20Logo.png" alt="Camied Behills International School Logo" class="dashboard-logo-img" style="height: 58px; width: auto;">
        <div>
            <h1 style="color: var(--navy); margin-bottom: 2px;">Admin Dashboard</h1>
            <p style="color: var(--muted); margin: 0;">Camied Behills International School — Manage school fee payment requests and verified collections.</p>
        </div>
    </div>

    <?php if (($_GET['message'] ?? '') === 'verification_required'): ?>
        <div class="verification-notice">Payment statuses are updated only after Paystack verifies the transaction.</div>
    <?php endif; ?>

    <div class="summary-cards">
        <div class="summary-card pending-card">
            <h3>Pending Payments</h3>
            <h2><?php echo $pending; ?></h2>
        </div>

        <div class="summary-card successful-card">
            <h3>Verified Successful Payments</h3>
            <h2><?php echo $successful; ?></h2>
        </div>

        <div class="summary-card failed-card">
            <h3>Failed Payments</h3>
            <h2><?php echo $failed; ?></h2>
        </div>

        <div class="summary-card successful-card">
            <h3>Total Fees Collected</h3>
            <h2>GH₵<?php echo number_format((float) $totalCollected, 2); ?></h2>
        </div>
    </div>

    <section class="admin-panel">
        <h2 style="color: var(--navy); margin-bottom: 16px;">School Fee Payment Requests</h2>

        <div class="table-wrapper">
            <?php if ($payments && $payments->num_rows > 0): ?>
                <table class="payments-table">
                    <thead>
                        <tr>
                            <th>Parent</th>
                            <th>Student</th>
                            <th>Level</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Transaction Reference</th>
                            <th>Payment Channel</th>
                            <th>Payment Date</th>
                            <th>Date Submitted</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($payment = $payments->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($payment['full_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <br>
                                    <small><?php echo htmlspecialchars($payment['email'], ENT_QUOTES, 'UTF-8'); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($payment['student_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($payment['school_level'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><strong>GH₵<?php echo number_format((float) $payment['amount'], 2); ?></strong></td>
                                <td>
                                    <?php
                                    $statusClass = strtolower($payment['payment_status']);
                                    if (!in_array($statusClass, ['pending', 'successful', 'failed'], true)) {
                                        $statusClass = 'pending';
                                    }
                                    ?>
                                    <span class="payment-status <?php echo $statusClass; ?>">
                                        <?php echo htmlspecialchars(ucfirst($statusClass), ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($payment['paystack_reference'] ?: 'Not available', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($payment['payment_channel'] ?: 'Not available', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo $payment['paid_at'] ? date("d M Y H:i", strtotime($payment['paid_at'])) : 'Not paid'; ?></td>
                                <td><?php echo date("d M Y H:i", strtotime($payment['created_at'])); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="empty-message">
                    <h3>No payment requests yet.</h3>
                    <p>Submitted school fee requests will appear here.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>

<?php require BASE_PATH . '/includes/footer.php'; ?>

</body>
</html>
