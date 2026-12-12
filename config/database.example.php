<?php
/**
 * Copy this file to config/database.php and fill in your local or remote MySQL credentials,
 * or set DB_HOST, DB_USER, DB_PASS, and DB_NAME environment variables.
 */

require_once __DIR__ . '/../includes/security.php';

$server_host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
$server_host = preg_replace('/:\d+$/', '', $server_host);
$is_local = in_array($server_host, ['', 'localhost', '127.0.0.1', '::1'], true);

if ($is_local) {
    $host = getenv('DB_HOST') ?: "localhost";
    $username = getenv('DB_USER') ?: "root";
    $password = getenv('DB_PASS') !== false ? getenv('DB_PASS') : "YOUR_LOCAL_MYSQL_PASSWORD";
    $database = getenv('DB_NAME') ?: "advance_school_db";
} else {
    $host = getenv('DB_HOST') ?: "localhost";
    $username = getenv('DB_USER') ?: "YOUR_REMOTE_MYSQL_USER";
    $password = getenv('DB_PASS') !== false ? getenv('DB_PASS') : "YOUR_REMOTE_MYSQL_PASSWORD";
    $database = getenv('DB_NAME') ?: "YOUR_REMOTE_DATABASE_NAME";
}

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    die("Database service is unavailable. Please try again later.");
}

$conn->set_charset("utf8mb4");

?>
