<?php
require_once __DIR__ . '/../config/config.php';
require_role('mahasiswa');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_sesi'])) {
    verify_csrf();
    $idSesi = (int) $_POST['id_sesi'];
    $aksi   = $_POST['aksi'] ?? '';

    $st = $conn->prepare("
        SELECT s.* FROM Sesi_Tutoring s
        JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
        JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
        WHERE s.id_sesi = ? AND t.id_user = ?
    ");
    $st->execute([$idSesi, $uid]);
    $sesi = $st->get_result()->fetch_assoc();

    if ($sesi && $aksi === 'selesai' && $sesi['status'] === 'Diterima') {
        $catatan = trim($_POST['catatan_tutor'] ?? '');
        $conn->prepare("UPDATE Sesi_Tutoring SET status = 'Selesai', catatan_tutor = ? WHERE id_sesi = ?")
            ->execute([$catatan ?: $sesi['catatan_tutor'], $idSesi]);
        $conn->prepare("INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, 'Sesi tutoring selesai', 'Sesi telah ditandai selesai oleh tutor. Jangan lupa beri ulasan!')")
            ->execute([$sesi['id_peserta'], $idSesi]);
        $_SESSION['flash']['success'] = 'Sesi ditandai selesai!';
    } elseif ($sesi && $aksi === 'hasil' && in_array($sesi['status'], ['Diterima', 'Selesai'], true)) {
        $tahap = in_array($_POST['tahap'] ?? '', ['Sebelum', 'Sesudah'], true) ? $_POST['tahap'] : 'Sesudah';
        $jenis = in_array($_POST['jenis_asesmen'] ?? '', ['Kuis', 'Tugas', 'UTS', 'Mini-tes'], true) ? $_POST['jenis_asesmen'] : 'Mini-tes';
        $nilai = max(0, min(100, (float) ($_POST['nilai'] ?? 0)));
        $conn->prepare("
            INSERT INTO Hasil_Belajar (id_sesi, tahap, jenis_asesmen, nilai, tanggal)
            VALUES (?, ?, ?, ?, CURDATE())
            ON DUPLICATE KEY UPDATE nilai = VALUES(nilai), tanggal = CURDATE()
        ")->execute([$idSesi, $tahap, $jenis, $nilai]);
        $_SESSION['flash']['success'] = 'Nilai hasil belajar peserta berhasil disimpan.';
    }
    header('Location: sessions.php');
    exit;
}

$st = $conn->prepare("
    SELECT s.*, j.tanggal, j.jam_mulai, j.jam_selesai, j.metode, m.nama_mk, p.nama AS peserta
    FROM Sesi_Tutoring s
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users p ON p.id_user = s.id_peserta
    WHERE t.id_user = ? AND s.status IN ('Diterima','Selesai')
    ORDER BY FIELD(s.status,'Diterima','Selesai'), j.tanggal DESC
");
$st->execute([$uid]);
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Jadwal Mengajar - Tutor PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Jadwal Mengajar</h2>
        <div class="card" style="overflow-x:auto; margin-top:1.5rem;">
            <?php if ($rows): ?>
                <table class="table">
                    <thead><tr><th>Peserta</th><th>Mata Kuliah & Topik</th><th>Jadwal</th><th>Status</th><th>Kelola Sesi & Nilai</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($r['peserta']) ?></strong></td>
                                <td><strong><?= htmlspecialchars($r['nama_mk']) ?></strong><br><small><?= htmlspecialchars($r['topik']) ?></small></td>
                                <td><?= date('d M Y', strtotime($r['tanggal'])) ?>, <?= substr($r['jam_mulai'], 0, 5) ?>–<?= substr($r['jam_selesai'], 0, 5) ?><br><small class="text-muted"><?= htmlspecialchars($r['metode']) ?></small></td>
                                <td><span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span></td>
                                <td style="min-width:250px;">
                                    <?php if ($r['status'] === 'Diterima'): ?>
                                        <form method="POST" style="margin-bottom:0.5rem;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                            <input type="hidden" name="id_sesi" value="<?= (int) $r['id_sesi'] ?>">
                                            <input type="hidden" name="aksi" value="selesai">
                                            <input type="text" name="catatan_tutor" class="form-control" value="<?= htmlspecialchars($r['catatan_tutor'] ?? '') ?>" placeholder="Ringkasan sesi" style="margin-bottom:0.35rem;">
                                            <button class="btn btn-success btn-sm">Tandai Selesai</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="POST" style="display:flex; gap:0.25rem; flex-wrap:wrap; align-items:center;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                        <input type="hidden" name="id_sesi" value="<?= (int) $r['id_sesi'] ?>">
                                        <input type="hidden" name="aksi" value="hasil">
                                        <select name="tahap" class="form-control" style="width:95px; padding:0.25rem;"><option>Sebelum</option><option>Sesudah</option></select>
                                        <select name="jenis_asesmen" class="form-control" style="width:95px; padding:0.25rem;"><option>Mini-tes</option><option>Kuis</option><option>Tugas</option><option>UTS</option></select>
                                        <input type="number" name="nilai" min="0" max="100" placeholder="0-100" class="form-control" style="width:75px; padding:0.25rem;" required>
                                        <button class="btn btn-outline btn-sm">Simpan</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Belum ada jadwal mengajar aktif.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>
