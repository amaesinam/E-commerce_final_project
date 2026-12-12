<?php

require_once __DIR__ . '/BaseController.php';
require_once BASE_PATH . '/app/models/ProductModel.php';
require_once BASE_PATH . '/app/models/CustomerModel.php';
require_once BASE_PATH . '/app/models/OrderModel.php';
require_once BASE_PATH . '/config/paystack.php';

class CheckoutController extends BaseController
{
    public static function formatPesewas($amount)
    {
        return number_format(intdiv((int) $amount, 100), 0, '.', ',')
            . '.'
            . str_pad((string) ((int) $amount % 100), 2, '0', STR_PAD_LEFT);
    }

    private function loadCartSummary(ProductModel $productModel, $cart)
    {
        if (!is_array($cart)) {
            return ['items' => [], 'total' => 0, 'error' => 'Your cart data is invalid. Please return to your cart.'];
        }

        $cartQuantities = [];
        foreach ($cart as $rawProductId => $rawQuantity) {
            $productId = filter_var($rawProductId, FILTER_VALIDATE_INT);
            $quantity = filter_var($rawQuantity, FILTER_VALIDATE_INT);
            if (!$productId || !$quantity || $quantity < 1 || $quantity > 100000) {
                return ['items' => [], 'total' => 0, 'error' => 'Your cart contains an invalid quantity. Please update your cart.'];
            }
            $cartQuantities[$productId] = $quantity;
        }

        if (!$cartQuantities) {
            return ['items' => [], 'total' => 0, 'error' => 'Your cart is empty.'];
        }

        $products = $productModel->findByIds(array_keys($cartQuantities));
        if (count($products) !== count($cartQuantities)) {
            return ['items' => [], 'total' => 0, 'error' => 'One or more products in your cart are no longer available. Please review your cart.'];
        }

        $items = [];
        $totalPesewas = 0;
        $maximumPesewas = 9999999999;
        foreach ($cartQuantities as $productId => $quantity) {
            $product = $products[$productId];
            $pricePesewas = paystack_amount_to_pesewas($product['price']);
            if ($pricePesewas === false || $pricePesewas > intdiv($maximumPesewas - $totalPesewas, $quantity)) {
                return ['items' => [], 'total' => 0, 'error' => 'The cart total is invalid or exceeds the supported payment amount.'];
            }

            $subtotal = $pricePesewas * $quantity;
            $totalPesewas += $subtotal;
            $product['quantity'] = $quantity;
            $product['price_pesewas'] = $pricePesewas;
            $product['subtotal_pesewas'] = $subtotal;
            $items[] = $product;
        }

        return ['items' => $items, 'total' => $totalPesewas, 'error' => ''];
    }

    private function initializePaystackOrder(OrderModel $orderModel, CustomerModel $customerModel, array $order, $customerId)
    {
        if (!paystack_test_configuration_is_valid()) {
            return ['url' => '', 'error' => 'Paystack test mode is not configured. Please contact the site administrator.'];
        }

        $amountPesewas = paystack_amount_to_pesewas($order['total_amount']);
        if ($amountPesewas === false || empty($order['paystack_reference'])) {
            return ['url' => '', 'error' => 'This order cannot be sent for payment. Please contact the school office.'];
        }

        $email = $customerModel->findEmailById($customerId);
        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['url' => '', 'error' => 'Your account email could not be verified. Please update your account and retry.'];
        }

        $response = paystack_api_request('POST', '/transaction/initialize', [
            'email' => $email,
            'amount' => (string) $amountPesewas,
            'currency' => 'GHS',
            'reference' => $order['paystack_reference'],
            'callback_url' => PAYSTACK_ORDER_CALLBACK_URL,
            'metadata' => [
                'order_id' => (int) $order['id'],
                'customer_id' => $customerId,
                'purpose' => 'shopping_order',
            ],
        ]);

