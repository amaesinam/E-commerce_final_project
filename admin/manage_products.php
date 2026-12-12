<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 * Shared Declaration: Admin Portal Module (admin/dashboard.php, manage_products.php, customers_orders.php, sales_reports.php)
 *
 * AI-assisted sections:
 * - Image upload validation/permission hardening (MIME, size, chmod) and Post-Redirect-Get flash handling.
 * - Prepared filter queries for customer/order search and date-range sales analytics.
 *
 * Independently developed:
 * - Admin dashboard layout, product catalog management rules, and school fee collection oversight.
 * - Database queries, fulfilment status workflow, and reporting requirements.
 */
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION['customer_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

if (!isset($_SESSION['product_csrf_token'])) {
    $_SESSION['product_csrf_token'] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION['product_csrf_token'];
$categories = ['Books', 'Uniforms', 'Stationery', 'Accessories'];
$school_levels = ['Creche', 'Nursery', 'Kindergarten', 'Primary', 'JHS'];
$message = "";
$message_type = "";
$edit_product = null;

function escape_product_value($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function remove_product_image($image)
{
    if (!$image) {
        return;
    }

    $image_path = __DIR__ . "/../assets/images/" . basename($image);

    if (is_file($image_path)) {
        unlink($image_path);
    }
}

function upload_product_image($file, &$error_message)
{
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        $error_message = "Product images must be 2 MB or smaller.";
        return false;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_message = "The product image could not be uploaded.";
        return false;
    }

    if ($file['size'] > 2 * 1024 * 1024) {
        $error_message = "Product images must be 2 MB or smaller.";
        return false;
    }

    $mime_types = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp'
    ];

    $image_info = @getimagesize($file['tmp_name']);
    $mime_type = null;
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime_type = $finfo->file($file['tmp_name']);
    } elseif (is_array($image_info) && isset($image_info['mime'])) {
        $mime_type = $image_info['mime'];
    }

    if (!isset($mime_types[$mime_type]) || $image_info === false) {
        $error_message = "Only valid JPG, PNG, GIF or WEBP images are allowed.";
        return false;
    }

    $upload_dir = __DIR__ . "/../assets/images";
    if (!is_dir($upload_dir) && !@mkdir($upload_dir, 0775, true)) {
        $error_message = "The product images folder is not available.";
        return false;
    }

    $new_filename = bin2hex(random_bytes(16)) . "." . $mime_types[$mime_type];
    $destination = $upload_dir . "/" . $new_filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        $error_message = "The product image could not be saved. Please check folder permissions.";
        return false;
    }

    @chmod($destination, 0644);
    return $new_filename;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submitted_token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrf_token, $submitted_token)) {
        $message = "The form session expired. Please try again.";
        $message_type = "error";
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'delete') {
            $product_id = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);

            if (!$product_id) {
                $message = "Invalid product selected.";
                $message_type = "error";
            } else {
                $check_orders = $conn->prepare(
                    "SELECT COUNT(*) AS total FROM order_items WHERE product_id = ?"
                );
                $check_orders->bind_param("i", $product_id);
                $check_orders->execute();
                $order_count = (int) $check_orders->get_result()->fetch_assoc()['total'];
                $check_orders->close();

                if ($order_count > 0) {
                    $message = "This product cannot be deleted because it is linked to existing orders.";
                    $message_type = "error";
                } else {
                    $find_product = $conn->prepare(
                        "SELECT image FROM products WHERE id = ?"
                    );
                    $find_product->bind_param("i", $product_id);
                    $find_product->execute();
                    $product_result = $find_product->get_result();
                    $product = $product_result->fetch_assoc();
                    $find_product->close();

                    if (!$product) {
                        $message = "Product not found.";
                        $message_type = "error";
                    } else {
                        $delete_product = $conn->prepare("DELETE FROM products WHERE id = ?");
                        $delete_product->bind_param("i", $product_id);

                        if ($delete_product->execute()) {
                            remove_product_image($product['image']);
                            $message = "Product deleted successfully.";
                            $message_type = "success";
                        } else {
                            $message = "Unable to delete the product.";
                            $message_type = "error";
                        }

                        $delete_product->close();
                    }
                }
            }
        } elseif ($action === 'add' || $action === 'update') {
            $product_id = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $category = $_POST['category'] ?? '';
            $school_level = $_POST['school_level'] ?? '';
            $price_input = trim($_POST['price'] ?? '');
            $price = is_numeric($price_input) ? (float) $price_input : -1;
            $validation_error = "";

            if ($action === 'update' && !$product_id) {
                $validation_error = "Invalid product selected.";
            } elseif ($name === '' || strlen($name) > 150) {
                $validation_error = "Product names must contain 1 to 150 characters.";
            } elseif (!in_array($category, $categories, true)) {
                $validation_error = "Please select a valid category.";
            } elseif (!in_array($school_level, $school_levels, true)) {
                $validation_error = "Please select a valid school level.";
            } elseif (!is_numeric($price_input) || !is_finite($price) || $price < 0) {
                $validation_error = "Please enter a valid non-negative price.";
            }

            $new_image = null;

            if ($validation_error === "") {
                $new_image = upload_product_image($_FILES['image'] ?? null, $validation_error);

                if ($new_image === false) {
                    $validation_error = $validation_error ?: "Invalid product image.";
                } elseif ($action === 'add' && $new_image === null) {
                    $validation_error = "Please select a product image.";
                }
            }

            if ($validation_error !== "") {
                if ($new_image) {
                    remove_product_image($new_image);
                }

                $message = $validation_error;
                $message_type = "error";
            } elseif ($action === 'add') {
                $insert_product = $conn->prepare(
                    "INSERT INTO products
                    (name, description, category, school_level, price, image)
                    VALUES (?, ?, ?, ?, ?, ?)"
                );
                $insert_product->bind_param(
                    "ssssds",
                    $name,
                    $description,
                    $category,
                    $school_level,
                    $price,
                    $new_image
                );

                if ($insert_product->execute()) {
                    $message = "Product added successfully.";
                    $message_type = "success";
                } else {
                    remove_product_image($new_image);
                    $message = "Unable to add the product.";
                    $message_type = "error";
                }

                $insert_product->close();
            } else {
                $find_product = $conn->prepare(
                    "SELECT image FROM products WHERE id = ?"
                );
                $find_product->bind_param("i", $product_id);
                $find_product->execute();
                $existing_product = $find_product->get_result()->fetch_assoc();
                $find_product->close();

                if (!$existing_product) {
                    if ($new_image) {
                        remove_product_image($new_image);
                    }
                    $message = "Product not found.";
                    $message_type = "error";
                } else {
                    $image = $new_image ?: $existing_product['image'];
                    $update_product = $conn->prepare(
                        "UPDATE products
                         SET name = ?, description = ?, category = ?, school_level = ?, price = ?, image = ?
                         WHERE id = ?"
                    );
                    $update_product->bind_param(
                        "ssssdsi",
                        $name,
                        $description,
                        $category,
                        $school_level,
                        $price,
                        $image,
                        $product_id
                    );

                    if ($update_product->execute()) {
                        if ($new_image && $existing_product['image'] !== $new_image) {
                            remove_product_image($existing_product['image']);
                        }
                        $message = "Product updated successfully.";
                        $message_type = "success";
                    } else {
                        if ($new_image) {
                            remove_product_image($new_image);
                        }
                        $message = "Unable to update the product.";
                        $message_type = "error";
                    }

                    $update_product->close();
                }
            }
        } else {
            $message = "Invalid product action.";
            $message_type = "error";
        }
    }
}

