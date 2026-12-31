<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';

// Akses langsung tanpa POST -> balik ke form register di landing page.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['submit'])) {
    header('Location: ../index.php#register');
    exit;
}

$daftarProdi = [
    'Teknik Informatika',
    'Sistem Informasi',
    'Teknik Elektro',
    'Teknik Industri',
    'Teknik Mesin',
    'Teknik Sipil',
    'Matematika',
    'Statistika',
    'Manajemen',
    'Akuntansi'
];

$nim      = trim($_POST['nim_nip'] ?? '');
$nama     = trim($_POST['nama'] ?? '');
$email    = trim($_POST['email'] ?? '');
$prodi    = trim($_POST['prodi'] ?? '');
$angkatan = trim($_POST['angkatan'] ?? '');
$pass     = $_POST['password'] ?? '';
$pass2    = $_POST['password_confirm'] ?? '';

$errors = [];

if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
    $errors[] = 'Sesi form kedaluwarsa, coba kirim lagi.';
}
if ($nim === '' || $nama === '' || $email === '' || $prodi === '' || $angkatan === '') {
    $errors[] = 'Semua kolom wajib diisi.';
}
if (strlen($nim) > 30 || strlen($nama) > 100 || strlen($email) > 150 || strlen($prodi) > 100) {
    $errors[] = 'Ada isian yang terlalu panjang.';
}
if ($prodi !== '' && !in_array($prodi, $daftarProdi, true)) {
    $errors[] = 'Program studi tidak valid.';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Format email tidak valid.';
}
if (!ctype_digit($angkatan) || (int) $angkatan < 2000 || (int) $angkatan > (int) date('Y') + 1) {
    $errors[] = 'Angkatan tidak valid.';
}
if (strlen($pass) < 8) {
    $errors[] = 'Password minimal 8 karakter.';
}
if ($pass !== $pass2) {
    $errors[] = 'Konfirmasi password tidak sama.';
}

if (!$errors) {
    $cek = mysqli_prepare($conn, "SELECT 1 FROM Users WHERE email = ? OR nim_nip = ? LIMIT 1");
    mysqli_stmt_bind_param($cek, 'ss', $email, $nim);
    mysqli_stmt_execute($cek);

    if (mysqli_num_rows(mysqli_stmt_get_result($cek)) > 0) {
        $errors[] = 'Email atau NIM sudah terdaftar.';
    } else {
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn, "INSERT INTO Users (nim_nip, nama, email, password, prodi, angkatan) VALUES (?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, 'ssssss', $nim, $nama, $email, $hash, $prodi, $angkatan);
        mysqli_stmt_execute($stmt);

        $_SESSION['flash']['success'] = 'Akun berhasil dibuat! Silakan masuk dengan email & password kamu.';
        header('Location: ../index.php#loginEmail');
        exit;
    }
}

$_SESSION['flash']['register_errors'] = $errors;
$_SESSION['flash']['register_old']    = compact('nim', 'nama', 'email', 'prodi', 'angkatan');
header('Location: ../index.php#register');
exit;