        $url = $response['body']['data']['authorization_url'] ?? '';
        $returnedRef = $response['body']['data']['reference'] ?? '';
        if (
            !$response['ok']
            || !is_string($url)
            || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_HOST) !== 'checkout.paystack.com'
            || !is_string($returnedRef)
            || !hash_equals($order['paystack_reference'], $returnedRef)
        ) {
            return ['url' => '', 'error' => 'Paystack checkout could not be started. Your order is saved and can be retried from My Orders.'];
        }

        if (!$orderModel->saveAuthorizationUrl((int) $order['id'], $customerId, $order['paystack_reference'], $url)) {
            return ['url' => '', 'error' => 'The checkout link could not be saved. Please try again from My Orders.'];
        }

        return ['url' => $url, 'error' => ''];
    }

    public function checkout()
    {
        $customerId = $this->requireCustomer('login.php');
        if (!isset($_SESSION['shopping_checkout_csrf_token'])) {
            $_SESSION['shopping_checkout_csrf_token'] = bin2hex(random_bytes(32));
        }

        $productModel = new ProductModel($this->conn);
        $customerModel = new CustomerModel($this->conn);
        $orderModel = new OrderModel($this->conn);

        $message = '';
        $messageType = '';
        $currentOrder = null;
        $requestedOrderId = filter_var($_GET['order_id'] ?? null, FILTER_VALIDATE_INT);
        $sessionOrderId = filter_var($_SESSION['active_shopping_order_id'] ?? null, FILTER_VALIDATE_INT);

        if ($requestedOrderId) {
            $currentOrder = $orderModel->loadOrderForCustomer($requestedOrderId, $customerId);
            if (!$currentOrder) {
                $message = 'That order could not be found in your account.';
                $messageType = 'error';
            }
        } elseif ($sessionOrderId) {
            $currentOrder = $orderModel->loadOrderForCustomer($sessionOrderId, $customerId);
            if (!$currentOrder) {
                unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);
            }
        }

        if (!$currentOrder && !$requestedOrderId && !$sessionOrderId && empty($_SESSION['cart'])) {
            $pendingOrderId = $orderModel->findLatestPendingOrderId($customerId);
            if ($pendingOrderId) {
                $currentOrder = $orderModel->loadOrderForCustomer($pendingOrderId, $customerId);
            }
        }

        if ($currentOrder && in_array($currentOrder['payment_status'], ['Pending', 'Failed'], true)) {
            $_SESSION['active_shopping_order_id'] = (int) $currentOrder['id'];
        } elseif ($currentOrder && $currentOrder['payment_status'] === 'Successful') {
            if ((int) ($_SESSION['active_shopping_order_id'] ?? 0) === (int) $currentOrder['id']) {
                unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);
            }
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $submittedToken = $_POST['csrf_token'] ?? '';
            if (!is_string($submittedToken) || !hash_equals($_SESSION['shopping_checkout_csrf_token'], $submittedToken)) {
                $message = 'Your checkout session expired. Reload the page and try again.';
                $messageType = 'error';
            } else {
                $postedOrderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
                $order = null;

                if ($postedOrderId) {
                    $order = $orderModel->loadOrderForCustomer($postedOrderId, $customerId);
                } elseif ($sessionOrderId) {
                    $order = $orderModel->loadOrderForCustomer($sessionOrderId, $customerId);
                }

                if ($postedOrderId && !$order) {
                    $message = 'That order could not be found in your account.';
                    $messageType = 'error';
                } elseif ($order && $order['payment_status'] === 'Successful') {
                    $message = 'This order has already been paid. You cannot pay for it again.';
                    $messageType = 'error';
                } elseif ($order && !in_array($order['payment_status'], ['Pending', 'Failed'], true)) {
                    $message = 'Payment is not enabled for this older order. Please start a new checkout from your cart.';
                    $messageType = 'error';
                } elseif ($order && $order['status'] === 'Cancelled') {
                    $message = 'This order was cancelled and cannot be paid.';
                    $messageType = 'error';
                } else {
                    if (!$order) {
                        $cartSummary = $this->loadCartSummary($productModel, $_SESSION['cart'] ?? []);
                        if ($cartSummary['error'] !== '') {
                            $message = $cartSummary['error'];
                            $messageType = 'error';
                        } elseif (!paystack_test_configuration_is_valid()) {
                            $message = 'Paystack test mode is not configured. Please contact the site administrator.';
                            $messageType = 'error';
                        } else {
                            $reference = 'SHOP-' . strtoupper(bin2hex(random_bytes(16)));
                            $createdOrderId = $orderModel->createOrderWithItems($customerId, $cartSummary, $reference);
                            if (!$createdOrderId) {
                                $message = 'Unable to create your order. Your cart has been kept; please try again.';
                                $messageType = 'error';
                            } else {
                                $_SESSION['active_shopping_order_id'] = $createdOrderId;
                                $order = $orderModel->loadOrderForCustomer($createdOrderId, $customerId);
                            }
                        }
                    }

                    if ($order && $order['payment_status'] === 'Failed' && !paystack_test_configuration_is_valid()) {
                        $message = 'Paystack test mode is not configured. Please contact the site administrator.';
                        $messageType = 'error';
                        $order = null;
                    }

                    if ($order && $order['payment_status'] === 'Failed') {
                        $newReference = 'SHOP-' . strtoupper(bin2hex(random_bytes(16)));
                        $orderId = (int) $order['id'];
                        if ($orderModel->restartFailedOrder($orderId, $customerId, $newReference)) {
                            $order = $orderModel->loadOrderForCustomer($orderId, $customerId);
                        } else {
                            $message = 'Unable to restart this payment. Please reload your orders and try again.';
                            $messageType = 'error';
                            $order = null;
                        }
                    }

                    if ($order && $order['payment_status'] === 'Pending' && !empty($order['paystack_authorization_url'])) {
                        $url = $order['paystack_authorization_url'];
                        if (
                            parse_url($url, PHP_URL_SCHEME) === 'https'
                            && parse_url($url, PHP_URL_HOST) === 'checkout.paystack.com'
                        ) {
                            $_SESSION['active_shopping_order_id'] = (int) $order['id'];
                            $_SESSION['active_shopping_checkout_url'] = $url;
                            $this->redirect($url, 303);
                        }
                    }

                    if ($order && $order['payment_status'] === 'Pending' && !$order['paystack_reference']) {
                        $newReference = 'SHOP-' . strtoupper(bin2hex(random_bytes(16)));
                        $orderId = (int) $order['id'];
                        if ($orderModel->assignMissingReference($orderId, $customerId, $newReference)) {
                            $order = $orderModel->loadOrderForCustomer($orderId, $customerId);
                        } else {
                            $message = 'Unable to prepare the order for payment. Please try again.';
                            $messageType = 'error';
                            $order = null;
                        }
                    }

                    if ($order && $order['payment_status'] === 'Pending') {
                        $initialized = $this->initializePaystackOrder($orderModel, $customerModel, $order, $customerId);
                        if ($initialized['url'] !== '') {
                            $_SESSION['active_shopping_order_id'] = (int) $order['id'];
                            $_SESSION['active_shopping_checkout_url'] = $initialized['url'];
                            $this->redirect($initialized['url'], 303);
                        }
                        $message = $initialized['error'];
                        $messageType = 'error';
                    }
                }
            }

            if ($order ?? false) {
                $currentOrder = $orderModel->loadOrderForCustomer((int) $order['id'], $customerId);
            }
        }

        $cartSummary = null;
        if (!$currentOrder) {
            $cartSummary = $this->loadCartSummary($productModel, $_SESSION['cart'] ?? []);
            if ($cartSummary['error'] !== '' && $message === '') {
                $message = $cartSummary['error'];
                $messageType = 'error';
            }
        }

        $swalAlert = $message !== '' ? [
            'icon' => $messageType === 'success' ? 'success' : 'error',
            'title' => $messageType === 'success' ? 'Checkout Update' : 'Checkout Notice',
            'text' => $message,
        ] : null;

        $this->render('shop/checkout', [
            'message' => $message,
            'message_type' => $messageType,
            'current_order' => $currentOrder,
            'cart_summary' => $cartSummary,
            'swal_alert' => $swalAlert,
        ]);
    }

    private function removePaidItemsFromCart(OrderModel $orderModel, $orderId)
    {
        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            return true;
        }
        $items = $orderModel->getOrderItemsSimple($orderId);
        if ($items === null) {
            return false;
        }
        foreach ($items as $item) {
            $pid = (int) $item['product_id'];
            $qty = (int) $item['quantity'];
            if (!isset($_SESSION['cart'][$pid])) {
                continue;
            }
            $remaining = (int) $_SESSION['cart'][$pid] - $qty;
            if ($remaining > 0) {
                $_SESSION['cart'][$pid] = $remaining;
            } else {
                unset($_SESSION['cart'][$pid]);
            }
        }
        return true;
    }

    public function callback()
    {
        $customerId = $this->requireCustomer('login.php');
        $orderModel = new OrderModel($this->conn);

        $reference = isset($_GET['reference']) && is_string($_GET['reference']) ? trim($_GET['reference']) : '';
        $message = 'Payment could not be verified. Your order payment status has not been marked successful.';
        $messageType = 'error';
        $retryOrderId = null;

        if ($customerId && $reference !== '' && strlen($reference) <= 100 && paystack_test_configuration_is_valid()) {
            $order = $orderModel->findByCustomerAndReference($customerId, $reference);
            if ($order && hash_equals($order['paystack_reference'], $reference)) {
                $verification = paystack_api_request('GET', '/transaction/verify/' . rawurlencode($reference));
                $transaction = $verification['body']['data'] ?? null;

                if ($verification['ok'] && is_array($transaction)) {
                    $verifiedRef = $transaction['reference'] ?? '';
                    $verifiedAmt = $transaction['amount'] ?? null;
                    $verifiedCurr = $transaction['currency'] ?? '';
                    $verifiedStatus = $transaction['status'] ?? '';
                    $expectedAmt = paystack_amount_to_pesewas($order['total_amount']);
                    $amtIsInt = is_int($verifiedAmt) || (is_string($verifiedAmt) && ctype_digit($verifiedAmt));
                    $amtMatch = $expectedAmt !== false && $amtIsInt && (int) $verifiedAmt === $expectedAmt;
                    $refMatch = is_string($verifiedRef) && hash_equals($reference, $verifiedRef);
                    $currMatch = is_string($verifiedCurr) && strtoupper($verifiedCurr) === 'GHS';

                    if ($refMatch && $amtMatch && $currMatch) {
                        $orderId = (int) $order['id'];
                        if ($verifiedStatus === 'success') {
                            $channel = isset($transaction['channel']) && is_string($transaction['channel'])
                                ? substr($transaction['channel'], 0, 50)
                                : null;
                            $paidRes = $orderModel->markOrderPaid($orderId, $customerId, $reference, $channel);
                            $currentOrder = $orderModel->getOrderPaymentAndStatus($orderId, $customerId, $reference);

                            if ($currentOrder && $currentOrder['status'] === 'Cancelled') {
                                error_log('Verified Paystack payment requires reconciliation for cancelled order id ' . $orderId);
                                $message = 'Paystack verified a successful transaction, but this order is cancelled. Contact the school office with your transaction reference for payment reconciliation.';
                                $messageType = 'error';
                            } elseif ($paidRes['updated'] && $currentOrder && $currentOrder['payment_status'] === 'Successful') {
                                $cartCleared = true;
                                if ($paidRes['first_confirmation'] || (int) ($_SESSION['active_shopping_order_id'] ?? 0) === $orderId) {
                                    $cartCleared = $this->removePaidItemsFromCart($orderModel, $orderId);
                                    if ($cartCleared && (int) ($_SESSION['active_shopping_order_id'] ?? 0) === $orderId) {
                                        unset($_SESSION['active_shopping_order_id'], $_SESSION['active_shopping_checkout_url']);
                                    }
                                }
                                $message = $cartCleared
                                    ? 'Payment Successful. Paystack verified this order payment.'
                                    : 'Payment Successful, but the cart could not be updated. Please refresh the cart or contact the school office.';
                                $messageType = 'success';
                            }
                        } elseif (in_array($verifiedStatus, ['failed', 'abandoned'], true)) {
                            $failureSaved = $orderModel->markOrderFailed($orderId, $customerId, $reference);
                            if ($failureSaved === null) {
                                $message = 'Paystack did not complete this payment. Your cart is unchanged; contact the school office if needed.';
                            } else {
                                $message = $failureSaved
                                    ? 'Paystack did not complete this payment. Your cart is unchanged; you can retry from My Orders.'
                                    : 'Paystack did not complete this payment, but its status could not be saved. Your cart is unchanged.';
                            }
                            $messageType = 'error';
                            $retryOrderId = $orderId;
                        } else {
                            $message = 'Paystack has not confirmed successful payment. Your cart is unchanged and the order remains Pending.';
                            $retryOrderId = $orderId;
                        }
                    } else {
                        $message = 'The verified transaction details do not match this order. No successful payment has been recorded.';
                    }
                }
            }
        }

        $this->render('shop/order_callback', [
            'message' => $message,
            'message_type' => $messageType,
            'retry_order_id' => $retryOrderId,
            'swal_alert' => [
                'icon' => $messageType === 'success' ? 'success' : 'error',
                'title' => $messageType === 'success' ? 'Payment Verified' : 'Payment Verification',
                'text' => $message,
            ],
        ]);
    }
}
