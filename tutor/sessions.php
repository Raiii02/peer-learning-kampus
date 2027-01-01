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
        SELECT s.*, j.metode
        FROM Sesi_Tutoring s
        JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
        JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
        WHERE s.id_sesi = ? AND t.id_user = ?
        LIMIT 1
    ");
    $st->execute([$idSesi, $uid]);
    $sesi = $st->get_result()->fetch_assoc();

    if ($sesi) {
        if ($aksi === 'update_lokasi' && $sesi['status'] === 'Diterima') {
            $lokasi = trim($_POST['lokasi_sesi'] ?? '');
            if ($sesi['metode'] === 'Daring' && ($lokasi === '' || !filter_var($lokasi, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $lokasi))) {
                $_SESSION['flash']['error'] = 'Link pertemuan Daring harus berupa URL valid (diawali https://).';
            } elseif ($lokasi === '') {
                $_SESSION['flash']['error'] = 'Lokasi atau ruangan tidak boleh kosong.';
            } else {
                $conn->prepare("UPDATE Sesi_Tutoring SET catatan_tutor = ? WHERE id_sesi = ?")
                    ->execute([$lokasi, $idSesi]);
                $label = $sesi['metode'] === 'Daring' ? 'Link pertemuan diperbarui: ' : 'Lokasi sesi diperbarui: ';
                $conn->prepare("INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, 'Info pertemuan diperbarui', ?)")
                    ->execute([$sesi['id_peserta'], $idSesi, $label . $lokasi]);
                $_SESSION['flash']['success'] = 'Link / lokasi sesi berhasil diperbarui & peserta diberi notifikasi.';
            }
        } elseif ($aksi === 'selesai' && $sesi['status'] === 'Diterima') {
            $catatan = trim($_POST['catatan_tutor'] ?? '');
            $conn->prepare("UPDATE Sesi_Tutoring SET status = 'Selesai', catatan_tutor = ? WHERE id_sesi = ?")
                ->execute([$catatan ?: $sesi['catatan_tutor'], $idSesi]);
            $conn->prepare("INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, 'Sesi tutoring selesai', 'Sesi telah ditandai selesai oleh tutor. Jangan lupa beri ulasan!')")
                ->execute([$sesi['id_peserta'], $idSesi]);
            $_SESSION['flash']['success'] = 'Sesi ditandai selesai!';
        } elseif ($aksi === 'hasil' && in_array($sesi['status'], ['Diterima', 'Selesai'], true)) {
            $tahap = in_array($_POST['tahap'] ?? '', ['Sebelum', 'Sesudah'], true) ? $_POST['tahap'] : 'Sesudah';
            $jenis = in_array($_POST['jenis_asesmen'] ?? '', ['Kuis', 'Tugas', 'UTS', 'Mini-tes'], true) ? $_POST['jenis_asesmen'] : 'Mini-tes';
            $nilai = max(0, min(100, (float) ($_POST['nilai'] ?? 0)));
            $cekExist = $conn->prepare("SELECT 1 FROM Hasil_Belajar WHERE id_sesi = ? AND tahap = ? LIMIT 1");
            $cekExist->execute([$idSesi, $tahap]);
            if ($cekExist->get_result()->fetch_row()) {
                $_SESSION['flash']['error'] = "Nilai tahap $tahap sudah pernah diisi.";
                header('Location: sessions.php');
                exit;
            }
            $conn->prepare("
                INSERT INTO Hasil_Belajar (id_sesi, tahap, jenis_asesmen, nilai, tanggal)
                VALUES (?, ?, ?, ?, CURDATE())
                ON DUPLICATE KEY UPDATE nilai = VALUES(nilai), tanggal = CURDATE()
            ")->execute([$idSesi, $tahap, $jenis, $nilai]);
            $_SESSION['flash']['success'] = 'Nilai hasil belajar peserta berhasil disimpan.';
        }
    }
    header('Location: sessions.php');
    exit;
}

