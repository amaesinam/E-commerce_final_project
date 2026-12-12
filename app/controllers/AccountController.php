<?php

require_once __DIR__ . '/BaseController.php';
require_once BASE_PATH . '/app/models/CustomerModel.php';
require_once BASE_PATH . '/app/models/OrderModel.php';
require_once BASE_PATH . '/app/models/FeeModel.php';

class AccountController extends BaseController
{
    public function profile()
    {
        $customerId = $this->requireLoggedIn('login.php');
        if (!isset($_SESSION['account_csrf_token']) || !is_string($_SESSION['account_csrf_token'])) {
            $_SESSION['account_csrf_token'] = bin2hex(random_bytes(32));
        }

        $customerModel = new CustomerModel($this->conn);
        $customer = $customerModel->findById($customerId);
        if (!$customer) {
            $this->redirect('login.php');
        }

        $isAdminProfile = ($customer['role'] ?? '') === 'admin';
        $message = '';
        $messageType = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $submittedToken = $_POST['csrf_token'] ?? null;
            if (!is_string($submittedToken) || !hash_equals($_SESSION['account_csrf_token'], $submittedToken)) {
                $message = 'Your session expired. Reload the page and try again.';
                $messageType = 'error';
            } elseif (($_POST['action'] ?? '') === 'update_profile') {
                $fullName = trim(is_string($_POST['full_name'] ?? null) ? $_POST['full_name'] : '');
                $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
                $phone = trim(is_string($_POST['phone'] ?? null) ? $_POST['phone'] : '');

                if ($fullName === '' || strlen($fullName) > 255) {
                    $message = 'Enter a valid full name.';
                    $messageType = 'error';
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
                    $message = 'Enter a valid email address.';
                    $messageType = 'error';
                } elseif (!preg_match('/^[0-9+\s().-]{5,30}$/', $phone)) {
                    $message = 'Enter a valid phone number.';
                    $messageType = 'error';
                } else {
                    $inUse = $customerModel->emailExists($email, $customerId);
                    if ($inUse === null) {
                        $message = 'Unable to verify that email address right now.';
                        $messageType = 'error';
                    } elseif ($inUse) {
                        $message = 'That email address is already in use.';
                        $messageType = 'error';
                    } elseif ($customerModel->updateProfile($customerId, $fullName, $email, $phone)) {
                        $customer['full_name'] = $fullName;
                        $customer['email'] = $email;
                        $customer['phone'] = $phone;
                        $_SESSION['customer_name'] = $fullName;
                        $_SESSION['customer_email'] = $email;
                        $message = 'Your account details have been updated.';
                        $messageType = 'success';
                    } else {
                        $message = 'Your account details could not be updated. Please try again.';
                        $messageType = 'error';
                    }
                }
            } elseif (($_POST['action'] ?? '') === 'change_password') {
                $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
                $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
                $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

                if (!password_verify($currentPassword, $customer['password'])) {
                    $message = 'Your current password is incorrect.';
                    $messageType = 'error';
                } elseif (strlen($newPassword) < 8 || !preg_match('/[A-Za-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword)) {
                    $message = 'Your new password must be at least 8 characters and include at least one letter and one number.';
                    $messageType = 'error';
                } elseif ($newPassword !== $confirmPassword) {
                    $message = 'The new password and confirmation do not match.';
                    $messageType = 'error';
                } else {
                    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                    if ($customerModel->updatePassword($customerId, $hash)) {
                        $customer['password'] = $hash;
                        $message = 'Your password has been changed.';
                        $messageType = 'success';
                    } else {
                        $message = 'Your password could not be changed. Please try again.';
                        $messageType = 'error';
                    }
                }
            } else {
                $message = 'Choose a valid account action.';
                $messageType = 'error';
            }
        }

        if ($isAdminProfile) {
            $statOneLabel = 'Products';
            $statOneValue = $customerModel->countAllProducts();
            $statTwoLabel = 'Total Orders';
            $statTwoValue = $customerModel->countAllOrders();
        } else {
            $statOneLabel = 'Orders';
            $statOneValue = $customerModel->countOrdersForCustomer($customerId);
            $statTwoLabel = 'Fee Records';
            $statTwoValue = $customerModel->countFeesForCustomer($customerId);
        }

        $nameParts = preg_split('/\s+/', trim((string) $customer['full_name']));
        $initials = '';
        foreach (array_slice($nameParts, 0, 2) as $part) {
            if ($part !== '') {
                $initials .= strtoupper(substr($part, 0, 1));
            }
        }
        if ($initials === '') {
            $initials = 'A';
        }

        $swalAlert = $message !== '' ? [
            'icon' => $messageType === 'success' ? 'success' : 'error',
            'title' => $messageType === 'success' ? 'Profile Updated' : 'Account Error',
            'text' => $message,
        ] : null;

        $this->render('account/profile', [
            'customer' => $customer,
            'is_admin_profile' => $isAdminProfile,
            'message' => $message,
            'message_type' => $messageType,
            'stat_one_label' => $statOneLabel,
            'stat_one_value' => $statOneValue,
            'stat_two_label' => $statTwoLabel,
            'stat_two_value' => $statTwoValue,
            'initials' => $initials,
            'swal_alert' => $swalAlert,
        ]);
    }

    public function orders()
    {
        $customerId = $this->requireCustomer('login.php');
        $orderModel = new OrderModel($this->conn);
        $ordersResult = $orderModel->getCustomerOrders($customerId);

        $ordersData = [];
        while ($order = $ordersResult->fetch_assoc()) {
            $itemsRes = $orderModel->getOrderItemsDetailed((int) $order['id']);
            $items = [];
            while ($it = $itemsRes->fetch_assoc()) {
                $items[] = $it;
            }
            $order['items'] = $items;
            $ordersData[] = $order;
        }

        $this->render('account/orders', ['orders' => $ordersData]);
    }

    public function feePayments()
    {
        $customerId = $this->requireLoggedIn('login.php');
        $feeModel = new FeeModel($this->conn);
        $result = $feeModel->getCustomerHistory($customerId);

        $this->render('account/fee_payments', ['result' => $result]);
    }
}
