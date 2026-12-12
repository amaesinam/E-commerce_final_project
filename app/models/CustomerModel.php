<?php

require_once __DIR__ . '/BaseModel.php';

class CustomerModel extends BaseModel
{
    public function findByEmail($email)
    {
        $stmt = $this->conn->prepare("SELECT id, full_name, email, password, role FROM customers WHERE email = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('s', $email);
        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    public function findById($customerId)
    {
        $stmt = $this->conn->prepare(
            "SELECT full_name, email, phone, password, role, created_at FROM customers WHERE id = ?"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    public function findEmailById($customerId)
    {
        $stmt = $this->conn->prepare("SELECT email FROM customers WHERE id = ?");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? $row['email'] : null;
    }

    public function emailExists($email, $excludeId = null)
    {
        if ($excludeId !== null) {
            $stmt = $this->conn->prepare("SELECT id FROM customers WHERE email = ? AND id <> ? LIMIT 1");
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param('si', $email, $excludeId);
        } else {
            $stmt = $this->conn->prepare("SELECT id FROM customers WHERE email = ? LIMIT 1");
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param('s', $email);
        }
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    }

    public function createCustomer($fullName, $email, $phone, $passwordHash)
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO customers (full_name, email, phone, password, role) VALUES (?, ?, ?, ?, 'customer')"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ssss', $fullName, $email, $phone, $passwordHash);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function updateProfile($customerId, $fullName, $email, $phone)
    {
        $stmt = $this->conn->prepare("UPDATE customers SET full_name = ?, email = ?, phone = ? WHERE id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('sssi', $fullName, $email, $phone, $customerId);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function updatePassword($customerId, $passwordHash)
    {
        $stmt = $this->conn->prepare("UPDATE customers SET password = ? WHERE id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('si', $passwordHash, $customerId);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function countAllProducts()
    {
        $res = $this->conn->query("SELECT COUNT(*) AS c FROM products");
        return $res ? (int) $res->fetch_assoc()['c'] : 0;
    }

    public function countAllOrders()
    {
        $res = $this->conn->query("SELECT COUNT(*) AS c FROM orders");
        return $res ? (int) $res->fetch_assoc()['c'] : 0;
    }

    public function countOrdersForCustomer($customerId)
    {
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS c FROM orders WHERE customer_id = ?");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        $count = (int) $stmt->get_result()->fetch_assoc()['c'];
        $stmt->close();
        return $count;
    }

    public function countFeesForCustomer($customerId)
    {
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS c FROM school_fee_payments WHERE customer_id = ?");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        $count = (int) $stmt->get_result()->fetch_assoc()['c'];
        $stmt->close();
        return $count;
    }

    public function getCustomerDetail($customerId)
    {
        $stmt = $this->conn->prepare(
            "SELECT id, full_name, email, phone, role, created_at,
                    (SELECT COUNT(*) FROM school_fee_payments sfp WHERE sfp.customer_id = customers.id) AS fee_count
             FROM customers WHERE id = ?"
        );
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    public function searchCustomers($search = '')
    {
        $sql =
            "SELECT c.id, c.full_name, c.email, c.phone, c.created_at,
                    (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count
             FROM customers c";
        $types = '';
        $params = [];
        if ($search !== '') {
            $pattern = '%' . $search . '%';
            $sql .= " WHERE c.full_name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?";
            $types = 'sss';
            $params = [$pattern, $pattern, $pattern];
        }
        $sql .= " ORDER BY c.created_at DESC";
        $stmt = $this->conn->prepare($sql);
        if ($params) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        return $stmt->get_result();
    }
}
