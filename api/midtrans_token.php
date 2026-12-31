<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/midtrans.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method tidak diizinkan.']);
    exit;
}

if (empty($_SESSION['user_id']) || strtolower($_SESSION['role'] ?? '') !== 'mahasiswa') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Silakan login sebagai mahasiswa terlebih dahulu.']);
    exit;
}

if (!midtrans_is_configured()) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Midtrans belum dikonfigurasi.']);
    exit;
}

$rawBody = file_get_contents('php://input');
$input   = $_POST;
if (empty($input) && $rawBody) {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) $input = $decoded;
}

$csrf = (string) ($input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], $csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Token keamanan (CSRF) tidak valid. Muat ulang halaman lalu coba lagi.']);
    exit;
}

$uid    = (int) $_SESSION['user_id'];
$idSesi = (int) ($input['id_sesi'] ?? 0);
if ($idSesi <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'ID sesi tidak valid.']);
    exit;
}

$st = $conn->prepare("
    SELECT s.id_sesi, s.topik, s.tarif_saat_booking, s.status,
           m.nama_mk, p.nama AS nama_peserta, p.email AS email_peserta
    FROM Sesi_Tutoring s
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users p ON p.id_user = s.id_peserta
    WHERE s.id_sesi = ? AND s.id_peserta = ?
    LIMIT 1
");
$st->execute([$idSesi, $uid]);
$sesi = $st->get_result()->fetch_assoc();

if (!$sesi) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Sesi tidak ditemukan.']);
    exit;
}

if ($sesi['status'] !== 'Menunggu Pembayaran') {
    http_response_code(409);
    echo json_encode(['ok' => false, 'error' => 'Sesi ini sudah tidak menunggu pembayaran (status: ' . $sesi['status'] . ').']);
    exit;
}

$grossAmount = (int) round((float) $sesi['tarif_saat_booking']);
if ($grossAmount <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Nominal sesi Rp0 tidak memerlukan pembayaran Midtrans.']);
    exit;
}

$hasSnapCol = false;
$colCheck = $conn->query("SHOW COLUMNS FROM Pembayaran LIKE 'snap_token'");
if ($colCheck && $colCheck->num_rows > 0) $hasSnapCol = true;

// 1. Kalau sudah punya transaksi Menunggu yang BELUM expired, PAKAI ULANG (jangan bikin 2x)
if ($hasSnapCol) {
    $cekAktif = $conn->prepare("
        SELECT id_pembayaran, order_id, snap_token, waktu_kedaluwarsa
        FROM Pembayaran
        WHERE id_sesi = ? AND status = 'Menunggu' AND gateway = 'Midtrans'
          AND snap_token IS NOT NULL AND snap_token <> ''
          AND waktu_kedaluwarsa > NOW()
        ORDER BY waktu_dibuat DESC
        LIMIT 1
    ");
    $cekAktif->execute([$idSesi]);
    $aktif = $cekAktif->get_result()->fetch_assoc();
    if ($aktif) {
        echo json_encode([
            'ok'                => true,
            'reused'            => true,
            'order_id'          => $aktif['order_id'],
            'snap_token'        => $aktif['snap_token'],
            'waktu_kedaluwarsa' => $aktif['waktu_kedaluwarsa'],
            'client_key'        => MIDTRANS_CLIENT_KEY,
        ]);
        exit;
    }
}

// 2. Belum ada / sudah expired -> buat order baru (berlaku 24 jam)
$orderId  = 'PEERS-' . $idSesi . '-' . time() . '-' . strtoupper(bin2hex(random_bytes(2)));
$itemName = mb_substr($sesi['nama_mk'] . ' - ' . $sesi['topik'], 0, 50);

$payload = [
    'transaction_details' => [
        'order_id'     => $orderId,
        'gross_amount' => $grossAmount,
    ],
    'item_details' => [[
        'id'       => 'SESI-' . $idSesi,
        'price'    => $grossAmount,
        'quantity' => 1,
        'name'     => $itemName,
    ]],
    'customer_details' => [
        'first_name' => mb_substr($sesi['nama_peserta'], 0, 50),
        'email'      => $sesi['email_peserta'],
    ],
    'expiry' => [
        'unit'     => 'hours',
        'duration' => 24,
    ],
];

$res = midtrans_create_snap_transaction($payload);
if (!$res['ok']) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => $res['error']]);
    exit;
}

$snapToken = $res['token'];

$conn->begin_transaction();
try {
    $cek = $conn->prepare("SELECT id_pembayaran FROM Pembayaran WHERE id_sesi = ? AND status = 'Menunggu' ORDER BY waktu_dibuat DESC LIMIT 1 FOR UPDATE");
    $cek->execute([$idSesi]);
    $pay = $cek->get_result()->fetch_assoc();

    if ($pay) {
        if ($hasSnapCol) {
            $conn->prepare("
                UPDATE Pembayaran
                SET order_id = ?, gateway = 'Midtrans', snap_token = ?, jumlah = ?, jumlah_tutor = ?, waktu_dibuat = NOW(), waktu_kedaluwarsa = DATE_ADD(NOW(), INTERVAL 24 HOUR)
                WHERE id_pembayaran = ?
            ")->execute([$orderId, $snapToken, $grossAmount, $grossAmount, (int) $pay['id_pembayaran']]);
        } else {
            $conn->prepare("
                UPDATE Pembayaran
                SET order_id = ?, gateway = 'Midtrans', jumlah = ?, jumlah_tutor = ?, waktu_dibuat = NOW(), waktu_kedaluwarsa = DATE_ADD(NOW(), INTERVAL 24 HOUR)
                WHERE id_pembayaran = ?
            ")->execute([$orderId, $grossAmount, $grossAmount, (int) $pay['id_pembayaran']]);
        }
    } else {
        if ($hasSnapCol) {
            $conn->prepare("
                INSERT INTO Pembayaran (id_sesi, order_id, gateway, snap_token, jumlah, persentase_komisi, jumlah_komisi, jumlah_tutor, metode, status, waktu_kedaluwarsa)
                VALUES (?, ?, 'Midtrans', ?, ?, 0.00, 0.00, ?, 'Midtrans Snap', 'Menunggu', DATE_ADD(NOW(), INTERVAL 24 HOUR))
            ")->execute([$idSesi, $orderId, $snapToken, $grossAmount, $grossAmount]);
        } else {
            $conn->prepare("
                INSERT INTO Pembayaran (id_sesi, order_id, gateway, jumlah, persentase_komisi, jumlah_komisi, jumlah_tutor, metode, status, waktu_kedaluwarsa)
                VALUES (?, ?, 'Midtrans', ?, 0.00, 0.00, ?, 'Midtrans Snap', 'Menunggu', DATE_ADD(NOW(), INTERVAL 24 HOUR))
            ")->execute([$idSesi, $orderId, $grossAmount, $grossAmount]);
        }
    }

    $expRow = $conn->prepare("SELECT waktu_kedaluwarsa FROM Pembayaran WHERE order_id = ? LIMIT 1");
    $expRow->execute([$orderId]);
    $waktuExpired = $expRow->get_result()->fetch_row()[0] ?? null;

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Gagal menyimpan transaksi pembayaran.']);
    exit;
}

echo json_encode([
    'ok'                => true,
    'reused'            => false,
    'order_id'          => $orderId,
    'snap_token'        => $snapToken,
    'waktu_kedaluwarsa' => $waktuExpired,
    'client_key'        => MIDTRANS_CLIENT_KEY,
]);
