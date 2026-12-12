<?php

require_once __DIR__ . '/BaseController.php';
require_once BASE_PATH . '/app/models/ProductModel.php';
require_once BASE_PATH . '/includes/cart_helpers.php';

class CartController extends BaseController
{
    public function handle()
    {
        $productModel = new ProductModel($this->conn);
        $cartMessage = '';
        $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        $isCartPost = $_SERVER['REQUEST_METHOD'] === 'POST'
            && (isset($_POST['add_to_cart']) || isset($_POST['update_cart']) || isset($_POST['remove_product']));

        if ($isCartPost) {
            if (!store_cart_csrf_is_valid($_POST['csrf_token'] ?? null)) {
                $cartMessage = 'Your session expired. Reload the page and try again.';
                if ($isAjax) {
                    http_response_code(419);
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['success' => false, 'message' => $cartMessage]);
                    exit();
                }
            } elseif (isset($_POST['add_to_cart'])) {
                $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
                $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
                if (!$productId || !$quantity || $quantity < 1 || $quantity > 100000) {
                    $cartMessage = 'Choose a valid product quantity.';
                } elseif (!$productModel->exists($productId)) {
                    $cartMessage = 'This product is no longer available.';
                } else {
                    $currentQty = (int) ($_SESSION['cart'][$productId] ?? 0);
                    if ($currentQty + $quantity > 100000) {
                        $cartMessage = 'That quantity exceeds the cart limit.';
                    } else {
                        $_SESSION['cart'][$productId] = $currentQty + $quantity;
                        unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);
                        $_SESSION['shop_cart_flash'] = [
                            'success' => true,
                            'message' => 'Added to cart successfully!',
                        ];
                        $this->redirect('products.php', 303);
                    }
                }
            } elseif (isset($_POST['remove_product'])) {
                $productId = filter_var($_POST['remove_product'], FILTER_VALIDATE_INT);
                if (!$productId || !array_key_exists($productId, $_SESSION['cart'])) {
                    $cartMessage = 'That cart item could not be found.';
                } else {
                    unset($_SESSION['cart'][$productId]);
                    unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);
                    $_SESSION['cart_flash'] = [
                        'icon' => 'success',
                        'title' => 'Item Removed',
                        'text' => 'The product was removed from your shopping cart.',
                    ];
                    $this->redirect('cart.php', 303);
                }
            } elseif (isset($_POST['update_cart'])) {
                $submitted = $_POST['quantities'] ?? null;
                $updated = [];
                if (!is_array($submitted)) {
                    $cartMessage = 'Cart quantities were not submitted correctly.';
                } else {
                    foreach ($submitted as $rawId => $rawQty) {
                        $productId = filter_var($rawId, FILTER_VALIDATE_INT);
                        $quantity = filter_var($rawQty, FILTER_VALIDATE_INT);
                        if (
                            !$productId
                            || !array_key_exists($productId, $_SESSION['cart'])
                            || $quantity === false
                            || $quantity < 0
                            || $quantity > 100000
                        ) {
                            $cartMessage = 'One or more cart quantities are invalid.';
                            break;
                        }
                        $updated[$productId] = $quantity;
                    }

                    if ($cartMessage === '') {
                        foreach ($updated as $productId => $quantity) {
                            if ($quantity === 0) {
                                unset($_SESSION['cart'][$productId]);
                            } else {
                                $_SESSION['cart'][$productId] = $quantity;
                            }
                        }
                        unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);

                        if ($isAjax) {
                            $newTotal = 0.0;
                            $subtotals = [];
                            $pids = array_keys($_SESSION['cart']);
                            if ($pids) {
                                $map = $productModel->findByIds($pids);
                                foreach ($map as $pid => $prow) {
                                    $qty = (int) ($_SESSION['cart'][$pid] ?? 0);
                                    $sub = (float) $prow['price'] * $qty;
                                    $newTotal += $sub;
                                    $subtotals[$pid] = number_format($sub, 2);
                                }
                            }
                            header('Content-Type: application/json; charset=utf-8');
                            echo json_encode([
                                'success' => true,
                                'cart_count' => store_cart_total_quantity(),
                                'total_formatted' => number_format($newTotal, 2),
                                'subtotals' => $subtotals,
                                'empty' => empty($_SESSION['cart']),
                            ]);
                            exit();
                        }

                        $_SESSION['cart_flash'] = [
                            'icon' => 'success',
                            'title' => 'Cart Updated',
                            'text' => 'Your shopping cart quantities have been updated.',
                        ];
                        $this->redirect('cart.php', 303);
                    } elseif ($isAjax) {
                        http_response_code(422);
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode(['success' => false, 'message' => $cartMessage]);
                        exit();
                    }
                }
            }
        }

        $cartProducts = [];
        $total = 0;
        if (!empty($_SESSION['cart'])) {
            $productIds = array_values(array_filter(array_map('intval', array_keys($_SESSION['cart'])), function ($id) {
                return $id > 0;
            }));
            if ($productIds) {
                $map = $productModel->findByIds($productIds);
                foreach ($map as $product) {
                    $product['quantity'] = (int) ($_SESSION['cart'][$product['id']] ?? 0);
                    $product['subtotal'] = $product['price'] * $product['quantity'];
                    $total += $product['subtotal'];
                    $cartProducts[] = $product;
                }
            }
        }

        $cartFlash = $_SESSION['cart_flash'] ?? null;
        unset($_SESSION['cart_flash']);
        if ($cartMessage !== '') {
            $swalAlert = ['icon' => 'error', 'title' => 'Cart Notice', 'text' => $cartMessage];
        } elseif (is_array($cartFlash) && !empty($cartFlash['text'])) {
            $swalAlert = $cartFlash;
        } else {
            $swalAlert = null;
        }

        $this->render('shop/cart', [
            'cart_message' => $cartMessage,
            'cart_products' => $cartProducts,
            'total' => $total,
            'swal_alert' => $swalAlert,
        ]);
    }
}