if ($message === '' && isset($_SESSION['product_flash']) && is_array($_SESSION['product_flash'])) {
    $message = (string) ($_SESSION['product_flash']['message'] ?? '');
    $message_type = (string) ($_SESSION['product_flash']['type'] ?? '');
    unset($_SESSION['product_flash']);
} elseif ($message !== '' && $message_type === 'success') {
    $_SESSION['product_flash'] = ['message' => $message, 'type' => $message_type];
    header('Location: manage_products.php', true, 303);
    exit();
}

if (isset($_GET['edit'])) {
    $edit_id = filter_var($_GET['edit'], FILTER_VALIDATE_INT);

    if ($edit_id) {
        $edit_query = $conn->prepare(
            "SELECT id, name, description, category, school_level, price, image
             FROM products WHERE id = ?"
        );
        $edit_query->bind_param("i", $edit_id);
        $edit_query->execute();
        $edit_product = $edit_query->get_result()->fetch_assoc();
        $edit_query->close();
    }
}

$products = $conn->query(
    "SELECT id, name, category, school_level, price, image
     FROM products ORDER BY created_at DESC, id DESC"
);
$swal_alert = $message !== ""
    ? [
        'icon' => $message_type === 'success' ? 'success' : 'error',
        'title' => $message_type === 'success' ? 'Catalogue Updated' : 'Product Error',
        'text' => $message,
    ]
    : null;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Products | Camied Behills International School</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=20261212b">
</head>

<body>

<?php require __DIR__ . '/../includes/admin_header.php'; ?>

