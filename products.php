<?php
require_once __DIR__ . '/includes/security.php';
require_once "config/database.php";
require_once __DIR__ . '/includes/cart_helpers.php';

function products_cart_response($success, $message, $status_code)
{
    $is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

    if ($is_ajax) {
        http_response_code($status_code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => $success,
            'message' => $message,
            'cart_count' => store_cart_total_quantity(),
        ]);
        exit();
    }

    $_SESSION['shop_cart_flash'] = ['success' => $success, 'message' => $message];
    header('Location: products.php', true, 303);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    if (!store_cart_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        products_cart_response(false, 'Your session expired. Reload the Shop page and try again.', 419);
    }

    $product_id = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
    $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
    if (!$product_id || !$quantity || $quantity < 1 || $quantity > 100000) {
        products_cart_response(false, 'Choose a valid product quantity.', 422);
    }

    $stmt = $conn->prepare("SELECT id FROM products WHERE id = ?");
    if (!$stmt) {
        products_cart_response(false, 'Unable to add this product right now.', 500);
    }
    $stmt->bind_param('i', $product_id);
    $stmt->execute();
    $product_exists = $stmt->get_result()->num_rows > 0;
    $stmt->close();

    if (!$product_exists) {
        products_cart_response(false, 'This product is no longer available.', 404);
    }

    $existing_quantity = filter_var($_SESSION['cart'][$product_id] ?? 0, FILTER_VALIDATE_INT);
    if (!$existing_quantity || $existing_quantity < 0) {
        $existing_quantity = 0;
    }
    if ($existing_quantity + $quantity > 100000) {
        products_cart_response(false, 'That quantity exceeds the cart limit.', 422);
    }

    $_SESSION['cart'][$product_id] = $existing_quantity + $quantity;
    unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);
    products_cart_response(true, 'Added to cart successfully!', 200);
}

// Retrieve products from database
$sql = "SELECT id, name, description, category, school_level, price, image FROM products ORDER BY id DESC";
$result = $conn->query($sql);

$products = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $products[] = [
            "id" => $row['id'],
            "name" => $row['name'],
            "description" => $row['description'] ?? '',
            "category" => $row['category'],
            "level" => $row['school_level'],
            "price" => $row['price'],
            "image" => $row['image']
        ];
    }
}

$shop_cart_flash = $_SESSION['shop_cart_flash'] ?? null;
unset($_SESSION['shop_cart_flash']);
$swal_alert = is_array($shop_cart_flash) && !empty($shop_cart_flash['message'])
    ? [
        'icon' => !empty($shop_cart_flash['success']) ? 'success' : 'error',
        'title' => !empty($shop_cart_flash['success']) ? 'Cart Updated' : 'Notice',
        'text' => (string) $shop_cart_flash['message'],
    ]
    : null;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop | Camied Behills International School</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>

<body>

<?php require __DIR__ . '/includes/header.php'; ?>

