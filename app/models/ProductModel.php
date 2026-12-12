<?php

require_once __DIR__ . '/BaseModel.php';

class ProductModel extends BaseModel
{
    public function getCategoryCounts()
    {
        $counts = [
            'Uniforms' => 0,
            'Books' => 0,
            'Stationery' => 0,
            'Accessories' => 0,
        ];
        $total = 0;

        $res = $this->conn->query("SELECT category, COUNT(*) AS total FROM products GROUP BY category");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $cat = (string) ($row['category'] ?? '');
                $cnt = (int) ($row['total'] ?? 0);
                if (array_key_exists($cat, $counts)) {
                    $counts[$cat] = $cnt;
                }
                $total += $cnt;
            }
        }

        return ['categories' => $counts, 'total' => $total];
    }

    public function getFeaturedWithExistingImages($imagesDir, $limit = 4)
    {
        $items = [];
        $res = $this->conn->query(
            "SELECT id, name, description, category, school_level, price, image
             FROM products
             ORDER BY id DESC"
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $img = (string) ($row['image'] ?? '');
                if ($img !== '' && is_file($imagesDir . '/' . basename($img))) {
                    $items[] = $row;
                    if (count($items) >= $limit) {
                        break;
                    }
                }
            }
        }
        return $items;
    }

    public function getAllForShop()
    {
        $products = [];
        $res = $this->conn->query("SELECT id, name, description, category, school_level, price, image FROM products ORDER BY id DESC");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $products[] = [
                    'id' => $row['id'],
                    'name' => $row['name'],
                    'description' => $row['description'] ?? '',
                    'category' => $row['category'],
                    'level' => $row['school_level'],
                    'price' => $row['price'],
                    'image' => $row['image'],
                ];
            }
        }
        return $products;
    }

    public function getAllForAdmin()
    {
        return $this->conn->query(
            "SELECT id, name, category, school_level, price, image
             FROM products ORDER BY created_at DESC, id DESC"
        );
    }

    public function exists($productId)
    {
        $stmt = $this->conn->prepare("SELECT id FROM products WHERE id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $productId);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    }

    public function findById($productId)
    {
        $stmt = $this->conn->prepare(
            "SELECT id, name, description, category, school_level, price, image
             FROM products WHERE id = ?"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $productId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    public function findByIds(array $productIds)
    {
        if (!$productIds) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($productIds), '?'));
        $stmt = $this->conn->prepare("SELECT id, name, image, price FROM products WHERE id IN ($placeholders)");
        if (!$stmt) {
            return [];
        }
        $types = str_repeat('i', count($productIds));
        $stmt->bind_param($types, ...$productIds);
        $stmt->execute();
        $res = $stmt->get_result();
        $map = [];
        while ($row = $res->fetch_assoc()) {
            $map[(int) $row['id']] = $row;
        }
        $stmt->close();
        return $map;
    }

    public function countLinkedOrderItems($productId)
    {
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS total FROM order_items WHERE product_id = ?");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('i', $productId);
        $stmt->execute();
        $total = (int) $stmt->get_result()->fetch_assoc()['total'];
        $stmt->close();
        return $total;
    }

    public function create($name, $description, $category, $schoolLevel, $price, $image)
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO products (name, description, category, school_level, price, image)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ssssds', $name, $description, $category, $schoolLevel, $price, $image);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function update($productId, $name, $description, $category, $schoolLevel, $price, $image)
    {
        $stmt = $this->conn->prepare(
            "UPDATE products
             SET name = ?, description = ?, category = ?, school_level = ?, price = ?, image = ?
             WHERE id = ?"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ssssdsi', $name, $description, $category, $schoolLevel, $price, $image, $productId);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function delete($productId)
    {
        $stmt = $this->conn->prepare("DELETE FROM products WHERE id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $productId);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}
