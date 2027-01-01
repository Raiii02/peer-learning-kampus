<?php
require_once __DIR__ . '/../config/config.php';
require_role('mahasiswa');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();

function extract_session_url(string $text): ?string
{
    if (preg_match('/https:\/\/[^\s<>"\']+/i', $text, $m)) {
        $url = rtrim($m[0], '.,;)');
        if (filter_var($url, FILTER_VALIDATE_URL)) {
            return $url;
        }
    }
    return null;
}

function is_session_lokasi_valid(string $metode, string $text): bool
{
    $text = trim($text);
    if ($text === '') return false;
    if ($metode === 'Daring') {
        return extract_session_url($text) !== null;
    }
    return mb_strlen($text) >= 3;
}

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
            if ($sesi['metode'] === 'Daring' && extract_session_url($lokasi) === null) {
                $_SESSION['flash']['error'] = 'Link pertemuan Daring harus berupa URL valid (diawali https://).';
            } elseif ($sesi['metode'] !== 'Daring' && mb_strlen($lokasi) < 3) {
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
            $lokasiSaatIni = trim((string) ($sesi['catatan_tutor'] ?? ''));
            if (!is_session_lokasi_valid($sesi['metode'], $lokasiSaatIni)) {
                $_SESSION['flash']['error'] = $sesi['metode'] === 'Daring'
                    ? 'Simpan link Zoom/Meet (https://...) terlebih dahulu sebelum menandai sesi Selesai.'
                    : 'Simpan lokasi/ruangan pertemuan terlebih dahulu sebelum menandai sesi Selesai.';
            } else {
                $catatan = trim($_POST['catatan_tutor'] ?? '');
                $conn->prepare("UPDATE Sesi_Tutoring SET status = 'Selesai', catatan_tutor = ? WHERE id_sesi = ?")
                    ->execute([$catatan !== '' ? $catatan : $lokasiSaatIni, $idSesi]);
                $conn->prepare("INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, 'Sesi tutoring selesai', 'Sesi telah ditandai selesai oleh tutor. Jangan lupa beri ulasan!')")
                    ->execute([$sesi['id_peserta'], $idSesi]);
                $_SESSION['flash']['success'] = 'Sesi ditandai selesai!';
            }
        } elseif ($aksi === 'hasil' && in_array($sesi['status'], ['Diterima', 'Selesai'], true)) {
            $tahap = in_array($_POST['tahap'] ?? '', ['Sebelum', 'Sesudah'], true) ? $_POST['tahap'] : '';
            $jenis = in_array($_POST['jenis_asesmen'] ?? '', ['Kuis', 'Tugas', 'UTS', 'Mini-tes'], true) ? $_POST['jenis_asesmen'] : 'Mini-tes';
            $nilai = max(0, min(100, (float) ($_POST['nilai'] ?? 0)));

            $cekSt = $conn->prepare("SELECT tahap FROM Hasil_Belajar WHERE id_sesi = ?");
            $cekSt->execute([$idSesi]);
            $existing = array_column($cekSt->get_result()->fetch_all(MYSQLI_ASSOC), 'tahap');
            $hasPre   = in_array('Sebelum', $existing, true);
            $hasPost  = in_array('Sesudah', $existing, true);

            if ($hasPre && $hasPost) {
                $_SESSION['flash']['error'] = 'Nilai Sebelum & Sesudah sudah lengkap dan terkunci.';
            } elseif ($tahap === 'Sebelum') {
                if ($hasPre) {
                    $_SESSION['flash']['error'] = 'Nilai tahap Sebelum sudah pernah diisi.';
                } else {
                    $conn->prepare("INSERT INTO Hasil_Belajar (id_sesi, tahap, jenis_asesmen, nilai, tanggal) VALUES (?, 'Sebelum', ?, ?, CURDATE())")
                        ->execute([$idSesi, $jenis, $nilai]);
                    $_SESSION['flash']['success'] = 'Nilai Sebelum sesi berhasil disimpan.';
                }
            } elseif ($tahap === 'Sesudah') {
                if ($sesi['status'] !== 'Selesai') {
                    $_SESSION['flash']['error'] = 'Tandai sesi Selesai terlebih dahulu sebelum menginput Nilai Sesudah.';
                } elseif (!$hasPre) {
                    $_SESSION['flash']['error'] = 'Isi Nilai Sebelum terlebih dahulu sebelum menginput Nilai Sesudah.';
                } elseif ($hasPost) {
                    $_SESSION['flash']['error'] = 'Nilai tahap Sesudah sudah pernah diisi.';
                } else {
                    $conn->prepare("INSERT INTO Hasil_Belajar (id_sesi, tahap, jenis_asesmen, nilai, tanggal) VALUES (?, 'Sesudah', ?, ?, CURDATE())")
                        ->execute([$idSesi, $jenis, $nilai]);
                    $_SESSION['flash']['success'] = 'Nilai Sesudah sesi berhasil disimpan.';
                }
            } else {
                $_SESSION['flash']['error'] = 'Tahap penilaian tidak valid.';
            }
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
            <div class="sessions-grid">
                <?php foreach ($rows as $r): ?>
                    <?php
                    $isDaring   = ($r['metode'] === 'Daring');
                    $isSelesai  = ($r['status'] === 'Selesai');
                    $catatan    = trim((string) ($r['catatan_tutor'] ?? ''));
                    $meetUrl    = $isDaring ? extract_session_url($catatan) : null;
                    $lokasiOk   = is_session_lokasi_valid($r['metode'], $catatan);
                    $hSesi      = $hasilBySesi[(int) $r['id_sesi']] ?? [];
                    $hasSebelum = isset($hSesi['Sebelum']);
                    $hasSesudah = isset($hSesi['Sesudah']);
                    $lengkap    = $hasSebelum && $hasSesudah;
                    ?>
                    <div class="card session-card">
                        <div class="session-card-head">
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
                            <?php if ($meetUrl): ?>
                                <a href="<?= htmlspecialchars($meetUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">🎥 Buka Link Sesi</a>
                            <?php endif; ?>
                        </div>

                        <?php if (!$isSelesai): ?>
                            <div class="session-actions-grid">
                                <form method="POST" class="session-inline-form">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                    <input type="hidden" name="id_sesi" value="<?= (int) $r['id_sesi'] ?>">
                                    <input type="hidden" name="aksi" value="update_lokasi">
                                    <label class="form-label" style="margin:0; font-size:0.85rem; font-weight:600;">
                                        <?= $isDaring ? '🔗 Link Zoom / Google Meet' : '📍 Ruangan / Lokasi Pertemuan' ?>
                                    </label>
                                    <div class="session-inline-row">
                                        <input type="text" name="lokasi_sesi" class="form-control" value="<?= htmlspecialchars($catatan) ?>" placeholder="<?= $isDaring ? 'https://meet.google.com/...' : 'Perpus Lt.2 / Ruang B203' ?>">
                                        <button class="btn btn-outline btn-sm" style="white-space:nowrap;">Update</button>
                                    </div>
                                </form>

                                <form method="POST" class="session-inline-form">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                    <input type="hidden" name="id_sesi" value="<?= (int) $r['id_sesi'] ?>">
                                    <input type="hidden" name="aksi" value="selesai">
                                    <label class="form-label" style="margin:0; font-size:0.85rem; font-weight:600;">✅ Selesaikan Sesi</label>
                                    <div class="session-inline-row">
                                        <input type="text" name="catatan_tutor" class="form-control" placeholder="Ringkasan materi (opsional)" <?= $lokasiOk ? '' : 'disabled' ?>>
                                        <button class="btn btn-success btn-sm" style="white-space:nowrap;" <?= $lokasiOk ? '' : 'disabled' ?>>Tandai Selesai</button>
                                    </div>
                                    <?php if (!$lokasiOk): ?>
                                        <span class="session-warning-text">
                                            <?= $isDaring ? 'Isi & simpan link https:// dulu sebelum menandai selesai.' : 'Isi & simpan lokasi pertemuan dulu sebelum menandai selesai.' ?>
                                        </span>
                                    <?php endif; ?>
                                </form>
                            </div>
                        <?php endif; ?>

                        <div class="session-eval">
                            <div style="font-size:0.85rem; font-weight:600; margin-bottom:0.5rem;">📊 Nilai Evaluasi Peserta</div>

                            <?php if ($hasSebelum || $hasSesudah): ?>
                                <div class="session-eval-badges">
                                    <?php if ($hasSebelum): ?>
                                        <span class="badge badge-warning">Sebelum (<?= htmlspecialchars($hSesi['Sebelum']['jenis_asesmen']) ?>): <?= number_format((float) $hSesi['Sebelum']['nilai'], 1) ?></span>
                                    <?php endif; ?>
                                    <?php if ($hasSesudah): ?>
                                        <span class="badge badge-success">Sesudah (<?= htmlspecialchars($hSesi['Sesudah']['jenis_asesmen']) ?>): <?= number_format((float) $hSesi['Sesudah']['nilai'], 1) ?></span>
                                    <?php endif; ?>
                                    <?php if ($lengkap):
                                        $delta = (float) $hSesi['Sesudah']['nilai'] - (float) $hSesi['Sebelum']['nilai'];
                                        $dClass = $delta > 0 ? 'badge-success' : ($delta < 0 ? 'badge-danger' : 'badge-secondary');
                                        $dSign = $delta > 0 ? '+' : '';
                                    ?>
                                        <span class="badge <?= $dClass ?>">Selisih: <?= $dSign . number_format($delta, 1) ?> poin</span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($lengkap): ?>
                            <?php elseif (!$isSelesai && $hasSebelum): ?>
                                <small class="text-muted">Nilai Sebelum sudah tersimpan. Tandai sesi <strong>Selesai</strong> untuk membuka input Nilai Sesudah.</small>
                            <?php else:
                                $targetTahap = !$hasSebelum ? 'Sebelum' : 'Sesudah';
                            ?>
                                <small class="text-muted" style="display:block; margin-bottom:0.55rem;">
                                    <?php if (!$hasSebelum && $isSelesai): ?>
                                        Isi <strong>Nilai Sebelum</strong> terlebih dahulu sebelum menginput Nilai Sesudah.
                                    <?php elseif (!$hasSebelum): ?>
                                        Opsional diisi saat sesi berlangsung (bisa juga setelah sesi selesai).
                                    <?php else: ?>
                                        Sesi sudah selesai — silakan input <strong>Nilai Sesudah</strong>.
                                    <?php endif; ?>
                                </small>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                    <input type="hidden" name="id_sesi" value="<?= (int) $r['id_sesi'] ?>">
                                    <input type="hidden" name="aksi" value="hasil">
                                    <input type="hidden" name="tahap" value="<?= $targetTahap ?>">
                                    <div class="session-eval-grid">
                                        <div class="form-group" style="margin:0;">
                                            <label>Tahap</label>
                                            <input type="text" class="form-control" value="<?= $targetTahap ?>" disabled>
                                        </div>
                                        <div class="form-group" style="margin:0;">
                                            <label>Asesmen</label>
                                            <select name="jenis_asesmen" class="form-control">
                                                <option>Mini-tes</option>
                                                <option>Kuis</option>
                                                <option>Tugas</option>
                                                <option>UTS</option>
                                            </select>
                                        </div>
                                        <div class="form-group" style="margin:0;">
                                            <label>Nilai (0–100)</label>
                                            <input type="number" name="nilai" min="0" max="100" step="0.5" placeholder="0–100" class="form-control" required>
                                        </div>
                                        <button class="btn btn-primary btn-sm" style="height:40px; justify-content:center;">Simpan Nilai <?= $targetTahap ?></button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="card session-empty">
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