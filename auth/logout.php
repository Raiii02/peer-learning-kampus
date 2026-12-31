<?php
require_once __DIR__ . '/../config/session.php';

$_SESSION = [];

$params = session_get_cookie_params();

setcookie(session_name(), '', [
    'expires' => time() - 3600,
    'path' => $params['path'],
    'domain' => $params['domain'],
    'secure' => $params['secure'],
    'httponly' => $params['httponly'],
    'samesite' => $params['samesite'] ?? 'Lax'
]);

setcookie('peers_remember', '', [
    'expires' => time() - 3600,
    'path' => '/peer_learning/',
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_destroy();

$_SESSION['flash']['info'] = 'You have been logged out successfully.';
header('Location: ../index.php');
exit;