<main class="admin-container page-content">
    <div class="admin-heading">
        <h1>Manage Products</h1>
        <p>Add, update, and remove products from the customer catalogue.</p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo escape_product_value($message_type); ?>">
            <?php echo escape_product_value($message); ?>
        </div>
    <?php endif; ?>

    <section class="product-form">
        <h2 style="color: var(--navy); margin-bottom: 18px;"><?php echo $edit_product ? "Edit Product" : "Add New Product"; ?></h2>

        <form method="POST" action="manage_products.php<?php echo $edit_product ? '?edit=' . (int) $edit_product['id'] : ''; ?>" enctype="multipart/form-data" class="js-product-form">
            <input type="hidden" name="csrf_token" value="<?php echo escape_product_value($csrf_token); ?>">
            <input type="hidden" name="action" value="<?php echo $edit_product ? 'update' : 'add'; ?>">

            <?php if ($edit_product): ?>
                <input type="hidden" name="product_id" value="<?php echo (int) $edit_product['id']; ?>">
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="name">Product Name</label>
                    <input id="name" type="text" name="name" maxlength="150" required
                           value="<?php echo escape_product_value($edit_product['name'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="price">Price (GH₵)</label>
                    <input id="price" type="number" name="price" min="0" step="0.01" required
                           value="<?php echo $edit_product ? escape_product_value($edit_product['price']) : ''; ?>">
                </div>

                <div class="form-group">
                    <label for="category">Category</label>
                    <select id="category" name="category" required>
                        <option value="">Select category</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?php echo escape_product_value($category); ?>"
                                <?php echo (($edit_product['category'] ?? '') === $category) ? 'selected' : ''; ?>>
                                <?php echo escape_product_value($category); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="school_level">School Level</label>
                    <select id="school_level" name="school_level" required>
                        <option value="">Select school level</option>
                        <?php foreach ($school_levels as $school_level): ?>
                            <option value="<?php echo escape_product_value($school_level); ?>"
                                <?php echo (($edit_product['school_level'] ?? '') === $school_level) ? 'selected' : ''; ?>>
                                <?php echo escape_product_value($school_level); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group full-width">
                    <label for="description">Description</label>
                    <textarea id="description" name="description"><?php echo escape_product_value($edit_product['description'] ?? ''); ?></textarea>
                </div>

                <div class="form-group full-width">
                    <label for="image">
                        Product Image
                        <?php echo $edit_product ? '(optional when editing)' : ''; ?>
                    </label>
                    <input id="image" type="file" name="image" accept=".jpg,.jpeg,.png,.gif,.webp"
                        <?php echo $edit_product ? '' : 'required'; ?>>
                    <?php if ($edit_product && $edit_product['image']): ?>
                        <small>Current image: <?php echo escape_product_value($edit_product['image']); ?></small>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="admin-button">
                    <?php echo $edit_product ? "Update Product" : "Add Product"; ?>
                </button>
                <?php if ($edit_product): ?>
                    <a href="manage_products.php" class="admin-button cancel-button">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <section class="products-table-wrapper">
        <h2 style="color: var(--navy); margin-bottom: 16px;">Catalogue Products</h2>

        <div class="table-wrapper">
            <table class="products-table">
                <thead>
                    <tr>
                        <th>Image</th>
                        <th>Name</th>
                        <th>Category</th>
                        <th>School Level</th>
                        <th>Price</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($products && $products->num_rows > 0): ?>
                        <?php while ($product = $products->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <?php if ($product['image']): ?>
                                        <img class="product-thumbnail"
                                             src="../assets/images/<?php echo rawurlencode((string) $product['image']); ?>"
                                             alt="<?php echo escape_product_value($product['name']); ?>">
                                    <?php else: ?>
                                        No image
                                    <?php endif; ?>
                                </td>
                                <td><strong><?php echo escape_product_value($product['name']); ?></strong></td>
                                <td><?php echo escape_product_value($product['category']); ?></td>
                                <td><?php echo escape_product_value($product['school_level']); ?></td>
                                <td><strong>GH₵<?php echo number_format((float) $product['price'], 2); ?></strong></td>
                                <td>
                                    <div class="actions">
                                        <a class="action-button edit-button"
                                           href="manage_products.php?edit=<?php echo (int) $product['id']; ?>">
                                            Edit
                                        </a>
                                        <form method="POST" action="manage_products.php" class="js-confirm-delete-product"
                                              data-product-name="<?php echo escape_product_value($product['name']); ?>">
                                            <input type="hidden" name="csrf_token" value="<?php echo escape_product_value($csrf_token); ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="product_id" value="<?php echo (int) $product['id']; ?>">
                                            <button type="submit" class="action-button delete-button">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6">No products found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