$st = $conn->prepare("
    SELECT s.*, j.tanggal, j.jam_mulai, j.jam_selesai, j.metode, m.nama_mk, p.nama AS peserta, p.email AS email_peserta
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

$hasilBySesi = [];
if ($rows) {
    $ids = array_map('intval', array_column($rows, 'id_sesi'));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $hs = $conn->prepare("SELECT id_sesi, tahap, jenis_asesmen, nilai FROM Hasil_Belajar WHERE id_sesi IN ($placeholders)");
    $hs->execute($ids);
    foreach ($hs->get_result()->fetch_all(MYSQLI_ASSOC) as $h) {
        $hasilBySesi[(int) $h['id_sesi']][$h['tahap']] = $h;
    }
}

$pageTitle = 'Jadwal Mengajar - Tutor PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Jadwal Mengajar</h2>
        <p class="text-muted" style="margin-top:0.25rem;">
            Daftar sesi yang sudah kamu terima. Kelola link Meet/ruangan, tandai sesi selesai, dan catat nilai evaluasi (sebelum vs sesudah) peserta.
        </p>

        <?php if ($rows): ?>
            <div style="display:grid; gap:1.25rem; margin-top:1.25rem;">
                <?php foreach ($rows as $r): ?>
                    <?php
                    $isDaring = ($r['metode'] === 'Daring');
                    $catatan  = trim((string) ($r['catatan_tutor'] ?? ''));
                    $isUrl    = $catatan !== '' && filter_var($catatan, FILTER_VALIDATE_URL) && preg_match('/^https?:\/\//i', $catatan);
                    ?>
                    <div class="card" style="display:flex; flex-direction:column; gap:1rem;">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:0.75rem;">
                            <div>
                                <span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span>
                                <h3 style="margin:0.4rem 0 0.15rem;"><?= htmlspecialchars($r['nama_mk']) ?> — <?= htmlspecialchars($r['topik']) ?></h3>
                                <div class="text-muted" style="font-size:0.9rem;">
                                    Peserta: <strong><?= htmlspecialchars($r['peserta']) ?></strong>
                                    (<a href="mailto:<?= htmlspecialchars($r['email_peserta']) ?>">Email</a>)
                                    · 📅 <?= date('d M Y', strtotime($r['tanggal'])) ?>, <?= substr($r['jam_mulai'], 0, 5) ?>–<?= substr($r['jam_selesai'], 0, 5) ?>
                                    · <?= htmlspecialchars($r['metode']) ?>
                                </div>
                            </div>
                            <?php if ($isUrl): ?>
                                <a href="<?= htmlspecialchars($catatan) ?>" target="_blank" rel="noopener" class="btn btn-primary btn-sm">🎥 Buka Link Sesi</a>
                            <?php endif; ?>
                        </div>

                        <?php if ($r['status'] === 'Diterima'): ?>
                            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:1rem; padding-top:0.75rem; border-top:1px solid var(--border-color, #e2e8f0);">
                                <form method="POST" style="display:flex; flex-direction:column; gap:0.4rem;">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                    <input type="hidden" name="id_sesi" value="<?= (int) $r['id_sesi'] ?>">
                                    <input type="hidden" name="aksi" value="update_lokasi">
                                    <label class="form-label" style="margin:0; font-size:0.85rem; font-weight:600;">
                                        <?= $isDaring ? '🔗 Link Zoom / Google Meet' : '📍 Ruangan / Lokasi Pertemuan' ?>
                                    </label>
                                    <div style="display:flex; gap:0.4rem;">
                                        <input type="text" name="lokasi_sesi" class="form-control" value="<?= htmlspecialchars($catatan) ?>" placeholder="<?= $isDaring ? 'https://meet.google.com/...' : 'Perpus Lt.2 / Ruang B203' ?>">
                                        <button class="btn btn-outline btn-sm" style="white-space:nowrap;">Update</button>
                                    </div>
                                </form>

                                <form method="POST" style="display:flex; flex-direction:column; gap:0.4rem;">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                    <input type="hidden" name="id_sesi" value="<?= (int) $r['id_sesi'] ?>">
                                    <input type="hidden" name="aksi" value="selesai">
                                    <label class="form-label" style="margin:0; font-size:0.85rem; font-weight:600;">✅ Selesaikan Sesi</label>
                                    <div style="display:flex; gap:0.4rem;">
                                        <input type="text" name="catatan_tutor" class="form-control" placeholder="Ringkasan materi (opsional)">
                                        <button class="btn btn-success btn-sm" style="white-space:nowrap;">Tandai Selesai</button>
                                    </div>
                                </form>
                            </div>
                        <?php endif; ?>

                        <?php
                        $hSesi = $hasilBySesi[(int) $r['id_sesi']] ?? [];
                        $hasSebelum = isset($hSesi['Sebelum']);
                        $hasSesudah = isset($hSesi['Sesudah']);
                        $lengkap = $hasSebelum && $hasSesudah;
                        ?>
                        <div style="padding-top:0.75rem; border-top:1px solid var(--border-color, #e2e8f0);">
                            <div style="font-size:0.85rem; font-weight:600; margin-bottom:0.5rem;">📊 Nilai Evaluasi Peserta</div>
                            <?php if ($hasSebelum || $hasSesudah): ?>
                                <div style="display:flex; gap:0.5rem; flex-wrap:wrap; margin-bottom:0.6rem;">
                                    <?php if ($hasSebelum): ?><span class="badge badge-warning">Sebelum (<?= htmlspecialchars($hSesi['Sebelum']['jenis_asesmen']) ?>): <?= number_format((float) $hSesi['Sebelum']['nilai'], 1) ?></span><?php endif; ?>
                                    <?php if ($hasSesudah): ?><span class="badge badge-success">Sesudah (<?= htmlspecialchars($hSesi['Sesudah']['jenis_asesmen']) ?>): <?= number_format((float) $hSesi['Sesudah']['nilai'], 1) ?></span><?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($lengkap): ?>
                                <small class="text-muted">✅ Nilai Sebelum &amp; Sesudah sudah lengkap (tidak bisa diisi ulang).</small>
                            <?php else: ?>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                    <input type="hidden" name="id_sesi" value="<?= (int) $r['id_sesi'] ?>">
                                    <input type="hidden" name="aksi" value="hasil">
                                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(120px, 1fr)); gap:0.5rem; align-items:end;">
                                        <div class="form-group" style="margin:0;">
                                            <label style="font-size:0.78rem;">Tahap</label>
                                            <select name="tahap" class="form-control">
                                                <?php if (!$hasSebelum): ?><option>Sebelum</option><?php endif; ?>
                                                <?php if (!$hasSesudah): ?><option>Sesudah</option><?php endif; ?>
                                            </select>
                                        </div>
                                        <div class="form-group" style="margin:0;">
                                            <label style="font-size:0.78rem;">Asesmen</label>
                                            <select name="jenis_asesmen" class="form-control">
                                                <option>Mini-tes</option>
                                                <option>Kuis</option>
                                                <option>Tugas</option>
                                                <option>UTS</option>
                                            </select>
                                        </div>
                                        <div class="form-group" style="margin:0;">
                                            <label style="font-size:0.78rem;">Nilai (0–100)</label>
                                            <input type="number" name="nilai" min="0" max="100" step="0.5" placeholder="0–100" class="form-control" required>
                                        </div>
                                        <button class="btn btn-outline btn-sm" style="height:38px;">Simpan Nilai</button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="card" style="text-align:center; padding:3rem 1.5rem; margin-top:1.25rem;">
                        <div style="font-size:2.75rem; line-height:1; margin-bottom:0.75rem;">🗓️</div>
                        <h3 style="margin:0 0 0.4rem;">Belum Ada Jadwal Mengajar</h3>
                        <p class="text-muted" style="max-width:420px; margin:0 auto 1.25rem;">
                            Sesi yang sudah kamu terima dari menu <strong>Permintaan Masuk</strong> akan muncul di sini.
                        </p>
                        <a href="requests.php" class="btn btn-primary">Lihat Permintaan Masuk</a>
                    </div>
                <?php endif; ?>
            </div>
    </div>
    <?php require_once __DIR__ . '/../components/footer.php'; ?>