<?php

require_once __DIR__ . '/security.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if (!isset($_SESSION['cart_csrf_token']) || !is_string($_SESSION['cart_csrf_token'])) {
    $_SESSION['cart_csrf_token'] = bin2hex(random_bytes(32));
}

function store_cart_total_quantity()
{
    $total = 0;
    foreach ($_SESSION['cart'] ?? [] as $quantity) {
        $validated_quantity = filter_var($quantity, FILTER_VALIDATE_INT);
        if ($validated_quantity && $validated_quantity > 0) {
            $total += $validated_quantity;
        }
    }

    return $total;
}

function store_cart_csrf_is_valid($token)
{
    return is_string($token)
        && isset($_SESSION['cart_csrf_token'])
        && is_string($_SESSION['cart_csrf_token'])
        && hash_equals($_SESSION['cart_csrf_token'], $token);
}
