<?php

require_once __DIR__ . '/BaseModel.php';

class FeeModel extends BaseModel
{
    public function createPending($customerId, $studentName, $schoolLevel, $amount, $reference)
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO school_fee_payments
             (customer_id, student_name, school_level, amount, payment_status, paystack_reference)
             VALUES (?, ?, ?, ?, 'Pending', ?)"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('issss', $customerId, $studentName, $schoolLevel, $amount, $reference);
        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }
        $id = (int) $stmt->insert_id;
        $stmt->close();
        return $id;
    }

    public function findByCustomerAndReference($customerId, $reference)
    {
        $stmt = $this->conn->prepare(
            "SELECT id, amount, payment_status, paystack_reference
             FROM school_fee_payments
             WHERE customer_id = ? AND paystack_reference = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('is', $customerId, $reference);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    public function markPaid($paymentId, $customerId, $reference, $channel)
    {
        $stmt = $this->conn->prepare(
            "UPDATE school_fee_payments
             SET payment_status = 'Successful', payment_channel = ?, paid_at = NOW()
             WHERE id = ? AND customer_id = ? AND paystack_reference = ?
               AND payment_status <> 'Successful'"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('siis', $channel, $paymentId, $customerId, $reference);
        $updated = $stmt->execute();
        $stmt->close();
        if (!$updated) {
            return false;
        }

        $statusStmt = $this->conn->prepare(
            "SELECT payment_status FROM school_fee_payments
             WHERE id = ? AND customer_id = ? AND paystack_reference = ?"
        );
        if (!$statusStmt) {
            return false;
        }
        $statusStmt->bind_param('iis', $paymentId, $customerId, $reference);
        $statusStmt->execute();
        $row = $statusStmt->get_result()->fetch_assoc();
        $statusStmt->close();
        return $row && $row['payment_status'] === 'Successful';
    }

    public function markFailed($paymentId, $customerId, $reference)
    {
        $stmt = $this->conn->prepare(
            "UPDATE school_fee_payments
             SET payment_status = 'Failed'
             WHERE id = ? AND customer_id = ? AND paystack_reference = ?
               AND payment_status = 'Pending'"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('iis', $paymentId, $customerId, $reference);
        $saved = $stmt->execute();
        $stmt->close();
        return $saved;
    }

    public function getCustomerHistory($customerId)
    {
        $stmt = $this->conn->prepare(
            "SELECT student_name, school_level, amount, payment_status, created_at,
                    paystack_reference, payment_channel, paid_at
             FROM school_fee_payments
             WHERE customer_id = ?
             ORDER BY created_at DESC"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        return $stmt->get_result();
    }

    public function getAdminSummaryAndList()
    {
        $pendingQ = $this->conn->query(
            "SELECT COUNT(*) AS total FROM school_fee_payments WHERE payment_status = 'Pending'"
        );
        $successfulQ = $this->conn->query(
            "SELECT COUNT(*) AS total FROM school_fee_payments
             WHERE payment_status = 'Successful'
               AND paystack_reference IS NOT NULL
               AND paid_at IS NOT NULL"
        );
        $failedQ = $this->conn->query(
            "SELECT COUNT(*) AS total FROM school_fee_payments WHERE payment_status = 'Failed'"
        );
        $totalQ = $this->conn->query(
            "SELECT SUM(amount) AS total_collected
             FROM school_fee_payments
             WHERE payment_status = 'Successful'
               AND paystack_reference IS NOT NULL
               AND paid_at IS NOT NULL"
        );
        $payments = $this->conn->query(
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
             INNER JOIN customers ON school_fee_payments.customer_id = customers.id
             ORDER BY school_fee_payments.created_at DESC"
        );

        return [
            'pending' => $pendingQ ? (int) $pendingQ->fetch_assoc()['total'] : 0,
            'successful' => $successfulQ ? (int) $successfulQ->fetch_assoc()['total'] : 0,
            'failed' => $failedQ ? (int) $failedQ->fetch_assoc()['total'] : 0,
            'totalCollected' => $totalQ ? ($totalQ->fetch_assoc()['total_collected'] ?? 0) : 0,
            'payments' => $payments,
        ];
    }
}
