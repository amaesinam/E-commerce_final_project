<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 * Shared Declaration: Shared Includes & Security Layer (includes/security.php, header.php, admin_header.php, footer.php, cart_helpers.php)
 *
 * AI-assisted sections:
 * - Central session cookie hardening (HttpOnly, SameSite=Lax, strict mode) and defensive HTTP headers.
 * - Shared responsive header/footer partials and SweetAlert2 alert flash integration.
 *
 * Independently developed:
 * - Navigation structure, Camied Behills International School branding, and official school logo assets.
 * - Cart session structure and role-based menu rules for parents and administrators.
 */
if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

if (!function_exists('store_bootstrap_security')) {
    function store_bootstrap_security()
    {
        static $bootstrapped = false;
        if ($bootstrapped) {
            return;
        }
        $bootstrapped = true;

        @ini_set('display_errors', '0');
        @ini_set('log_errors', '1');

        if (!headers_sent()) {
            header('X-Frame-Options: SAMEORIGIN');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        }

        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
                || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

            @ini_set('session.use_strict_mode', '1');
            @ini_set('session.use_only_cookies', '1');

            if (PHP_VERSION_ID >= 70300) {
                session_set_cookie_params([
                    'lifetime' => 0,
                    'path' => '/',
                    'secure' => $is_https,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            } else {
                session_set_cookie_params(0, '/; samesite=Lax', '', $is_https, true);
            }
            session_start();
        } elseif (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }
}

store_bootstrap_security();
