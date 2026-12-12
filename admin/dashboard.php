<?php
require_once __DIR__ . '/../includes/security.php';
require_once "../config/database.php";

// Protect the admin dashboard
if (!isset($_SESSION['customer_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

// Count payment requests by status
$pendingQuery = $conn->query(
    "SELECT COUNT(*) AS total FROM school_fee_payments
     WHERE payment_status = 'Pending'"
);

$successfulQuery = $conn->query(
    "SELECT COUNT(*) AS total FROM school_fee_payments
     WHERE payment_status = 'Successful'
       AND paystack_reference IS NOT NULL
       AND paid_at IS NOT NULL"
);

$failedQuery = $conn->query(
    "SELECT COUNT(*) AS total FROM school_fee_payments
     WHERE payment_status = 'Failed'"
);

$pending = $pendingQuery ? (int) $pendingQuery->fetch_assoc()['total'] : 0;
$successful = $successfulQuery ? (int) $successfulQuery->fetch_assoc()['total'] : 0;
$failed = $failedQuery ? (int) $failedQuery->fetch_assoc()['total'] : 0;

// Calculate total fees collected from successful payments
$totalCollectedQuery = $conn->query(
    "SELECT SUM(amount) AS total_collected
     FROM school_fee_payments
     WHERE payment_status = 'Successful'
       AND paystack_reference IS NOT NULL
       AND paid_at IS NOT NULL"
);

$totalCollected = $totalCollectedQuery ? ($totalCollectedQuery->fetch_assoc()['total_collected'] ?? 0) : 0;

// Retrieve all payment requests and parent details
$payments = $conn->query(
    "SELECT 
        school_fee_payments.id,
        school_fee_payments.student_name,
        school_fee_payments.school_level,
        school_fee_payments.amount,
        school_fee_payments.payment_status,
        school_fee_payments.created_at,
        school_fee_payments.paystack_reference,
        school_fee_payments.payment_channel,
        school_fee_payments.paid_at,
        customers.full_name,
        customers.email,
        customers.phone
     FROM school_fee_payments
     INNER JOIN customers
     ON school_fee_payments.customer_id = customers.id
     ORDER BY school_fee_payments.created_at DESC"
);
$swal_alert = (($_GET['message'] ?? '') === 'verification_required')
    ? [
        'icon' => 'info',
        'title' => 'Paystack Verification Required',
        'text' => 'Payment statuses are updated only after Paystack verifies the transaction.',
    ]
    : null;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Camied Behills International School</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=20261212b">
</head>

<body>

<?php require __DIR__ . '/../includes/admin_header.php'; ?>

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

<?php require __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>