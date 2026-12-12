<?php

require_once __DIR__ . '/BaseController.php';
require_once BASE_PATH . '/app/models/ProductModel.php';
require_once BASE_PATH . '/includes/cart_helpers.php';

class ProductController extends BaseController
{
    private function cartResponse($success, $message, $statusCode)
    {
        $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        if ($isAjax) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => $success,
                'message' => $message,
                'cart_count' => store_cart_total_quantity(),
            ]);
            exit();
        }

        $_SESSION['shop_cart_flash'] = ['success' => $success, 'message' => $message];
        $this->redirect('products.php', 303);
    }

    public function shop()
    {
        $productModel = new ProductModel($this->conn);

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
            if (!store_cart_csrf_is_valid($_POST['csrf_token'] ?? null)) {
                $this->cartResponse(false, 'Your session expired. Reload the Shop page and try again.', 419);
            }

            $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
            if (!$productId || !$quantity || $quantity < 1 || $quantity > 100000) {
                $this->cartResponse(false, 'Choose a valid product quantity.', 422);
            }

            if (!$productModel->exists($productId)) {
                $this->cartResponse(false, 'This product is no longer available.', 404);
            }

            $existingQty = filter_var($_SESSION['cart'][$productId] ?? 0, FILTER_VALIDATE_INT);
            if (!$existingQty || $existingQty < 0) {
                $existingQty = 0;
            }
            if ($existingQty + $quantity > 100000) {
                $this->cartResponse(false, 'That quantity exceeds the cart limit.', 422);
            }

            $_SESSION['cart'][$productId] = $existingQty + $quantity;
            unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);
            $this->cartResponse(true, 'Added to cart successfully!', 200);
        }

        $products = $productModel->getAllForShop();
        $flash = $_SESSION['shop_cart_flash'] ?? null;
        unset($_SESSION['shop_cart_flash']);

        $swalAlert = is_array($flash) && !empty($flash['message'])
            ? [
                'icon' => !empty($flash['success']) ? 'success' : 'error',
                'title' => !empty($flash['success']) ? 'Cart Updated' : 'Notice',
                'text' => (string) $flash['message'],
            ]
            : null;

        $this->render('shop/products', [
            'products' => $products,
            'shop_cart_flash' => $flash,
            'swal_alert' => $swalAlert,
        ]);
    }
}
