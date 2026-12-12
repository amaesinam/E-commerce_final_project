<?php

require_once __DIR__ . '/BaseController.php';
require_once BASE_PATH . '/app/models/CustomerModel.php';

class AuthController extends BaseController
{
    public function login()
    {
        $customerModel = new CustomerModel($this->conn);
        $message = '';

        if (!isset($_SESSION['login_csrf_token']) || !is_string($_SESSION['login_csrf_token'])) {
            $_SESSION['login_csrf_token'] = bin2hex(random_bytes(32));
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $submittedToken = $_POST['csrf_token'] ?? null;
            $lockoutUntil = (int) ($_SESSION['login_lockout_until'] ?? 0);

            if ($lockoutUntil > time()) {
                $waitSeconds = $lockoutUntil - time();
                $message = "Too many failed login attempts. Please wait {$waitSeconds} seconds and try again.";
            } elseif (!is_string($submittedToken) || !hash_equals($_SESSION['login_csrf_token'], $submittedToken)) {
                $message = "Your login form expired. Reload the page and try again.";
            } else {
                $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
                $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || $password === '') {
                    $message = "Incorrect email or password.";
                } else {
                    $customer = $customerModel->findByEmail($email);
                    if ($customer === false) {
                        $message = "Login is temporarily unavailable. Please try again.";
                    } elseif ($customer && password_verify($password, $customer['password'])) {
                        if (password_needs_rehash($customer['password'], PASSWORD_DEFAULT)) {
                            $customerModel->updatePassword((int) $customer['id'], password_hash($password, PASSWORD_DEFAULT));
                        }

                        session_regenerate_id(true);
                        unset($_SESSION['login_attempts'], $_SESSION['login_lockout_until'], $_SESSION['login_csrf_token']);

                        $_SESSION['customer_id'] = $customer['id'];
                        $_SESSION['customer_name'] = $customer['full_name'];
                        $_SESSION['customer_email'] = $customer['email'];
                        $_SESSION['role'] = $customer['role'];

                        $this->redirect($customer['role'] === 'admin' ? 'admin/dashboard.php' : 'index.php');
                    } else {
                        $attempts = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
                        $_SESSION['login_attempts'] = $attempts;
                        if ($attempts >= 5) {
                            $_SESSION['login_lockout_until'] = time() + 120;
                            $_SESSION['login_attempts'] = 0;
                            $message = "Too many failed login attempts. Please wait 2 minutes before trying again.";
                        } else {
                            $message = "Incorrect email or password.";
                        }
                    }
                }
            }
        }

        $this->render('auth/login', [
            'message' => $message,
            'swal_alert' => $message !== '' ? ['icon' => 'error', 'title' => 'Login Failed', 'text' => $message] : null,
        ]);
    }

    public function register()
    {
        $customerModel = new CustomerModel($this->conn);
        $message = '';
        $messageType = '';

        if (!isset($_SESSION['register_csrf_token']) || !is_string($_SESSION['register_csrf_token'])) {
            $_SESSION['register_csrf_token'] = bin2hex(random_bytes(32));
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $submittedToken = $_POST['csrf_token'] ?? null;
            $fullName = trim(is_string($_POST['full_name'] ?? null) ? $_POST['full_name'] : '');
            $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
            $phone = trim(is_string($_POST['phone'] ?? null) ? $_POST['phone'] : '');
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

            if (!is_string($submittedToken) || !hash_equals($_SESSION['register_csrf_token'], $submittedToken)) {
                $message = "Your registration form expired. Please reload and try again.";
                $messageType = "error";
            } elseif ($fullName === '' || $email === '' || $phone === '' || $password === '') {
                $message = "Please fill in all fields.";
                $messageType = "error";
            } elseif (strlen($fullName) > 150) {
                $message = "Full name must be 150 characters or fewer.";
                $messageType = "error";
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
                $message = "Please enter a valid email address.";
                $messageType = "error";
            } elseif (!preg_match('/^[0-9+\s().-]{5,20}$/', $phone)) {
                $message = "Please enter a valid phone number.";
                $messageType = "error";
            } elseif (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
                $message = "Password must be at least 8 characters and include at least one letter and one number.";
                $messageType = "error";
            } else {
                $exists = $customerModel->emailExists($email);
                if ($exists === null) {
                    $message = "Registration is temporarily unavailable. Please try again.";
                    $messageType = "error";
                } elseif ($exists) {
                    $message = "This email is already registered.";
                    $messageType = "error";
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    if ($customerModel->createCustomer($fullName, $email, $phone, $hash)) {
                        unset($_SESSION['register_csrf_token']);
                        $_SESSION['register_csrf_token'] = bin2hex(random_bytes(32));
                        $message = "Registration successful! You can now log in.";
                        $messageType = "success";
                    } else {
                        $message = "Registration failed. Please try again.";
                        $messageType = "error";
                    }
                }
            }
        }

        $swalAlert = $message !== '' ? [
            'icon' => $messageType === 'success' ? 'success' : 'error',
            'title' => $messageType === 'success' ? 'Account Created' : 'Registration Error',
            'text' => $message,
            'redirectUrl' => $messageType === 'success' ? 'login.php' : '',
            'redirectLabel' => $messageType === 'success' ? 'Go to Login' : '',
        ] : null;

        $this->render('auth/register', [
            'message' => $message,
            'messageType' => $messageType,
            'swal_alert' => $swalAlert,
        ]);
    }

    public function logout()
    {
        unset(
            $_SESSION['customer_id'],
            $_SESSION['customer_name'],
            $_SESSION['customer_email'],
            $_SESSION['role'],
            $_SESSION['active_shopping_order_id'],
            $_SESSION['active_shopping_checkout_url']
        );
        session_regenerate_id(true);
        $this->redirect('index.php');
    }
}
