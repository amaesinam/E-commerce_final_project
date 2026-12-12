<?php
require_once __DIR__ . '/includes/security.php';

// Remove customer login information and active checkout references
unset(
    $_SESSION['customer_id'],
    $_SESSION['customer_name'],
    $_SESSION['customer_email'],
    $_SESSION['role'],
    $_SESSION['active_shopping_order_id'],
    $_SESSION['active_shopping_checkout_url']
);

// Keep the shopping cart intact
session_regenerate_id(true);

// Return to homepage
header("Location: index.php");
exit();
?>