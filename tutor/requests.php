<?php
require_once __DIR__ . '/../config/config.php';
require_role('mahasiswa');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_sesi'])) {
    verify_csrf();
    $idSesi  = (int) $_POST['id_sesi'];
    $aksi    = $_POST['aksi'] ?? '';
    $catatan = trim($_POST['catatan_tutor'] ?? '');

    $st = $conn->prepare("
        SELECT s.*, j.id_jadwal, j.metode
        FROM Sesi_Tutoring s
        JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
        JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
        WHERE s.id_sesi = ? AND t.id_user = ?
        LIMIT 1
    ");
    $st->execute([$idSesi, $uid]);
    $sesi = $st->get_result()->fetch_assoc();

    if ($sesi) {
        if ($aksi === 'terima' && in_array($sesi['status'], ['Menunggu', 'Dibayar'], true)) {
            $isDaring = ($sesi['metode'] === 'Daring');

            if ($isDaring) {
                if ($catatan === '' || !filter_var($catatan, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $catatan)) {
                    $_SESSION['flash']['error'] = 'Untuk sesi Daring, masukkan link Zoom/Google Meet yang valid (diawali https://).';
                    header('Location: requests.php');
                    exit;
                }
                $pesanNotif = 'Tutor menerima sesimu! Link pertemuan: ' . $catatan;
            } else {
                if ($catatan === '') {
                    $_SESSION['flash']['error'] = 'Untuk sesi Tatap Muka, isi ruangan atau titik kumpul terlebih dahulu.';
                    header('Location: requests.php');
                    exit;
                }
                $pesanNotif = 'Tutor menerima sesimu! Lokasi/ruangan: ' . $catatan;
            }

            $conn->prepare("UPDATE Sesi_Tutoring SET status = 'Diterima', catatan_tutor = ? WHERE id_sesi = ?")
                ->execute([$catatan, $idSesi]);
            $conn->prepare("INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, 'Sesi tutoring diterima', ?)")
                ->execute([$sesi['id_peserta'], $idSesi, $pesanNotif]);
            $_SESSION['flash']['success'] = 'Permintaan diterima! Detail pertemuan telah dikirim ke peserta.';
        } elseif ($aksi === 'tolak' && $sesi['status'] === 'Menunggu') {
            $conn->begin_transaction();
            try {
                $conn->prepare("UPDATE Sesi_Tutoring SET status = 'Ditolak', catatan_tutor = ? WHERE id_sesi = ?")
                    ->execute([$catatan ?: 'Ditolak oleh tutor', $idSesi]);
                $conn->prepare("UPDATE Jadwal_Tutor SET status_slot = 'Tersedia' WHERE id_jadwal = ?")
                    ->execute([$sesi['id_jadwal']]);
                $conn->prepare("INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, 'Sesi tutoring ditolak', ?)")
                    ->execute([$sesi['id_peserta'], $idSesi, 'Maaf, tutor menolak sesi ini. ' . ($catatan ?: '')]);
                $conn->commit();
                $_SESSION['flash']['success'] = 'Permintaan sesi ditolak & slot dibuka kembali.';
            } catch (Throwable $e) {
                $conn->rollback();
                $_SESSION['flash']['error'] = 'Gagal menolak sesi. Silakan coba lagi.';
            }
        } elseif ($aksi === 'tolak' && $sesi['status'] === 'Dibayar') {
            $_SESSION['flash']['error'] = 'Sesi yang sudah dibayar tidak bisa ditolak langsung.';
        }
    }
    header('Location: requests.php');
    exit;
}

$st = $conn->prepare("
    SELECT s.*, j.tanggal, j.jam_mulai, j.jam_selesai, j.metode, m.nama_mk, p.nama AS peserta, p.email, p.prodi
    FROM Sesi_Tutoring s
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users p ON p.id_user = s.id_peserta
    WHERE t.id_user = ? AND s.status IN ('Menunggu','Menunggu Pembayaran','Dibayar')
    ORDER BY FIELD(s.status,'Dibayar','Menunggu','Menunggu Pembayaran'), s.created_at DESC
");
$st->execute([$uid]);
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Permintaan Masuk - Tutor PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Permintaan Sesi Masuk</h2>
        <p class="text-muted" style="margin-top:0.25rem;">
            Untuk sesi <strong>Daring</strong> masukkan link Zoom/Meet (bisa diedit ulang di <em>Jadwal Mengajar</em> kalau typo). Untuk <strong>Tatap Muka</strong> isi ruangan/lokasi.
        </p>

        <?php if ($rows): ?>
            <div class="card" style="overflow-x:auto; margin-top:1.25rem;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Peserta</th>
                            <th>Mata Kuliah &amp; Topik</th>
                            <th>Jadwal</th>
                            <th>Tarif</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php $isDaring = ($r['metode'] === 'Daring'); ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($r['peserta']) ?></strong><br>
                                    <small class="text-muted"><?= htmlspecialchars($r['prodi']) ?></small><br>
                                    <a href="mailto:<?= htmlspecialchars($r['email']) ?>" style="font-size:0.8rem;">📧 Email</a>
                                </td>
                                <td><strong><?= htmlspecialchars($r['nama_mk']) ?></strong><br><small><?= htmlspecialchars($r['topik']) ?></small></td>
                                <td><?= date('d M Y', strtotime($r['tanggal'])) ?>, <?= substr($r['jam_mulai'], 0, 5) ?>–<?= substr($r['jam_selesai'], 0, 5) ?><br><small class="text-muted"><?= htmlspecialchars($r['metode']) ?></small></td>
                                <td><?= $r['tarif_saat_booking'] > 0 ? rupiah($r['tarif_saat_booking']) : 'Gratis' ?></td>
                                <td><span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span></td>
                                <td>
                                    <?php if ($r['status'] === 'Menunggu Pembayaran'): ?>
                                        <span class="text-muted" style="font-size:0.85rem;">Menunggu peserta menyelesaikan pembayaran.</span>
                                    <?php else: ?>
                                        <form method="POST" style="display:flex; flex-direction:column; gap:0.4rem; min-width:230px;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                            <input type="hidden" name="id_sesi" value="<?= (int) $r['id_sesi'] ?>">
                                            <input
                                                type="text"
                                                name="catatan_tutor"
                                                class="form-control"
                                                placeholder="<?= $isDaring ? 'https://meet.google.com/...' : 'Ruangan / lokasi (cth: Perpus Lt.2)' ?>">
                                            <div style="display:flex; gap:0.35rem; flex-wrap:wrap;">
                                                <button name="aksi" value="terima" class="btn btn-success btn-sm">Terima</button>
                                                <?php if ($r['status'] === 'Menunggu'): ?>
                                                    <button name="aksi" value="tolak" class="btn btn-danger btn-sm">Tolak</button>
                                                <?php endif; ?>
                                            </div>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="card" style="text-align:center; padding:3rem 1.5rem; margin-top:1.25rem;">
                <div style="font-size:2.75rem; line-height:1; margin-bottom:0.75rem;">📥</div>
                <h3 style="margin:0 0 0.4rem;">Belum Ada Permintaan Masuk</h3>
                <p class="text-muted" style="max-width:420px; margin:0 auto;">
                    Permintaan tutoring baru dari mahasiswa akan otomatis muncul di sini.
                </p>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>