<main class="page-content">
    <section class="shop-heading">
        <h1>School Essentials</h1>
        <p>Browse uniforms, textbooks, stationery, and accessories from Creche through Junior High School.</p>
    </section>

    <section class="shop-container">
        <aside class="filter-section" aria-label="Product filters">
            <h3>Categories</h3>
            <button type="button" data-filter-category="all" class="is-active" onclick="filterProducts('all')">All Products</button>
            <button type="button" data-filter-category="Uniforms" onclick="filterProducts('Uniforms')">Uniforms</button>
            <button type="button" data-filter-category="Books" onclick="filterProducts('Books')">Books &amp; Textbooks</button>
            <button type="button" data-filter-category="Stationery" onclick="filterProducts('Stationery')">Stationery</button>
            <button type="button" data-filter-category="Accessories" onclick="filterProducts('Accessories')">Accessories</button>

            <h3>School Level</h3>
            <button type="button" data-filter-level="all" class="is-active" onclick="filterLevel('all')">All Levels</button>
            <button type="button" data-filter-level="Creche" onclick="filterLevel('Creche')">Creche</button>
            <button type="button" data-filter-level="Nursery" onclick="filterLevel('Nursery')">Nursery</button>
            <button type="button" data-filter-level="Kindergarten" onclick="filterLevel('Kindergarten')">Kindergarten</button>
            <button type="button" data-filter-level="Primary" onclick="filterLevel('Primary')">Primary</button>
            <button type="button" data-filter-level="JHS" onclick="filterLevel('JHS')">JHS</button>

            <button type="button" onclick="resetShopFilters()" style="margin-top: 14px; text-align: center; font-weight: 600;">
                Reset Filters
            </button>
        </aside>

        <div class="products-section">
            <div class="shop-toolbar">
                <input
                    id="shop-search"
                    type="search"
                    class="shop-search-input"
                    placeholder="Search uniforms, books, stationery..."
                    aria-label="Search products"
                >
                <span id="shop-results-count" class="shop-results-count">
                    Showing <?php echo count($products); ?> product<?php echo count($products) === 1 ? '' : 's'; ?>
                </span>
            </div>

            <div
                id="cart-message"
                class="shop-cart-message<?php echo is_array($shop_cart_flash) ? ' is-visible' : ''; ?><?php echo is_array($shop_cart_flash) && empty($shop_cart_flash['success']) ? ' is-error' : ''; ?>"
                role="status"
                aria-live="polite"
            >
                <?php if (is_array($shop_cart_flash)): ?>
                    <?php echo htmlspecialchars((string) ($shop_cart_flash['message'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                <?php endif; ?>
            </div>

            <div class="products-grid">
                <?php if (count($products) > 0): ?>
                    <?php foreach ($products as $product): ?>
                        <article
                            class="product-card"
                            data-category="<?php echo htmlspecialchars($product['category'], ENT_QUOTES, 'UTF-8'); ?>"
                            data-level="<?php echo htmlspecialchars($product['level'], ENT_QUOTES, 'UTF-8'); ?>"
                            data-name="<?php echo htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8'); ?>"
                            data-description="<?php echo htmlspecialchars($product['description'], ENT_QUOTES, 'UTF-8'); ?>"
                        >
                            <div class="product-image">
                                <img
                                    src="assets/images/<?php echo rawurlencode((string) $product['image']); ?>"
                                    alt="<?php echo htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                >
                            </div>

                            <div class="product-info">
                                <div class="product-meta">
                                    <span class="product-category">
                                        <?php echo htmlspecialchars($product['category'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                    <span class="product-level-tag">
                                        <?php echo htmlspecialchars($product['level'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </div>

                                <h3><?php echo htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8'); ?></h3>

                                <?php if ($product['description'] !== ''): ?>
                                    <p class="product-desc"><?php echo htmlspecialchars($product['description'], ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php endif; ?>

                                <h4>GH₵<?php echo number_format((float) $product['price'], 2); ?></h4>

                                <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                                    <a href="admin/manage_products.php?edit=<?php echo (int) $product['id']; ?>" class="btn btn-secondary">
                                        Edit in Admin
                                    </a>
                                <?php else: ?>
                                    <form method="POST" action="products.php" class="add-to-cart-form">
                                        <input type="hidden" name="product_id" value="<?php echo (int) $product['id']; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['cart_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="add_to_cart" value="1">
                                        <input
                                            type="number"
                                            name="quantity"
                                            value="1"
                                            min="1"
                                            max="100000"
                                            aria-label="Quantity for <?php echo htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                        >
                                        <button type="submit" class="add-cart">Add to Cart</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p>No products available at the moment.</p>
                <?php endif; ?>
            </div>

            <div id="no-filter-results" class="empty-filter-state">
                <h3>No matching products found</h3>
                <p>Try clearing your search or choosing a different category or school level.</p>
                <button type="button" class="btn btn-primary" onclick="resetShopFilters()" style="margin-top: 12px;">
                    Show All Products
                </button>
            </div>
        </div>
    </section>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>

</body>
</html>