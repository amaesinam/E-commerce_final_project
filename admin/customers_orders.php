<?php
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../config/database.php';
require_once BASE_PATH . '/app/controllers/AdminController.php';

$controller = new AdminController($conn);
$controller->customersOrders();
