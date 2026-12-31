<?php

if (session_status() === PHP_SESSION_NONE) {

    $docRoot     = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $projectRoot = str_replace('\\', '/', dirname(__DIR__));
    $basePath    = $docRoot ? str_replace($docRoot, '', $projectRoot) : '';
    $cookiePath  = rtrim($basePath, '/') . '/';

    $rememberMe = isset($_COOKIE['peers_remember'])
        && $_COOKIE['peers_remember'] === '1';

    $lifetime = $rememberMe ? 604800 : 0;

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');

    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path'     => $cookiePath,
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

function peers_base_url(): string
{
    $docRoot     = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $projectRoot = str_replace('\\', '/', dirname(__DIR__));
    $base        = $docRoot ? str_replace($docRoot, '', $projectRoot) : '';
    return rtrim($base, '/');
}

function check_session_timeout(): void
{
    $timeout = 7200;

    if (!isset($_SESSION['user_id'])) {
        return;
    }

    if (
        isset($_SESSION['last_activity']) &&
        (time() - $_SESSION['last_activity']) > $timeout
    ) {
        $_SESSION = [];

        $params = session_get_cookie_params();

        setcookie(session_name(), '', [
            'expires'  => time() - 3600,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax'
        ]);

        setcookie('peers_remember', '', [
            'expires'  => time() - 3600,
            'path'     => $params['path'],
            'httponly' => true,
            'samesite' => 'Lax'
        ]);

        session_destroy();

        header('Location: ' . peers_base_url() . '/index.php?timeout=1#loginEmail');
        exit;
    }

    $_SESSION['last_activity'] = time();
}

function require_role(string $role): void
{
    check_session_timeout();
    if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role'] ?? '') !== strtolower($role)) {
        header('Location: ' . peers_base_url() . '/index.php');
        exit;
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Token CSRF tidak valid.');
    }
}

function rupiah(float|int|string $amount): string
{
    return 'Rp' . number_format((float) $amount, 0, ',', '.');
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'Disetujui', 'Diterima', 'Lunas', 'Aktif', 'Tersedia' => 'badge-success',
        'Selesai', 'Dibayar'                                  => 'badge-info',
        'Menunggu', 'Menunggu Pembayaran', 'Diajukan', 'Diproses', 'Dipesan' => 'badge-warning',
        'Ditolak', 'Dibatalkan', 'Gagal', 'Kedaluwarsa', 'Nonaktif', 'Dikembalikan' => 'badge-danger',
        default => 'badge-secondary',
    };
}
