<?php

require_once __DIR__ . '/BaseController.php';
require_once BASE_PATH . '/app/models/ProductModel.php';
require_once BASE_PATH . '/app/models/CustomerModel.php';
require_once BASE_PATH . '/app/models/OrderModel.php';
require_once BASE_PATH . '/app/models/FeeModel.php';

class AdminController extends BaseController
{
    public function dashboard()
    {
        $this->requireAdmin('../login.php');
        $feeModel = new FeeModel($this->conn);
        $data = $feeModel->getAdminSummaryAndList();

        $data['swal_alert'] = (($_GET['message'] ?? '') === 'verification_required')
            ? [
                'icon' => 'info',
                'title' => 'Paystack Verification Required',
                'text' => 'Payment statuses are updated only after Paystack verifies the transaction.',
            ]
            : null;

        $this->render('admin/dashboard', $data);
    }

    private function removeProductImage($image)
    {
        if (!$image) {
            return;
        }
        $path = BASE_PATH . '/assets/images/' . basename($image);
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function uploadProductImage($file, &$errorMessage)
    {
        if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            $errorMessage = 'Product images must be 2 MB or smaller.';
            return false;
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errorMessage = 'The product image could not be uploaded.';
            return false;
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            $errorMessage = 'Product images must be 2 MB or smaller.';
            return false;
        }

        $mimeTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];

