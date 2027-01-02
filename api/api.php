<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';

function outputJson(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['user_id'])) {
    outputJson(['ok' => false, 'message' => 'Sesi login tidak ditemukan.'], 401);
}

$userId  = (int) $_SESSION['user_id'];
$timeout = 7200;

if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > $timeout) {
    $_SESSION = [];
    session_destroy();
    outputJson(['ok' => false, 'message' => 'Sesi login sudah berakhir.'], 401);
}

$_SESSION['last_activity'] = time();

$st = $conn->prepare("SELECT role, status_akun FROM Users WHERE id_user = ? LIMIT 1");
$st->execute([$userId]);
$user = $st->get_result()->fetch_assoc();

if (!$user || $user['status_akun'] !== 'Aktif') {
    outputJson(['ok' => false, 'message' => 'Akun tidak aktif atau tidak ditemukan.'], 401);
}

$role   = $user['role'];
$action = $_REQUEST['action'] ?? '';

try {
    // AJAX: Tandai semua notifikasi dibaca tanpa refresh
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'mark_all_read') {
        $st = $conn->prepare("UPDATE Notifikasi SET sudah_dibaca = 1 WHERE id_user = ?");
        $st->execute([$userId]);
        outputJson(['ok' => true, 'unread' => 0]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete_all') {
        $st = $conn->prepare("DELETE FROM Notifikasi WHERE id_user = ?");
        $st->execute([$userId]);
        outputJson(['ok' => true, 'unread' => 0]);
    }

    // AJAX: Tandai satu notifikasi dibaca tanpa refresh
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'mark_read') {
        $nid = (int) ($_POST['id_notifikasi'] ?? 0);
        if ($nid > 0) {
            $st = $conn->prepare("UPDATE Notifikasi SET sudah_dibaca = 1 WHERE id_notifikasi = ? AND id_user = ?");
            $st->execute([$nid, $userId]);
        }
        $unread = (int) $conn->query("SELECT COUNT(*) FROM Notifikasi WHERE id_user = $userId AND sudah_dibaca = 0")->fetch_row()[0];
        outputJson(['ok' => true, 'unread' => $unread]);
    }

    // Polling GET: Data realtime notifikasi + badge sidebar + waktu server WIB
    $items = $conn->query("
        SELECT id_notifikasi, id_sesi, judul, pesan, sudah_dibaca, created_at
        FROM Notifikasi
        WHERE id_user = $userId
        ORDER BY created_at DESC
        LIMIT 5
    ")->fetch_all(MYSQLI_ASSOC);

    foreach ($items as &$item) {
        $item['created_ts'] = strtotime($item['created_at']);
    }
    unset($item);

    $notifications = [
        'unread' => (int) $conn->query("SELECT COUNT(*) FROM Notifikasi WHERE id_user = $userId AND sudah_dibaca = 0")->fetch_row()[0],
        'items'  => $items,
    ];

    $data = [
        'ok'            => true,
        'role'          => $role,
        'server_time'   => date('Y-m-d H:i:s'),
        'server_ts'     => time(),
        'notifications' => $notifications,
    ];

    if ($role === 'Mahasiswa') {
        $incoming = (int) $conn->query("
            SELECT COUNT(*) FROM Sesi_Tutoring s
            JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
            JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
            WHERE t.id_user = $userId AND s.status IN ('Menunggu','Menunggu Pembayaran','Dibayar') AND TIMESTAMP(j.tanggal, j.jam_mulai) >= NOW()
        ")->fetch_row()[0];

        $data['tutoring'] = [
            'active'   => (int) $conn->query("SELECT COUNT(*) FROM Sesi_Tutoring WHERE id_peserta = $userId AND status IN ('Menunggu','Menunggu Pembayaran','Dibayar','Diterima')")->fetch_row()[0],
            'incoming' => $incoming,
        ];
        $data['payments'] = [
            'waiting' => (int) $conn->query("SELECT COUNT(*) FROM Pembayaran p JOIN Sesi_Tutoring s ON p.id_sesi = s.id_sesi WHERE s.id_peserta = $userId AND p.status = 'Menunggu'")->fetch_row()[0],
        ];
        $data['balance'] = [
            'amount' => (float) $conn->query("SELECT COALESCE(SUM(jumlah), 0) FROM Mutasi_Saldo WHERE id_user = $userId")->fetch_row()[0],
        ];
        $data['withdrawals_sig'] = (string) $conn->query("
            SELECT COALESCE(GROUP_CONCAT(CONCAT(id_penarikan, ':', status, ':', COALESCE(referensi_transfer, '')) ORDER BY id_penarikan DESC), '')
            FROM Penarikan WHERE id_user = $userId
        ")->fetch_row()[0];
        $data['payments_sig'] = (string) $conn->query("
            SELECT COALESCE(GROUP_CONCAT(CONCAT(p.id_pembayaran, ':', p.status, ':', s.status) ORDER BY p.id_pembayaran DESC), '')
            FROM Pembayaran p
            JOIN Sesi_Tutoring s ON s.id_sesi = p.id_sesi
            WHERE s.id_peserta = $userId
        ")->fetch_row()[0];
    } elseif ($role === 'Admin') {
        $data['admin'] = [
            'pending_materials'   => (int) $conn->query("SELECT COUNT(*) FROM Materi WHERE status = 'Menunggu'")->fetch_row()[0],
            'pending_tutors'      => (int) $conn->query("SELECT COUNT(*) FROM Tutor_Mata_Kuliah WHERE status_verifikasi = 'Menunggu'")->fetch_row()[0],
            'pending_withdrawals' => (int) $conn->query("SELECT COUNT(*) FROM Penarikan WHERE status IN ('Diajukan','Diproses')")->fetch_row()[0],
            'withdrawals_sig'     => (string) $conn->query("
                SELECT COALESCE(GROUP_CONCAT(CONCAT(id_penarikan, ':', status) ORDER BY id_penarikan DESC), '')
                FROM Penarikan
            ")->fetch_row()[0],
        ];
    }

    outputJson($data);
} catch (Throwable $e) {
    error_log('Realtime API error: ' . $e->getMessage());
    outputJson(['ok' => false, 'message' => 'Gagal mengambil data terbaru.'], 500);
}
