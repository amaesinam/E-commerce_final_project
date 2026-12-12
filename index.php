<?php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/app/controllers/HomeController.php';

$controller = new HomeController($conn);
$controller->index();