        $imageInfo = @getimagesize($file['tmp_name']);
        $mimeType = null;
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($file['tmp_name']);
        } elseif (is_array($imageInfo) && isset($imageInfo['mime'])) {
            $mimeType = $imageInfo['mime'];
        }

        if (!isset($mimeTypes[$mimeType]) || $imageInfo === false) {
            $errorMessage = 'Only valid JPG, PNG, GIF or WEBP images are allowed.';
            return false;
        }

        $uploadDir = BASE_PATH . '/assets/images';
        if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true)) {
            $errorMessage = 'The product images folder is not available.';
            return false;
        }

        $newFilename = bin2hex(random_bytes(16)) . '.' . $mimeTypes[$mimeType];
        $destination = $uploadDir . '/' . $newFilename;
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            $errorMessage = 'The product image could not be saved. Please check folder permissions.';
            return false;
        }

        @chmod($destination, 0644);
        return $newFilename;
    }

    public function manageProducts()
    {
        $this->requireAdmin('../login.php');
        if (!isset($_SESSION['product_csrf_token'])) {
            $_SESSION['product_csrf_token'] = bin2hex(random_bytes(32));
        }

        $productModel = new ProductModel($this->conn);
        $csrfToken = $_SESSION['product_csrf_token'];
        $categories = ['Books', 'Uniforms', 'Stationery', 'Accessories'];
        $schoolLevels = ['Creche', 'Nursery', 'Kindergarten', 'Primary', 'JHS'];
        $message = '';
        $messageType = '';
        $editProduct = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $submittedToken = $_POST['csrf_token'] ?? '';
            if (!hash_equals($csrfToken, $submittedToken)) {
                $message = 'The form session expired. Please try again.';
                $messageType = 'error';
            } else {
                $action = $_POST['action'] ?? '';
                if ($action === 'delete') {
                    $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
                    if (!$productId) {
                        $message = 'Invalid product selected.';
                        $messageType = 'error';
                    } elseif ($productModel->countLinkedOrderItems($productId) > 0) {
                        $message = 'This product cannot be deleted because it is linked to existing orders.';
                        $messageType = 'error';
                    } else {
                        $product = $productModel->findById($productId);
                        if (!$product) {
                            $message = 'Product not found.';
                            $messageType = 'error';
                        } elseif ($productModel->delete($productId)) {
                            $this->removeProductImage($product['image']);
                            $message = 'Product deleted successfully.';
                            $messageType = 'success';
                        } else {
                            $message = 'Unable to delete the product.';
                            $messageType = 'error';
                        }
                    }
                } elseif ($action === 'add' || $action === 'update') {
                    $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
                    $name = trim($_POST['name'] ?? '');
                    $description = trim($_POST['description'] ?? '');
                    $category = $_POST['category'] ?? '';
                    $schoolLevel = $_POST['school_level'] ?? '';
                    $priceInput = trim($_POST['price'] ?? '');
                    $price = is_numeric($priceInput) ? (float) $priceInput : -1;
                    $validationError = '';

                    if ($action === 'update' && !$productId) {
                        $validationError = 'Invalid product selected.';
                    } elseif ($name === '' || strlen($name) > 150) {
                        $validationError = 'Product names must contain 1 to 150 characters.';
                    } elseif (!in_array($category, $categories, true)) {
                        $validationError = 'Please select a valid category.';
                    } elseif (!in_array($schoolLevel, $schoolLevels, true)) {
                        $validationError = 'Please select a valid school level.';
                    } elseif (!is_numeric($priceInput) || !is_finite($price) || $price < 0) {
                        $validationError = 'Please enter a valid non-negative price.';
                    }

                    $newImage = null;
                    if ($validationError === '') {
                        $newImage = $this->uploadProductImage($_FILES['image'] ?? null, $validationError);
                        if ($newImage === false) {
                            $validationError = $validationError ?: 'Invalid product image.';
                        } elseif ($action === 'add' && $newImage === null) {
                            $validationError = 'Please select a product image.';
                        }
                    }

                    if ($validationError !== '') {
                        if ($newImage) {
                            $this->removeProductImage($newImage);
                        }
                        $message = $validationError;
                        $messageType = 'error';
                    } elseif ($action === 'add') {
                        if ($productModel->create($name, $description, $category, $schoolLevel, $price, $newImage)) {
                            $message = 'Product added successfully.';
                            $messageType = 'success';
                        } else {
                            $this->removeProductImage($newImage);
                            $message = 'Unable to add the product.';
                            $messageType = 'error';
                        }
                    } else {
                        $existing = $productModel->findById($productId);
                        if (!$existing) {
                            if ($newImage) {
                                $this->removeProductImage($newImage);
                            }
                            $message = 'Product not found.';
                            $messageType = 'error';
                        } else {
                            $image = $newImage ?: $existing['image'];
                            if ($productModel->update($productId, $name, $description, $category, $schoolLevel, $price, $image)) {
                                if ($newImage && $existing['image'] !== $newImage) {
                                    $this->removeProductImage($existing['image']);
                                }
                                $message = 'Product updated successfully.';
                                $messageType = 'success';
                            } else {
                                if ($newImage) {
                                    $this->removeProductImage($newImage);
                                }
                                $message = 'Unable to update the product.';
                                $messageType = 'error';
                            }
                        }
                    }
                } else {
                    $message = 'Invalid product action.';
                    $messageType = 'error';
                }
            }
        }

        if ($message === '' && isset($_SESSION['product_flash']) && is_array($_SESSION['product_flash'])) {
            $message = (string) ($_SESSION['product_flash']['message'] ?? '');
            $messageType = (string) ($_SESSION['product_flash']['type'] ?? '');
            unset($_SESSION['product_flash']);
        } elseif ($message !== '' && $messageType === 'success') {
            $_SESSION['product_flash'] = ['message' => $message, 'type' => $messageType];
            $this->redirect('manage_products.php', 303);
        }

        if (isset($_GET['edit'])) {
            $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
            if ($editId) {
                $editProduct = $productModel->findById($editId);
            }
        }

        $products = $productModel->getAllForAdmin();
        $swalAlert = $message !== '' ? [
            'icon' => $messageType === 'success' ? 'success' : 'error',
            'title' => $messageType === 'success' ? 'Catalogue Updated' : 'Product Error',
            'text' => $message,
        ] : null;

        $this->render('admin/manage_products', [
            'csrf_token' => $csrfToken,
            'categories' => $categories,
            'school_levels' => $schoolLevels,
            'message' => $message,
            'message_type' => $messageType,
            'edit_product' => $editProduct,
            'products' => $products,
            'swal_alert' => $swalAlert,
        ]);
    }

    private function requestString($value)
    {
        return is_string($value) ? trim($value) : '';
    }

    public function customersOrders()
    {
        $this->requireAdmin('../login.php');
        $allowedStatuses = ['Pending', 'Processing', 'Completed', 'Cancelled'];
        $activeTab = $this->requestString($_GET['tab'] ?? 'customers');
        if (!in_array($activeTab, ['customers', 'orders'], true)) {
            $activeTab = 'customers';
        }

        if (!isset($_SESSION['order_csrf_token']) || !is_string($_SESSION['order_csrf_token'])) {
            $_SESSION['order_csrf_token'] = bin2hex(random_bytes(32));
        }
        $csrfToken = $_SESSION['order_csrf_token'];
        $message = '';
        $messageType = '';

        $customerModel = new CustomerModel($this->conn);
        $orderModel = new OrderModel($this->conn);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $submittedToken = is_string($_POST['csrf_token'] ?? '') ? $_POST['csrf_token'] : '';
            $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
            $status = $this->requestString($_POST['status'] ?? '');

            if (!hash_equals($csrfToken, $submittedToken)) {
                $message = 'The form session expired. Please try again.';
                $messageType = 'error';
            } elseif (!$orderId) {
                $message = 'Invalid order selected.';
                $messageType = 'error';
            } elseif (!in_array($status, $allowedStatuses, true)) {
                $message = 'Invalid order status.';
                $messageType = 'error';
            } elseif ($orderModel->updateStatus($orderId, $status)) {
                $message = 'Order status updated successfully.';
                $messageType = 'success';
            } else {
                $message = 'Unable to update the order status.';
                $messageType = 'error';
            }
            $activeTab = 'orders';
        }

        $customerSearch = $this->requestString($_GET['customer_search'] ?? ($activeTab === 'customers' ? ($_GET['search'] ?? '') : ''));
        $orderSearch = $this->requestString($_GET['order_search'] ?? ($activeTab === 'orders' ? ($_GET['search'] ?? '') : ''));
        $statusFilter = $this->requestString($_GET['status'] ?? '');
        $dateFilter = $this->requestString($_GET['date'] ?? '');

        if (!in_array($statusFilter, $allowedStatuses, true)) {
            $statusFilter = '';
        }
        if ($dateFilter !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
            $dateFilter = '';
        }

        $customerViewId = filter_var($_GET['customer_id'] ?? ($activeTab === 'customers' ? ($_GET['view'] ?? null) : null), FILTER_VALIDATE_INT);
        $orderViewId = filter_var($_GET['order_id'] ?? ($activeTab === 'orders' ? ($_GET['view'] ?? null) : null), FILTER_VALIDATE_INT);

        $customerDetail = null;
        $customerHistory = null;
        if ($customerViewId) {
            $customerDetail = $customerModel->getCustomerDetail($customerViewId);
            if ($customerDetail) {
                $customerHistory = $orderModel->getCustomerOrderHistoryForAdmin($customerViewId);
            }
        }

        $customers = $customerModel->searchCustomers($customerSearch);
        $orders = $orderModel->searchOrdersForAdmin($orderSearch, $statusFilter, $dateFilter);

        $selectedOrder = null;
        $selectedItems = null;
        if ($orderViewId) {
            $detail = $orderModel->getAdminOrderDetail($orderViewId);
            $selectedOrder = $detail['order'];
            $selectedItems = $detail['items'];
        }

        $swalAlert = $message !== '' ? [
            'icon' => $messageType === 'success' ? 'success' : 'error',
            'title' => $messageType === 'success' ? 'Order Updated' : 'Update Error',
            'text' => $message,
        ] : null;

        $this->render('admin/customers_orders', [
            'allowed_statuses' => $allowedStatuses,
            'active_tab' => $activeTab,
            'csrf_token' => $csrfToken,
            'message' => $message,
            'message_type' => $messageType,
            'customer_search' => $customerSearch,
            'order_search' => $orderSearch,
            'status_filter' => $statusFilter,
            'date_filter' => $dateFilter,
            'customer_detail' => $customerDetail,
            'customer_history' => $customerHistory,
            'customers' => $customers,
            'orders' => $orders,
            'selected_order' => $selectedOrder,
            'selected_items' => $selectedItems,
            'swal_alert' => $swalAlert,
        ]);
    }

    public function salesReports()
    {
        $this->requireAdmin('../login.php');

        $period = $_GET['period'] ?? 'all';
        $customFrom = trim($_GET['from'] ?? '');
        $customTo = trim($_GET['to'] ?? '');
        $validPeriods = ['all', 'today', 'week', 'month', 'custom'];
        if (!in_array($period, $validPeriods, true)) {
            $period = 'all';
        }
        if (
            $period === 'custom'
            && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $customFrom)
                || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $customTo)
                || $customFrom > $customTo)
        ) {
            $customFrom = '';
            $customTo = '';
            $period = 'all';
        } elseif ($period !== 'custom') {
            $customFrom = '';
            $customTo = '';
        }

        $orderModel = new OrderModel($this->conn);
        $analytics = $orderModel->getSalesAnalytics($period, $customFrom, $customTo);

        $this->render('admin/sales_reports', [
            'period' => $period,
            'custom_from' => $customFrom,
            'custom_to' => $customTo,
            'summary' => $analytics['summary'],
            'product_report' => $analytics['product_report'],
            'sales_history' => $analytics['sales_history'],
        ]);
    }

    public function updatePayment()
    {
        $this->requireAdmin('../login.php');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('dashboard.php');
        }
        $this->redirect('dashboard.php?message=verification_required', 303);
    }
}
