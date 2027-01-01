<?php
if (!defined('MIDTRANS_SERVER_KEY')) {
    define('MIDTRANS_SERVER_KEY', getenv('MIDTRANS_SERVER_KEY') ?: '');
}

if (!defined('MIDTRANS_CLIENT_KEY')) {
    define('MIDTRANS_CLIENT_KEY', getenv('MIDTRANS_CLIENT_KEY') ?: '');
}

if (!defined('MIDTRANS_IS_PRODUCTION')) {
    $envProd = getenv('MIDTRANS_IS_PRODUCTION');
    define('MIDTRANS_IS_PRODUCTION', $envProd !== false ? filter_var($envProd, FILTER_VALIDATE_BOOLEAN) : false);
}

function midtrans_is_configured(): bool
{
    $serverKey = trim((string) MIDTRANS_SERVER_KEY);
    $clientKey = trim((string) MIDTRANS_CLIENT_KEY);
    return $serverKey !== '' && $clientKey !== ''
        && strpos($serverKey, 'ISI_SERVER_KEY') === false
        && strpos($clientKey, 'ISI_CLIENT_KEY') === false;
}

function midtrans_snap_api_url(): string
{
    return MIDTRANS_IS_PRODUCTION
        ? 'https://app.midtrans.com/snap/v1/transactions'
        : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
}

function midtrans_snap_js_url(): string
{
    return MIDTRANS_IS_PRODUCTION
        ? 'https://app.midtrans.com/snap/snap.js'
        : 'https://app.sandbox.midtrans.com/snap/snap.js';
}

function midtrans_create_snap_transaction(array $payload): array
{
    if (!midtrans_is_configured()) {
        return ['ok' => false, 'error' => 'Midtrans Server Key / Client Key belum diisi di config/midtrans.php atau environment variable.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'Ekstensi PHP cURL belum aktif di server.'];
    }

    $ch = curl_init(midtrans_snap_api_url());
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Basic ' . base64_encode(MIDTRANS_SERVER_KEY . ':'),
        ],
    ]);

    $raw      = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'error' => 'Gagal menghubungi Midtrans: ' . ($curlErr ?: 'unknown error')];
    }

    $data = json_decode($raw, true);
    if ($httpCode >= 200 && $httpCode < 300 && is_array($data) && !empty($data['token'])) {
        return [
            'ok'           => true,
            'token'        => (string) $data['token'],
            'redirect_url' => (string) ($data['redirect_url'] ?? ''),
        ];
    }

    $errMsg = 'Gagal membuat transaksi Midtrans (HTTP ' . $httpCode . ').';
    if (is_array($data) && !empty($data['error_messages']) && is_array($data['error_messages'])) {
        $errMsg = implode(' ', $data['error_messages']);
    }
    return ['ok' => false, 'error' => $errMsg];
}

function midtrans_verify_signature(string $orderId, string $statusCode, string $grossAmount, string $signatureKey): bool
{
    if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signatureKey === '') {
        return false;
    }
    $keys = array_filter([
        trim((string) MIDTRANS_SERVER_KEY),
        trim((string) (getenv('MIDTRANS_SIGNATURE_KEY') ?: '')),
    ]);
    foreach ($keys as $k) {
        $expected = hash('sha512', $orderId . $statusCode . $grossAmount . $k);
        if (hash_equals($expected, $signatureKey)) {
            return true;
        }
    }
    return false;
}

function midtrans_status_api_url(string $orderId): string
{
    $base = MIDTRANS_IS_PRODUCTION
        ? 'https://api.midtrans.com/v2/'
        : 'https://api.sandbox.midtrans.com/v2/';
    return $base . rawurlencode($orderId) . '/status';
}

function midtrans_check_status(string $orderId): array
{
    if (!midtrans_is_configured() || $orderId === '') {
        return ['ok' => false];
    }
    $ch = curl_init(midtrans_status_api_url($orderId));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'Authorization: Basic ' . base64_encode(MIDTRANS_SERVER_KEY . ':'),
        ],
    ]);
    $raw      = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false || $httpCode < 200 || $httpCode >= 300) {
        return ['ok' => false, 'http' => $httpCode];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? ['ok' => true, 'data' => $data] : ['ok' => false];
}
