<?php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/app/controllers/FeeController.php';

$controller = new FeeController($conn);
$controller->callback();
