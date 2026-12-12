<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 * Shared Declaration: MVC Controllers Layer (app/controllers/*.php)
 *
 * AI-assisted sections:
 * - Controller refactoring separating HTTP request validation, CSRF/auth checks, and view rendering.
 * - Live AJAX cart synchronization and Paystack callback verification coordination.
 *
 * Independently developed:
 * - Application workflow design across storefront, shopping cart, Paystack checkout, school fees, and admin portal.
 * - Role permissions, input rules, and business logic integration.
 */

class BaseController
{
    /** @var mysqli */
    protected $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    protected function render($viewPath, array $data = [])
    {
        extract($data, EXTR_SKIP);
        require BASE_PATH . '/app/views/' . $viewPath . '.php';
    }

    protected function redirect($url, $statusCode = 302)
    {
        header('Location: ' . $url, true, $statusCode);
        exit();
    }

    protected function requireLoggedIn($loginUrl = 'login.php')
    {
        if (!isset($_SESSION['customer_id'])) {
            $this->redirect($loginUrl);
        }
        $customerId = filter_var($_SESSION['customer_id'], FILTER_VALIDATE_INT);
        if (!$customerId) {
            $this->redirect($loginUrl);
        }
        return (int) $customerId;
    }

    protected function requireCustomer($loginUrl = 'login.php')
    {
        if (!isset($_SESSION['customer_id']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin')) {
            $this->redirect($loginUrl);
        }
        $customerId = filter_var($_SESSION['customer_id'], FILTER_VALIDATE_INT);
        if (!$customerId) {
            $this->redirect($loginUrl);
        }
        return (int) $customerId;
    }

    protected function requireAdmin($loginUrl = '../login.php')
    {
        if (!isset($_SESSION['customer_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
            $this->redirect($loginUrl);
        }
        return (int) $_SESSION['customer_id'];
    }
}
