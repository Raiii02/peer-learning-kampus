<?php
date_default_timezone_set('Asia/Jakarta');

$host = getenv('MYSQLHOST')     ?: 'shuttle.proxy.rlwy.net';
$user = getenv('MYSQLUSER')     ?: 'root';
$pass = getenv('MYSQLPASSWORD') ?: 'qsAVunEHoemhwlRureHezVeNXwlMrOph';
$db   = getenv('MYSQLDATABASE') ?: 'peer_learning';
$port = (int) (getenv('MYSQLPORT') ?: 29749);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$conn = mysqli_connect($host, $user, $pass, $db, $port);
mysqli_set_charset($conn, 'utf8mb4');
mysqli_query($conn, "SET time_zone = '+07:00'");

if (!$conn) {
    die('Connection failed: ' . mysqli_connect_error());
}

require_once __DIR__ . '/session.php';
