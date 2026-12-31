<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';

// Sudah login? Langsung arahkan ke dashboard masing-masing.
if (isset($_SESSION['user_id'])) {
    $role = strtolower($_SESSION['role'] ?? '');
    header('Location: ' . ($role === 'admin' ? '../admin/dashboard.php' : '../mahasiswa/dashboard.php'));
    exit;
}

// Akses langsung tanpa POST -> balik ke landing page.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['submit'])) {
    header('Location: ../index.php#loginEmail');
    exit;
}

$email = trim($_POST['email'] ?? '');
$pass  = $_POST['password'] ?? '';

if ($email === '' || $pass === '') {
    $_SESSION['flash']['login_error'] = 'Email dan password wajib diisi!';
    $_SESSION['flash']['login_email'] = $email;
    header('Location: ../index.php#loginEmail');
    exit;
}

$stmt = mysqli_prepare($conn, "SELECT * FROM Users WHERE email = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 's', $email);
mysqli_stmt_execute($stmt);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

$cocok = false;

if ($row) {
    if (password_verify($pass, $row['password'])) {
        $cocok = true;
    } elseif (
        password_get_info($row['password'])['algo'] === null &&
        hash_equals($row['password'], $pass)
    ) {
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $up   = mysqli_prepare($conn, "UPDATE Users SET password = ? WHERE id_user = ?");
        mysqli_stmt_bind_param($up, 'si', $hash, $row['id_user']);
        mysqli_stmt_execute($up);
        mysqli_stmt_close($up);
        $cocok = true;
    }
}

if (!$cocok) {
    $_SESSION['flash']['login_error'] = 'Email atau password salah!';
    $_SESSION['flash']['login_email'] = $email;
    header('Location: ../index.php#loginEmail');
    exit;
}

if ($row['status_akun'] !== 'Aktif') {
    $_SESSION['flash']['login_error'] = 'Akun kamu nonaktif, hubungi admin.';
    $_SESSION['flash']['login_email'] = $email;
    header('Location: ../index.php#loginEmail');
    exit;
}

session_regenerate_id(true);
$_SESSION['user_id']       = $row['id_user'];
$_SESSION['last_activity'] = time();

if ($row['role'] === 'Admin') {
    $_SESSION['admin_name']  = $row['nama'];
    $_SESSION['admin_email'] = $row['email'];
    $_SESSION['admin_id']    = $row['id_user'];
    $_SESSION['role']        = 'admin';
} else {
    $_SESSION['user_name']  = $row['nama'];
    $_SESSION['user_email'] = $row['email'];
    $_SESSION['role']       = 'mahasiswa';
}

$cookiePath = rtrim(peers_base_url(), '/') . '/';
$isHttps    = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

if (isset($_POST['remember_me'])) {
    setcookie('peers_remember', '1', [
        'expires'  => time() + (7 * 24 * 60 * 60),
        'path'     => $cookiePath,
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
} else {
    setcookie('peers_remember', '', [
        'expires'  => time() - 3600,
        'path'     => $cookiePath,
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

header('Location: ' . ($row['role'] === 'Admin' ? '../admin/dashboard.php' : '../mahasiswa/dashboard.php'));
exit;
