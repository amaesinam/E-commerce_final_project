<?php
/**
 * Copy this file to config/paystack.php and set your Paystack test keys,
 * or configure PAYSTACK_PUBLIC_KEY and PAYSTACK_SECRET_KEY environment variables.
 */

define('PAYSTACK_API_BASE', 'https://api.paystack.co');
define('PAYSTACK_PUBLIC_KEY', getenv('PAYSTACK_PUBLIC_KEY') ?: 'pk_test_your_public_key_here');
define('PAYSTACK_SECRET_KEY', getenv('PAYSTACK_SECRET_KEY') ?: 'sk_test_your_secret_key_here');

function paystack_base_url()
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host === '') {
        return 'http://localhost/advance_school_store';
    }

    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
    $scheme = $is_https ? 'https' : 'http';

    $script_name = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $dir = rtrim(dirname($script_name), '/');
    if (substr($dir, -6) === '/admin') {
        $dir = substr($dir, 0, -6);
    }

    return $scheme . '://' . $host . ($dir === '' || $dir === '.' ? '' : $dir);
}

define(
    'PAYSTACK_CALLBACK_URL',
    getenv('PAYSTACK_CALLBACK_URL') ?: paystack_base_url() . '/school_fee_callback.php'
);
define(
    'PAYSTACK_ORDER_CALLBACK_URL',
    getenv('PAYSTACK_ORDER_CALLBACK_URL') ?: paystack_base_url() . '/order_callback.php'
);

function paystack_test_configuration_is_valid()
{
    return strpos(PAYSTACK_PUBLIC_KEY, 'pk_test_') === 0
        && strpos(PAYSTACK_SECRET_KEY, 'sk_test_') === 0
        && filter_var(PAYSTACK_CALLBACK_URL, FILTER_VALIDATE_URL) !== false
        && filter_var(PAYSTACK_ORDER_CALLBACK_URL, FILTER_VALIDATE_URL) !== false;
}

function paystack_amount_to_pesewas($amount)
{
    $amount = (string) $amount;
    if (!preg_match('/^(\d{1,8})(?:\.(\d{1,2}))?$/D', $amount, $parts)) {
        return false;
    }

    $whole = (int) $parts[1];
    $fraction = isset($parts[2]) ? (int) str_pad($parts[2], 2, '0') : 0;
    $pesewas = ($whole * 100) + $fraction;

    return $pesewas > 0 ? $pesewas : false;
}

function paystack_api_request($method, $endpoint, $payload = null)
{
    if (!paystack_test_configuration_is_valid()) {
        return ['ok' => false, 'error' => 'Paystack test configuration is missing or invalid.'];
    }

    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'PHP cURL is not enabled.'];
    }

    $curl = curl_init(PAYSTACK_API_BASE . $endpoint);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . PAYSTACK_SECRET_KEY,
            'Content-Type: application/json',
            'Accept: application/json',
        ],
    ];

    if ($method === 'POST') {
        $json_payload = json_encode($payload);
        if ($json_payload === false) {
            curl_close($curl);
            return ['ok' => false, 'error' => 'Unable to prepare the Paystack request.'];
        }

        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $json_payload;
    }

    curl_setopt_array($curl, $options);
    $response = curl_exec($curl);
    $http_status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($curl);
    curl_close($curl);

    if ($response === false) {
        return [
            'ok' => false,
            'error' => $curl_error !== '' ? 'Paystack could not be reached.' : 'Paystack request failed.',
        ];
    }

    $body = json_decode($response, true);
    if (!is_array($body)) {
        return ['ok' => false, 'error' => 'Paystack returned an invalid response.'];
    }

    $ok = $http_status >= 200
        && $http_status < 300
        && isset($body['status'])
        && $body['status'] === true;

    return [
        'ok' => $ok,
        'error' => $ok ? '' : 'Paystack did not accept the request.',
        'body' => $body,
    ];
}
