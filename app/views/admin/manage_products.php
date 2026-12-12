<?php
if (!function_exists('escape_product_value')) {
    function escape_product_value($value)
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
    <title>Manage Products | Camied Behills International School</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=20261212b">
</head>

<body>

<?php require BASE_PATH . '/includes/admin_header.php'; ?>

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

<?php require BASE_PATH . '/includes/footer.php'; ?>

</body>
</html>
