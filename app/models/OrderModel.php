<?php

require_once __DIR__ . '/BaseModel.php';

class OrderModel extends BaseModel
{
    public function loadOrderForCustomer($orderId, $customerId)
    {
        $stmt = $this->conn->prepare(
            "SELECT id, customer_id, total_amount, status, payment_status,
                    paystack_reference, payment_channel, paid_at, paystack_authorization_url, created_at
             FROM orders
             WHERE id = ? AND customer_id = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $orderId, $customerId);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$order) {
            return null;
        }

        $itemsStmt = $this->conn->prepare(
            "SELECT oi.product_id, oi.quantity, oi.price, p.name, p.image
             FROM order_items oi
             LEFT JOIN products p ON p.id = oi.product_id
             WHERE oi.order_id = ?
             ORDER BY oi.id"
        );
        if (!$itemsStmt) {
            return null;
        }
        $itemsStmt->bind_param('i', $orderId);
        $itemsStmt->execute();
        $res = $itemsStmt->get_result();
        $items = [];
        while ($item = $res->fetch_assoc()) {
            $item['price_pesewas'] = paystack_amount_to_pesewas($item['price']);
            $item['subtotal_pesewas'] = $item['price_pesewas'] === false
                ? 0
                : $item['price_pesewas'] * (int) $item['quantity'];
            $items[] = $item;
        }
        $itemsStmt->close();
        $order['items'] = $items;
        $order['total_pesewas'] = paystack_amount_to_pesewas($order['total_amount']);
        return $order;
    }

    public function findLatestPendingOrderId($customerId)
    {
        $stmt = $this->conn->prepare(
            "SELECT id FROM orders
             WHERE customer_id = ? AND payment_status = 'Pending' AND status <> 'Cancelled'
             ORDER BY id DESC LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int) $row['id'] : null;
    }

    public function createOrderWithItems($customerId, array $cartSummary, $reference)
    {
        try {
            if (!$this->conn->begin_transaction()) {
                return null;
            }

            $lock = $this->conn->prepare("SELECT id FROM customers WHERE id = ? FOR UPDATE");
            if (!$lock) {
                $this->conn->rollback();
                return null;
            }
            $lock->bind_param('i', $customerId);
            $lock->execute();
            $lockedCustomer = $lock->get_result()->fetch_assoc();
            $lock->close();
            if (!$lockedCustomer) {
                $this->conn->rollback();
                return null;
            }

            $total = sprintf(
                '%d.%02d',
                intdiv((int) $cartSummary['total'], 100),
                (int) $cartSummary['total'] % 100
            );
            $orderStmt = $this->conn->prepare(
                "INSERT INTO orders (customer_id, total_amount, status, payment_status, paystack_reference)
                 VALUES (?, ?, 'Pending', 'Pending', ?)"
            );
            if (!$orderStmt) {
                $this->conn->rollback();
                return null;
            }
            $orderStmt->bind_param('iss', $customerId, $total, $reference);
            if (!$orderStmt->execute()) {
                $orderStmt->close();
                $this->conn->rollback();
                return null;
            }
            $orderId = (int) $orderStmt->insert_id;
            $orderStmt->close();

            $itemStmt = $this->conn->prepare(
                "INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)"
            );
            if (!$itemStmt) {
                $this->conn->rollback();
                return null;
            }

            foreach ($cartSummary['items'] as $item) {
                $productId = (int) $item['id'];
                $quantity = (int) $item['quantity'];
                $price = sprintf(
                    '%d.%02d',
                    intdiv((int) $item['price_pesewas'], 100),
                    (int) $item['price_pesewas'] % 100
                );
                $itemStmt->bind_param('iiis', $orderId, $productId, $quantity, $price);
                if (!$itemStmt->execute()) {
                    $itemStmt->close();
                    $this->conn->rollback();
                    return null;
                }
            }
            $itemStmt->close();

            if (!$this->conn->commit()) {
                $this->conn->rollback();
                return null;
            }

            return $orderId;
        } catch (mysqli_sql_exception $exception) {
            $this->conn->rollback();
            return null;
        }
    }

    public function saveAuthorizationUrl($orderId, $customerId, $reference, $url)
    {
        $stmt = $this->conn->prepare(
            "UPDATE orders SET paystack_authorization_url = ?
             WHERE id = ? AND customer_id = ? AND paystack_reference = ? AND payment_status = 'Pending'"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('siis', $url, $orderId, $customerId, $reference);
        $saved = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();
        return $saved;
    }

    public function restartFailedOrder($orderId, $customerId, $newReference)
    {
        $stmt = $this->conn->prepare(
            "UPDATE orders
             SET payment_status = 'Pending', paystack_reference = ?,
                 payment_channel = NULL, paid_at = NULL, paystack_authorization_url = NULL
             WHERE id = ? AND customer_id = ? AND payment_status = 'Failed'
               AND status <> 'Cancelled'"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('sii', $newReference, $orderId, $customerId);
        $ok = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();
        return $ok;
    }

    public function assignMissingReference($orderId, $customerId, $newReference)
    {
        $stmt = $this->conn->prepare(
            "UPDATE orders SET paystack_reference = ?
             WHERE id = ? AND customer_id = ? AND payment_status = 'Pending'
               AND (paystack_reference IS NULL OR paystack_reference = '')"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('sii', $newReference, $orderId, $customerId);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function findByCustomerAndReference($customerId, $reference)
    {
        $stmt = $this->conn->prepare(
            "SELECT id, total_amount, payment_status, paystack_reference
             FROM orders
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

    public function markOrderPaid($orderId, $customerId, $reference, $channel)
    {
        $stmt = $this->conn->prepare(
            "UPDATE orders
             SET payment_status = 'Successful', payment_channel = ?,
                 paid_at = NOW(), paystack_authorization_url = NULL
             WHERE id = ? AND customer_id = ? AND paystack_reference = ?
               AND payment_status <> 'Successful'
               AND status <> 'Cancelled'"
        );
        if (!$stmt) {
            return ['updated' => false, 'first_confirmation' => false];
        }
        $stmt->bind_param('siis', $channel, $orderId, $customerId, $reference);
        $updated = $stmt->execute();
        $first = $updated && $stmt->affected_rows === 1;
        $stmt->close();
        return ['updated' => $updated, 'first_confirmation' => $first];
    }

    public function getOrderPaymentAndStatus($orderId, $customerId, $reference)
    {
        $stmt = $this->conn->prepare(
            "SELECT payment_status, status FROM orders
             WHERE id = ? AND customer_id = ? AND paystack_reference = ?"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('iis', $orderId, $customerId, $reference);
        $row = $stmt->execute() ? $stmt->get_result()->fetch_assoc() : null;
        $stmt->close();
        return $row ?: null;
    }

    public function getOrderItemsSimple($orderId)
    {
        $stmt = $this->conn->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $orderId);
        if (!$stmt->execute()) {
            $stmt->close();
            return null;
        }
        $res = $stmt->get_result();
        $items = [];
        while ($row = $res->fetch_assoc()) {
            $items[] = $row;
        }
        $stmt->close();
        return $items;
    }

    public function markOrderFailed($orderId, $customerId, $reference)
    {
        $stmt = $this->conn->prepare(
            "UPDATE orders
             SET payment_status = 'Failed', paystack_authorization_url = NULL
             WHERE id = ? AND customer_id = ? AND paystack_reference = ?
               AND payment_status = 'Pending'"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('iis', $orderId, $customerId, $reference);
        $saved = $stmt->execute();
        $stmt->close();
        return $saved;
    }

    public function getCustomerOrders($customerId)
    {
        $stmt = $this->conn->prepare(
            "SELECT id, total_amount, status, payment_status, paystack_reference,
                    payment_channel, paid_at, created_at
             FROM orders
             WHERE customer_id = ?
             ORDER BY created_at DESC"
        );
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        return $stmt->get_result();
    }

    public function getCustomerOrderHistoryForAdmin($customerId)
    {
        $stmt = $this->conn->prepare(
            "SELECT id, total_amount, status, payment_status, paystack_reference, created_at
             FROM orders WHERE customer_id = ?
             ORDER BY created_at DESC"
        );
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        return $stmt->get_result();
    }

    public function getOrderItemsDetailed($orderId)
    {
        $stmt = $this->conn->prepare(
            "SELECT oi.quantity, oi.price, p.name, p.image
             FROM order_items oi
             LEFT JOIN products p ON p.id = oi.product_id
             WHERE oi.order_id = ?
             ORDER BY oi.id"
        );
        $stmt->bind_param('i', $orderId);
        $stmt->execute();
        return $stmt->get_result();
    }

    public function updateStatus($orderId, $status)
    {
        $stmt = $this->conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('si', $status, $orderId);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function searchOrdersForAdmin($search = '', $status = '', $date = '')
    {
        $sql =
            "SELECT o.id, o.total_amount, o.status, o.payment_status,
                    o.paystack_reference, o.payment_channel, o.paid_at, o.created_at,
                    c.full_name, c.email
             FROM orders o
             INNER JOIN customers c ON c.id = o.customer_id";
        $where = [];
        $types = '';
        $params = [];
        if ($search !== '') {
            $where[] = "(CAST(o.id AS CHAR) LIKE ? OR c.full_name LIKE ? OR c.email LIKE ?)";
            $pattern = '%' . $search . '%';
            $types .= 'sss';
            $params[] = $pattern;
            $params[] = $pattern;
            $params[] = $pattern;
        }
        if ($status !== '') {
            $where[] = "o.status = ?";
            $types .= 's';
            $params[] = $status;
        }
        if ($date !== '') {
            $where[] = "DATE(o.created_at) = ?";
            $types .= 's';
            $params[] = $date;
        }
        if ($where) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY o.created_at DESC";
        $stmt = $this->conn->prepare($sql);
        if ($params) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        return $stmt->get_result();
    }

    public function getAdminOrderDetail($orderId)
    {
        $stmt = $this->conn->prepare(
            "SELECT o.id, o.total_amount, o.status, o.payment_status,
                    o.paystack_reference, o.payment_channel, o.paid_at, o.created_at,
                    c.full_name, c.email, c.phone
             FROM orders o
             INNER JOIN customers c ON c.id = o.customer_id
             WHERE o.id = ?"
        );
        $stmt->bind_param('i', $orderId);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$order) {
            return ['order' => null, 'items' => null];
        }
        $itemStmt = $this->conn->prepare(
            "SELECT oi.quantity, oi.price, p.name, p.image
             FROM order_items oi
             INNER JOIN products p ON p.id = oi.product_id
             WHERE oi.order_id = ?"
        );
        $itemStmt->bind_param('i', $orderId);
        $itemStmt->execute();
        $items = $itemStmt->get_result();
        return ['order' => $order, 'items' => $items];
    }

    public function getSalesAnalytics($period, $customFrom, $customTo)
    {
        $dateCondition = "";
        $dateType = "";
        $dateParams = [];

        if ($period === 'today') {
            $dateCondition = "WHERE DATE(o.created_at) = CURDATE()";
        } elseif ($period === 'week') {
            $dateCondition = "WHERE o.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                              AND o.created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)";
        } elseif ($period === 'month') {
            $dateCondition = "WHERE o.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                              AND o.created_at < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)";
        } elseif ($period === 'custom' && $customFrom !== '' && $customTo !== '') {
            $dateCondition = "WHERE o.created_at >= ?
                              AND o.created_at < DATE_ADD(?, INTERVAL 1 DAY)";
            $dateType = "ss";
            $dateParams = [$customFrom, $customTo];
        }

        $summary = [
            'total_orders' => 0,
            'total_products_sold' => 0,
            'total_revenue' => 0,
            'pending_orders' => 0,
            'cancelled_orders' => 0,
        ];

        $summarySql =
            "SELECT
                COUNT(DISTINCT o.id) AS total_orders,
                COALESCE(SUM(CASE WHEN o.payment_status = 'Successful'
                                       AND o.paystack_reference IS NOT NULL
                                       AND o.paid_at IS NOT NULL
                                  THEN oi.quantity ELSE 0 END), 0) AS total_products_sold,
                COALESCE(SUM(CASE WHEN o.payment_status = 'Successful'
                                       AND o.paystack_reference IS NOT NULL
                                       AND o.paid_at IS NOT NULL
                                  THEN oi.price * oi.quantity ELSE 0 END), 0) AS total_revenue,
                COUNT(DISTINCT CASE WHEN o.status = 'Pending' THEN o.id END) AS pending_orders,
                COUNT(DISTINCT CASE WHEN o.status = 'Cancelled' THEN o.id END) AS cancelled_orders
             FROM orders o
             LEFT JOIN order_items oi ON oi.order_id = o.id"
            . ($dateCondition ? " " . $dateCondition : "");

        $summaryStmt = $this->conn->prepare($summarySql);
        if ($dateParams) {
            $summaryStmt->bind_param($dateType, ...$dateParams);
        }
        $summaryStmt->execute();
        $row = $summaryStmt->get_result()->fetch_assoc();
        $summaryStmt->close();
        if ($row) {
            $summary = [
                'total_orders' => (int) $row['total_orders'],
                'total_products_sold' => (int) $row['total_products_sold'],
                'total_revenue' => (float) $row['total_revenue'],
                'pending_orders' => (int) $row['pending_orders'],
                'cancelled_orders' => (int) $row['cancelled_orders'],
            ];
        }

        $productSql =
            "SELECT p.id, p.name,
                    SUM(oi.quantity) AS quantity_sold,
                    SUM(oi.price * oi.quantity) AS product_revenue
             FROM order_items oi
             INNER JOIN orders o ON o.id = oi.order_id
             INNER JOIN products p ON p.id = oi.product_id
             WHERE o.payment_status = 'Successful'
               AND o.paystack_reference IS NOT NULL
               AND o.paid_at IS NOT NULL";
        if ($period === 'today') {
            $productSql .= " AND DATE(o.created_at) = CURDATE()";
        } elseif ($period === 'week') {
            $productSql .= " AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                             AND o.created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)";
        } elseif ($period === 'month') {
            $productSql .= " AND o.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                             AND o.created_at < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)";
        } elseif ($period === 'custom' && $customFrom !== '' && $customTo !== '') {
            $productSql .= " AND o.created_at >= ? AND o.created_at < DATE_ADD(?, INTERVAL 1 DAY)";
        }
        $productSql .= " GROUP BY p.id, p.name ORDER BY quantity_sold DESC, p.name ASC";

        $productStmt = $this->conn->prepare($productSql);
        if ($dateParams) {
            $productStmt->bind_param($dateType, ...$dateParams);
        }
        $productStmt->execute();
        $productReport = $productStmt->get_result();

        $historySql =
            "SELECT o.id, o.total_amount, o.status, o.payment_status, o.created_at, c.full_name,
                    GROUP_CONCAT(CONCAT(p.name, ' (', oi.quantity, ')') SEPARATOR ', ') AS products
             FROM orders o
             INNER JOIN customers c ON c.id = o.customer_id
             LEFT JOIN order_items oi ON oi.order_id = o.id
             LEFT JOIN products p ON p.id = oi.product_id"
            . ($dateCondition ? " " . $dateCondition : "")
            . " GROUP BY o.id, o.total_amount, o.status, o.payment_status, o.created_at, c.full_name
                ORDER BY o.created_at DESC";

        $historyStmt = $this->conn->prepare($historySql);
        if ($dateParams) {
            $historyStmt->bind_param($dateType, ...$dateParams);
        }
        $historyStmt->execute();
        $salesHistory = $historyStmt->get_result();

        return [
            'summary' => $summary,
            'product_report' => $productReport,
            'sales_history' => $salesHistory,
        ];
    }
}
