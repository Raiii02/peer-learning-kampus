<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../components/empty-state.php';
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? '';

    if (isset($_POST['id_jadwal']) && in_array($aksi, ['update_lokasi_jadwal', 'selesai_jadwal'], true)) {
        $idJadwal = (int) $_POST['id_jadwal'];

        $stJ = $conn->prepare("
            SELECT j.id_jadwal, j.metode
            FROM Jadwal_Tutor j
            JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
            WHERE j.id_jadwal = ? AND t.id_user = ?
            LIMIT 1
        ");
        $stJ->execute([$idJadwal, $uid]);
        $jadwal = $stJ->get_result()->fetch_assoc();

        if ($jadwal) {
            $stAktif = $conn->prepare("
                SELECT id_sesi, id_peserta, catatan_tutor
                FROM Sesi_Tutoring
                WHERE id_jadwal = ? AND status = 'Diterima'
            ");
            $stAktif->execute([$idJadwal]);
            $aktifList = $stAktif->get_result()->fetch_all(MYSQLI_ASSOC);

            if ($aksi === 'update_lokasi_jadwal' && $aktifList) {
                $lokasi = trim($_POST['lokasi_sesi'] ?? '');
                if ($jadwal['metode'] === 'Daring' && extract_session_url($lokasi) === null) {
                    $_SESSION['flash']['error'] = 'Link pertemuan Daring harus berupa URL valid (diawali https://).';
                } elseif ($jadwal['metode'] !== 'Daring' && mb_strlen($lokasi) < 3) {
                    $_SESSION['flash']['error'] = 'Lokasi atau ruangan tidak boleh kosong.';
                } else {
                    $conn->prepare("UPDATE Sesi_Tutoring SET catatan_tutor = ? WHERE id_jadwal = ? AND status = 'Diterima'")
                        ->execute([$lokasi, $idJadwal]);
                    $label = $jadwal['metode'] === 'Daring' ? 'Link pertemuan diperbarui: ' : 'Lokasi sesi diperbarui: ';
                    $stNotif = $conn->prepare("INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, 'Info pertemuan diperbarui', ?)");
                    foreach ($aktifList as $item) {
                        $stNotif->execute([(int) $item['id_peserta'], (int) $item['id_sesi'], $label . $lokasi]);
                    }
                    $jml = count($aktifList);
                    $_SESSION['flash']['success'] = "Link / lokasi berhasil diperbarui untuk {$jml} peserta & notifikasi terkirim.";
                }
            } elseif ($aksi === 'selesai_jadwal' && $aktifList) {
                $allValid = true;
                foreach ($aktifList as $item) {
                    if (!is_session_lokasi_valid($jadwal['metode'], (string) ($item['catatan_tutor'] ?? ''))) {
                        $allValid = false;
                        break;
                    }
                }
                if (!$allValid) {
                    $_SESSION['flash']['error'] = $jadwal['metode'] === 'Daring'
                        ? 'Simpan link Zoom/Meet (https://...) terlebih dahulu sebelum menandai sesi Selesai.'
                        : 'Simpan lokasi/ruangan pertemuan terlebih dahulu sebelum menandai sesi Selesai.';
                } else {
                    $catatan = trim($_POST['catatan_tutor'] ?? '');
                    $stUpd   = $conn->prepare("UPDATE Sesi_Tutoring SET status = 'Selesai', catatan_tutor = ? WHERE id_sesi = ? AND status = 'Diterima'");
                    $stNotif = $conn->prepare("INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, 'Sesi tutoring selesai', 'Sesi telah ditandai selesai oleh tutor. Jangan lupa beri ulasan!')");
                    foreach ($aktifList as $item) {
                        $isiCatatan = $catatan !== '' ? $catatan : trim((string) ($item['catatan_tutor'] ?? ''));
                        $stUpd->execute([$isiCatatan, (int) $item['id_sesi']]);
                        $stNotif->execute([(int) $item['id_peserta'], (int) $item['id_sesi']]);
                    }
                    $jml = count($aktifList);
                    $_SESSION['flash']['success'] = "{$jml} sesi peserta pada jadwal ini ditandai selesai!";
                }
            }
        }
    } elseif (isset($_POST['id_sesi'])) {
        $idSesi = (int) $_POST['id_sesi'];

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
    ORDER BY FIELD(s.status,'Diterima','Selesai'), j.tanggal DESC, j.jam_mulai ASC, s.id_sesi ASC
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

$groups = [];
foreach ($rows as $r) {
    $jid = (int) $r['id_jadwal'];
    if (!isset($groups[$jid])) {
        $groups[$jid] = [
            'id_jadwal'      => $jid,
            'nama_mk'        => $r['nama_mk'],
            'tanggal'        => $r['tanggal'],
            'jam_mulai'      => $r['jam_mulai'],
            'jam_selesai'    => $r['jam_selesai'],
            'metode'         => $r['metode'],
            'aktif_count'    => 0,
            'selesai_count'  => 0,
            'catatan_shared' => '',
            'items'          => [],
        ];
    }
    if ($r['status'] === 'Diterima') {
        $groups[$jid]['aktif_count']++;
    } else {
        $groups[$jid]['selesai_count']++;
    }
    $cat = trim((string) ($r['catatan_tutor'] ?? ''));
    if ($cat !== '' && $groups[$jid]['catatan_shared'] === '') {
        $groups[$jid]['catatan_shared'] = $cat;
    }
    $groups[$jid]['items'][] = $r;
}

$pageTitle = 'Jadwal Mengajar - Tutor PEERS';
$navTitle  = 'Jadwal Mengajar';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Jadwal Mengajar</h2>

        <?php if ($groups): ?>
            <div class="ts-toolbar admin-filter-pills">
                <div style="display:flex; gap:0.45rem; flex-wrap:wrap; align-items:center;">
                    <button type="button" class="btn btn-sm btn-primary ts-pill" data-filter="all">Semua (<?= count($groups) ?>)</button>
                    <button type="button" class="btn btn-sm btn-outline ts-pill" data-filter="aktif">Aktif</button>
                    <button type="button" class="btn btn-sm btn-outline ts-pill" data-filter="selesai">Selesai</button>
                </div>
                <input type="text" id="tsSearch" class="form-control ts-search" placeholder="Cari mata kuliah, peserta, topik...">
            </div>

            <div class="sessions-grid" id="tsList">
                <?php foreach ($groups as $g): ?>
                    <?php
                    $isDaring      = ($g['metode'] === 'Daring');
                    $hasAktif      = ($g['aktif_count'] > 0);
                    $statusKey     = $hasAktif ? 'aktif' : 'selesai';
                    $totalPeserta  = count($g['items']);
                    $sharedCatatan = $g['catatan_shared'];
                    $meetUrl       = $isDaring ? extract_session_url($sharedCatatan) : null;
                    $allLokasiOk   = true;
                    foreach ($g['items'] as $item) {
                        if ($item['status'] === 'Diterima' && !is_session_lokasi_valid($g['metode'], (string) ($item['catatan_tutor'] ?? ''))) {
                            $allLokasiOk = false;
                            break;
                        }
                    }
                    $searchParts = [$g['nama_mk'], $g['metode'], date('d M Y', strtotime($g['tanggal']))];
                    foreach ($g['items'] as $item) {
                        $searchParts[] = $item['peserta'];
                        $searchParts[] = $item['topik'];
                    }
                    $searchText = mb_strtolower(implode(' ', $searchParts), 'UTF-8');
                    ?>
                    <div class="card ts-slot-card" data-status="<?= $statusKey ?>" data-search="<?= htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="ts-slot-head">
                            <div>
                                <div class="ts-slot-meta">
                                    <?php if ($hasAktif): ?>
                                        <span class="badge badge-success">Aktif (<?= (int) $g['aktif_count'] ?>)</span>
                                    <?php else: ?>
                                        <span class="badge <?= status_badge_class('Selesai') ?>">Selesai</span>
                                    <?php endif; ?>
                                    <span class="badge badge-outline"><?= (int) $totalPeserta ?> Peserta</span>
                                    <span class="badge badge-outline"><?= htmlspecialchars($g['metode'], ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <h3 style="margin:0.15rem 0 0.2rem;"><?= htmlspecialchars($g['nama_mk'], ENT_QUOTES, 'UTF-8') ?></h3>
                                <div class="text-muted" style="font-size:0.9rem;">
                                    📅 <?= date('d M Y', strtotime($g['tanggal'])) ?>, <?= substr($g['jam_mulai'], 0, 5) ?>–<?= substr($g['jam_selesai'], 0, 5) ?> WIB
                                </div>
                            </div>
                            <?php if ($meetUrl): ?>
                                <a href="<?= htmlspecialchars($meetUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">🎥 Buka Link Sesi</a>
                            <?php endif; ?>
                        </div>

                        <?php if ($hasAktif): ?>
                            <div class="ts-slot-actions">
                                <form method="POST" class="session-inline-form">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="id_jadwal" value="<?= (int) $g['id_jadwal'] ?>">
                                    <input type="hidden" name="aksi" value="update_lokasi_jadwal">
                                    <label class="form-label" style="margin:0; font-size:0.85rem; font-weight:600;">
                                        <?= $isDaring ? '🔗 Link Zoom / Google Meet (Semua Peserta)' : '📍 Ruangan / Lokasi Pertemuan (Semua Peserta)' ?>
                                    </label>
                                    <div class="session-inline-row">
                                        <input type="text" name="lokasi_sesi" class="form-control" value="<?= htmlspecialchars($sharedCatatan, ENT_QUOTES, 'UTF-8') ?>" placeholder="<?= $isDaring ? 'https://meet.google.com/...' : 'Perpus Lt.2 / Ruang B203' ?>">
                                        <button type="submit" class="btn btn-outline btn-sm" style="white-space:nowrap;">Update</button>
                                    </div>
                                </form>

                                <?php if ($g['aktif_count'] > 1):
                                    $doneAllSub = json_encode('Semua ' . $g['aktif_count'] . ' peserta aktif di jadwal "' . $g['nama_mk'] . '" akan ditandai Selesai.', JSON_UNESCAPED_UNICODE);
                                ?>
                                    <form method="POST" class="session-inline-form" onsubmit='return confirmAction({
                                        form: this,
                                        title: "Selesaikan Semua Peserta?",
                                        subtitle: <?= htmlspecialchars($doneAllSub, ENT_QUOTES, 'UTF-8') ?>,
                                        confirmText: "Ya, Selesaikan Semua",
                                        cancelText: "Batal"
                                    });'>
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="id_jadwal" value="<?= (int) $g['id_jadwal'] ?>">
                                        <input type="hidden" name="aksi" value="selesai_jadwal">
                                        <label class="form-label" style="margin:0; font-size:0.85rem; font-weight:600;">✅ Selesaikan Sekaligus</label>
                                        <div class="session-inline-row">
                                            <input type="text" name="catatan_tutor" class="form-control" placeholder="Ringkasan materi (opsional)" <?= $allLokasiOk ? '' : 'disabled' ?>>
                                            <button type="submit" class="btn btn-success btn-sm" style="white-space:nowrap;" <?= $allLokasiOk ? '' : 'disabled' ?>>Selesai Semua</button>
                                        </div>
                                        <?php if (!$allLokasiOk): ?>
                                            <span class="session-warning-text">
                                                <?= $isDaring ? 'Simpan link https:// dulu sebelum menandai selesai.' : 'Simpan lokasi pertemuan dulu sebelum menandai selesai.' ?>
                                            </span>
                                        <?php endif; ?>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="ts-participant-list">
                            <?php foreach ($g['items'] as $r): ?>
                                <?php
                                $isSelesai  = ($r['status'] === 'Selesai');
                                $catatan    = trim((string) ($r['catatan_tutor'] ?? ''));
                                $lokasiOk   = is_session_lokasi_valid($g['metode'], $catatan);
                                $hSesi      = $hasilBySesi[(int) $r['id_sesi']] ?? [];
                                $hasSebelum = isset($hSesi['Sebelum']);
                                $hasSesudah = isset($hSesi['Sesudah']);
                                $lengkap    = $hasSebelum && $hasSesudah;
                                ?>
                                <details class="ts-accordion" <?= $totalPeserta === 1 ? 'open' : '' ?>>
                                    <summary class="ts-accordion-sum">
                                        <div style="display:flex; align-items:center; gap:0.5rem; flex-wrap:wrap; min-width:0;">
                                            <span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <strong><?= htmlspecialchars($r['peserta'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <span class="text-muted" style="font-size:0.85rem;">— <?= htmlspecialchars($r['topik'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                        <div style="display:flex; align-items:center; gap:0.45rem; flex-wrap:wrap;">
                                            <?php if ($lengkap): ?>
                                                <span class="badge badge-success">Nilai Lengkap</span>
                                            <?php elseif ($hasSebelum): ?>
                                                <span class="badge badge-warning">Pre: <?= number_format((float) $hSesi['Sebelum']['nilai'], 1) ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-outline">Belum dinilai</span>
                                            <?php endif; ?>
                                            <span class="ts-accordion-chevron">▾</span>
                                        </div>
                                    </summary>

                                    <div class="ts-accordion-body">
                                        <div class="text-muted" style="font-size:0.85rem; margin-bottom:0.5rem;">
                                            Kontak: <a href="mailto:<?= htmlspecialchars($r['email_peserta'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($r['email_peserta'], ENT_QUOTES, 'UTF-8') ?></a>
                                        </div>
                                        <?php if (trim((string) ($r['catatan_peserta'] ?? '')) !== ''): ?>
                                            <div style="font-size:0.85rem; margin-bottom:0.65rem; padding:0.5rem 0.7rem; background:#f8fafc; border-left:3px solid var(--primary-color); border-radius:4px;">
                                                <strong>Pertanyaan peserta:</strong> <?= nl2br(htmlspecialchars($r['catatan_peserta'], ENT_QUOTES, 'UTF-8')) ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!$isSelesai):
                                            $doneOneSub = json_encode('Sesi peserta "' . $r['peserta'] . '" (' . $r['topik'] . ') akan ditandai Selesai.', JSON_UNESCAPED_UNICODE);
                                        ?>
                                            <form method="POST" class="ts-participant-finish" onsubmit='return confirmAction({
                                                form: this,
                                                title: "Tandai Sesi Selesai?",
                                                subtitle: <?= htmlspecialchars($doneOneSub, ENT_QUOTES, 'UTF-8') ?>,
                                                confirmText: "Ya, Selesai",
                                                cancelText: "Batal"
                                            });'>
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="id_sesi" value="<?= (int) $r['id_sesi'] ?>">
                                                <input type="hidden" name="aksi" value="selesai">
                                                <input type="text" name="catatan_tutor" class="form-control" placeholder="Ringkasan materi (opsional)" <?= $lokasiOk ? '' : 'disabled' ?>>
                                                <button type="submit" class="btn btn-success btn-sm" style="white-space:nowrap;" <?= $lokasiOk ? '' : 'disabled' ?>>Tandai Selesai</button>
                                            </form>
                                            <?php if (!$lokasiOk): ?>
                                                <span class="session-warning-text" style="display:block; margin-top:0.35rem;">
                                                    <?= $isDaring ? 'Isi & simpan link https:// di atas dulu sebelum menandai selesai.' : 'Isi & simpan lokasi pertemuan di atas dulu sebelum menandai selesai.' ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <div class="session-eval" style="margin-top:0.75rem; padding-top:0.75rem;">
                                            <div style="font-size:0.84rem; font-weight:600; margin-bottom:0.45rem;">📊 Nilai Evaluasi Peserta</div>

                                            <?php if ($hasSebelum || $hasSesudah): ?>
                                                <div class="session-eval-badges">
                                                    <?php if ($hasSebelum): ?>
                                                        <span class="badge badge-warning">Sebelum (<?= htmlspecialchars($hSesi['Sebelum']['jenis_asesmen'], ENT_QUOTES, 'UTF-8') ?>): <?= number_format((float) $hSesi['Sebelum']['nilai'], 1) ?></span>
                                                    <?php endif; ?>
                                                    <?php if ($hasSesudah): ?>
                                                        <span class="badge badge-success">Sesudah (<?= htmlspecialchars($hSesi['Sesudah']['jenis_asesmen'], ENT_QUOTES, 'UTF-8') ?>): <?= number_format((float) $hSesi['Sesudah']['nilai'], 1) ?></span>
                                                    <?php endif; ?>
                                                    <?php if ($lengkap):
                                                        $delta  = (float) $hSesi['Sesudah']['nilai'] - (float) $hSesi['Sebelum']['nilai'];
                                                        $dClass = $delta > 0 ? 'badge-success' : ($delta < 0 ? 'badge-danger' : 'badge-secondary');
                                                        $dSign  = $delta > 0 ? '+' : '';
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
                                                <small class="text-muted" style="display:block; margin-bottom:0.5rem;">
                                                    <?php if (!$hasSebelum && $isSelesai): ?>
                                                        Isi <strong>Nilai Sebelum</strong> terlebih dahulu sebelum menginput Nilai Sesudah.
                                                    <?php elseif (!$hasSebelum): ?>
                                                        Opsional diisi saat sesi berlangsung (bisa juga setelah sesi selesai).
                                                    <?php else: ?>
                                                        Sesi sudah selesai — silakan input <strong>Nilai Sesudah</strong>.
                                                    <?php endif; ?>
                                                </small>
                                                <form method="POST">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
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
                                                        <button type="submit" class="btn btn-primary btn-sm" style="height:40px; justify-content:center;">Simpan Nilai <?= $targetTahap ?></button>
                                                    </div>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </details>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div id="tsEmpty" style="display:none; margin-top:1rem;">
                <?php
                render_empty_state([
                    'icon'        => '🔍',
                    'title'       => 'Jadwal Tidak Ditemukan',
                    'description' => 'Tidak ada jadwal mengajar yang cocok dengan filter atau kata kunci kamu.',
                    'compact'     => true,
                ]);
                ?>
            </div>

            <div id="tsPager" class="ts-pager" style="display:none;">
                <span id="tsPagerInfo" class="text-muted" style="font-size:0.85rem;"></span>
                <div style="display:flex; gap:0.45rem;">
                    <button type="button" id="tsPrev" class="btn btn-outline btn-sm">‹ Sebelumnya</button>
                    <button type="button" id="tsNext" class="btn btn-outline btn-sm">Berikutnya ›</button>
                </div>
            </div>

            <script>
                (() => {
                    const cards = Array.from(document.querySelectorAll('#tsList .ts-slot-card'));
                    const pills = Array.from(document.querySelectorAll('.ts-pill'));
                    const searchEl = document.getElementById('tsSearch');
                    const countEl = document.getElementById('tsCount');
                    const emptyEl = document.getElementById('tsEmpty');
                    const pagerEl = document.getElementById('tsPager');
                    const pagerInfo = document.getElementById('tsPagerInfo');
                    const prevBtn = document.getElementById('tsPrev');
                    const nextBtn = document.getElementById('tsNext');

                    const PER_PAGE = 5;
                    let activeFilter = 'all';
                    let page = 1;

                    function render() {
                        const q = (searchEl?.value || '').trim().toLowerCase();
                        const matched = cards.filter(c => {
                            const okStatus = activeFilter === 'all' || c.dataset.status === activeFilter;
                            const okSearch = !q || (c.dataset.search || '').includes(q);
                            return okStatus && okSearch;
                        });

                        const totalPages = Math.max(1, Math.ceil(matched.length / PER_PAGE));
                        if (page > totalPages) page = totalPages;

                        cards.forEach(c => c.style.display = 'none');
                        const start = (page - 1) * PER_PAGE;
                        matched.slice(start, start + PER_PAGE).forEach(c => c.style.display = '');

                        if (countEl) countEl.textContent = `${matched.length} jadwal`;
                        if (emptyEl) emptyEl.style.display = matched.length === 0 ? '' : 'none';

                        if (pagerEl) {
                            pagerEl.style.display = totalPages > 1 ? 'flex' : 'none';
                            pagerInfo.textContent = `Halaman ${page} dari ${totalPages}`;
                            prevBtn.disabled = page <= 1;
                            nextBtn.disabled = page >= totalPages;
                        }
                    }

                    pills.forEach(btn => {
                        btn.addEventListener('click', () => {
                            activeFilter = btn.dataset.filter || 'all';
                            page = 1;
                            pills.forEach(p => {
                                p.classList.toggle('btn-primary', p === btn);
                                p.classList.toggle('btn-outline', p !== btn);
                            });
                            render();
                        });
                    });

                    searchEl?.addEventListener('input', () => {
                        page = 1;
                        render();
                    });

                    prevBtn?.addEventListener('click', () => {
                        if (page > 1) {
                            page--;
                            render();
                            window.scrollTo({
                                top: 0,
                                behavior: 'smooth'
                            });
                        }
                    });

                    nextBtn?.addEventListener('click', () => {
                        page++;
                        render();
                        window.scrollTo({
                            top: 0,
                            behavior: 'smooth'
                        });
                    });

                    render();
                })();
            </script>
        <?php else: ?>
            <?php
            render_empty_state([
                'icon'        => '🗓️',
                'title'       => 'Belum Ada Jadwal Mengajar',
                'description' => 'Sesi yang sudah kamu terima dari menu Permintaan Masuk akan muncul di sini.',
                'cta_label'   => 'Lihat Permintaan Masuk',
                'cta_url'     => 'requests.php',
            ]);
            ?>
        <?php endif; ?>
    </div>
</div>
<?php require_once __DIR__ . '/../components/confirm-modal.php'; ?>
<?php require_once __DIR__ . '/../components/footer.php'; ?>