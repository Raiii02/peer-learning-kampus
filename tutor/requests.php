<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../components/empty-state.php';
require_role('mahasiswa');
date_default_timezone_set('Asia/Jakarta');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_sesi'])) {
    verify_csrf();
    $idSesi  = (int) $_POST['id_sesi'];
    $aksi    = $_POST['aksi'] ?? '';
    $catatan = trim($_POST['catatan_tutor'] ?? '');

    $st = $conn->prepare("
        SELECT s.*, j.id_jadwal, j.tanggal, j.jam_mulai, j.metode
        FROM Sesi_Tutoring s
        JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
        JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
        WHERE s.id_sesi = ? AND t.id_user = ?
        LIMIT 1
    ");
    $st->execute([$idSesi, $uid]);
    $sesi = $st->get_result()->fetch_assoc();

    if ($sesi) {
        $startTs   = strtotime($sesi['tanggal'] . ' ' . $sesi['jam_mulai']);
        $isExpired = ($startTs !== false && $startTs < time());

        if ($aksi === 'terima' && in_array($sesi['status'], ['Menunggu', 'Dibayar'], true)) {
            if ($isExpired) {
                $_SESSION['flash']['error'] = 'Jadwal sesi ini sudah lewat sehingga tidak bisa diterima.';
                header('Location: requests.php');
                exit;
            }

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
    WHERE t.id_user = ? AND s.status IN ('Menunggu','Menunggu Pembayaran','Dibayar','Ditolak')
    ORDER BY FIELD(s.status,'Dibayar','Menunggu','Menunggu Pembayaran','Ditolak'), j.tanggal ASC, j.jam_mulai ASC, s.created_at DESC
");
$st->execute([$uid]);
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);

// Cek info slot yang sudah punya peserta Diterima (aman untuk ONLY_FULL_GROUP_BY)
$slotInfo = [];
$aktifCount = 0;
$riwayatCount = 0;
$now = time();

if ($rows) {
    $jadwalIds = array_values(array_unique(array_map('intval', array_column($rows, 'id_jadwal'))));
    $ph = implode(',', array_fill(0, count($jadwalIds), '?'));
    $stS = $conn->prepare("
        SELECT id_jadwal, catatan_tutor
        FROM Sesi_Tutoring
        WHERE id_jadwal IN ($ph) AND status = 'Diterima'
        ORDER BY id_sesi ASC
    ");
    $stS->execute($jadwalIds);
    foreach ($stS->get_result()->fetch_all(MYSQLI_ASSOC) as $sRow) {
        $jid = (int) $sRow['id_jadwal'];
        if (!isset($slotInfo[$jid])) {
            $slotInfo[$jid] = ['count' => 0, 'catatan' => ''];
        }
        $slotInfo[$jid]['count']++;
        $cat = trim((string) ($sRow['catatan_tutor'] ?? ''));
        if ($cat !== '' && $slotInfo[$jid]['catatan'] === '') {
            $slotInfo[$jid]['catatan'] = $cat;
        }
    }

    foreach ($rows as &$r) {
        $startTs       = strtotime($r['tanggal'] . ' ' . $r['jam_mulai']);
        $isExpired     = ($startTs !== false && $startTs < $now);
        $isRiwayat     = ($r['status'] === 'Ditolak' || $isExpired);
        $r['_expired'] = $isExpired;
        $r['_tab']     = $isRiwayat ? 'riwayat' : 'aktif';
        if ($isRiwayat) {
            $riwayatCount++;
        } else {
            $aktifCount++;
        }
    }
    unset($r);
}

$pageTitle = 'Permintaan Masuk - Tutor PEERS';
$navTitle  = 'Permintaan Masuk';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Permintaan Sesi Masuk</h2>

        <?php if ($rows): ?>
            <div class="ts-toolbar admin-filter-pills">
                <div style="display:flex; gap:0.45rem; flex-wrap:wrap; align-items:center;">
                    <button type="button" class="btn btn-sm btn-primary tr-pill" data-filter="aktif">Aktif (<?= (int) $aktifCount ?>)</button>
                    <button type="button" class="btn btn-sm btn-outline tr-pill" data-filter="riwayat">Riwayat (<?= (int) $riwayatCount ?>)</button>
                </div>
                <input type="text" id="trSearch" class="form-control ts-search" placeholder="Cari peserta, mata kuliah, topik...">
            </div>

            <div class="sessions-grid" id="trList">
                <?php foreach ($rows as $r): ?>
                    <?php
                    $isDaring   = ($r['metode'] === 'Daring');
                    $isRiwayat  = ($r['_tab'] === 'riwayat');
                    $isExpired  = $r['_expired'];
                    $info       = $slotInfo[(int) $r['id_jadwal']] ?? ['count' => 0, 'catatan' => ''];
                    $prefill    = $info['catatan'];
                    $badgeLabel = ($isExpired && $r['status'] !== 'Ditolak') ? 'Kedaluwarsa' : $r['status'];
                    $badgeClass = ($isExpired && $r['status'] !== 'Ditolak') ? 'badge-secondary' : status_badge_class($r['status']);
                    $rejectSub  = json_encode('Permintaan dari "' . $r['peserta'] . '" (' . $r['topik'] . ') akan ditolak dan slot dibuka kembali.', JSON_UNESCAPED_UNICODE);
                    $searchText = mb_strtolower(implode(' ', [
                        $r['peserta'],
                        $r['prodi'],
                        $r['nama_mk'],
                        $r['topik'],
                        (string) ($r['catatan_peserta'] ?? ''),
                        $r['metode'],
                        $badgeLabel,
                        date('d M Y', strtotime($r['tanggal'])),
                    ]), 'UTF-8');
                    ?>
                    <div class="card ts-slot-card" data-tab="<?= $r['_tab'] ?>" data-search="<?= htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="ts-slot-head" <?= $isRiwayat ? 'style="border-bottom:none; padding-bottom:0;"' : '' ?>>
                            <div style="min-width:0;">
                                <div class="ts-slot-meta">
                                    <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($badgeLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="badge badge-outline"><?= htmlspecialchars($r['metode'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="badge badge-outline"><?= (float) $r['tarif_saat_booking'] > 0 ? rupiah($r['tarif_saat_booking']) : 'Gratis' ?></span>
                                    <?php if (!$isRiwayat && $info['count'] > 0): ?>
                                        <span class="badge badge-outline"><?= (int) $info['count'] ?> peserta sudah diterima</span>
                                    <?php endif; ?>
                                </div>
                                <h3 style="margin:0.15rem 0 0.2rem;"><?= htmlspecialchars($r['nama_mk'], ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars($r['topik'], ENT_QUOTES, 'UTF-8') ?></h3>
                                <div class="text-muted" style="font-size:0.9rem;">
                                    Peserta: <strong><?= htmlspecialchars($r['peserta'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    (<?= htmlspecialchars($r['prodi'], ENT_QUOTES, 'UTF-8') ?> · <a href="mailto:<?= htmlspecialchars($r['email'], ENT_QUOTES, 'UTF-8') ?>">Email</a>)
                                    · 📅 <?= date('d M Y', strtotime($r['tanggal'])) ?>, <?= substr($r['jam_mulai'], 0, 5) ?>–<?= substr($r['jam_selesai'], 0, 5) ?> WIB
                                </div>
                                <?php if (trim((string) ($r['catatan_peserta'] ?? '')) !== ''): ?>
                                    <div style="font-size:0.85rem; margin-top:0.35rem; padding:0.45rem 0.65rem; background:#f8fafc; border-left:3px solid var(--primary-color); border-radius:4px;">
                                        <strong>Pertanyaan peserta:</strong> <?= nl2br(htmlspecialchars($r['catatan_peserta'], ENT_QUOTES, 'UTF-8')) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($isRiwayat && !empty($r['catatan_tutor'])): ?>
                                    <div class="text-muted" style="font-size:0.85rem; margin-top:0.35rem;">
                                        Catatan: <?= htmlspecialchars($r['catatan_tutor'], ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (!$isRiwayat): ?>
                            <div style="padding-top:0.85rem;">
                                <?php if ($r['status'] === 'Menunggu Pembayaran'): ?>
                                    <span class="text-muted" style="font-size:0.88rem;">⏳ Menunggu peserta menyelesaikan pembayaran.</span>
                                <?php else: ?>
                                    <form method="POST" style="display:flex; gap:0.5rem; flex-wrap:wrap; align-items:center;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="id_sesi" value="<?= (int) $r['id_sesi'] ?>">
                                        <input type="hidden" name="aksi" value="terima">
                                        <input
                                            type="text"
                                            name="catatan_tutor"
                                            class="form-control"
                                            style="flex:1 1 240px;"
                                            value="<?= htmlspecialchars($prefill, ENT_QUOTES, 'UTF-8') ?>"
                                            placeholder="<?= $isDaring ? 'https://meet.google.com/...' : 'Ruangan / lokasi (cth: Perpus Lt.2)' ?>">
                                        <button type="submit" class="btn btn-success btn-sm" style="white-space:nowrap;" onclick="this.form.aksi.value='terima';">Terima</button>
                                        <?php if ($r['status'] === 'Menunggu'): ?>
                                            <button
                                                type="button"
                                                class="btn btn-danger btn-sm"
                                                style="white-space:nowrap;"
                                                onclick='const f=this.form; f.aksi.value="tolak"; return confirmAction({
                                                    form: f,
                                                    title: "Tolak Permintaan Sesi?",
                                                    subtitle: <?= htmlspecialchars($rejectSub, ENT_QUOTES, 'UTF-8') ?>,
                                                    confirmText: "Ya, Tolak",
                                                    cancelText: "Batal",
                                                    buttonStyle: "danger"
                                                });'>Tolak</button>
                                        <?php endif; ?>
                                    </form>
                                    <?php if ($prefill !== ''): ?>
                                        <small class="text-muted" style="display:block; margin-top:0.35rem; font-size:0.78rem;">
                                            Link/ruangan diisi otomatis dari peserta lain di slot jadwal ini.
                                        </small>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div id="trEmpty" style="display:none; margin-top:1rem;">
                <?php
                render_empty_state([
                    'icon'        => '📥',
                    'title'       => 'Tidak Ada Permintaan',
                    'description' => 'Tidak ada permintaan sesi yang cocok dengan tab atau pencarian ini.',
                    'compact'     => true,
                ]);
                ?>
            </div>

            <div id="trPager" class="ts-pager" style="display:none;">
                <span id="trPagerInfo" class="text-muted" style="font-size:0.85rem;"></span>
                <div style="display:flex; gap:0.45rem;">
                    <button type="button" id="trPrev" class="btn btn-outline btn-sm">‹ Sebelumnya</button>
                    <button type="button" id="trNext" class="btn btn-outline btn-sm">Berikutnya ›</button>
                </div>
            </div>

            <script>
                (() => {
                    const cards = Array.from(document.querySelectorAll('#trList .ts-slot-card'));
                    const pills = Array.from(document.querySelectorAll('.tr-pill'));
                    const searchEl = document.getElementById('trSearch');
                    const countEl = document.getElementById('trCount');
                    const emptyEl = document.getElementById('trEmpty');
                    const pagerEl = document.getElementById('trPager');
                    const pagerInfo = document.getElementById('trPagerInfo');
                    const prevBtn = document.getElementById('trPrev');
                    const nextBtn = document.getElementById('trNext');

                    const PER_PAGE = 5;
                    let activeTab = 'aktif';
                    let page = 1;

                    function render() {
                        const q = (searchEl?.value || '').trim().toLowerCase();
                        const matched = cards.filter(c => {
                            const okTab = c.dataset.tab === activeTab;
                            const okSearch = !q || (c.dataset.search || '').includes(q);
                            return okTab && okSearch;
                        });

                        const totalPages = Math.max(1, Math.ceil(matched.length / PER_PAGE));
                        if (page > totalPages) page = totalPages;

                        cards.forEach(c => c.style.display = 'none');
                        const start = (page - 1) * PER_PAGE;
                        matched.slice(start, start + PER_PAGE).forEach(c => c.style.display = '');

                        if (countEl) countEl.textContent = `${matched.length} permintaan`;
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
                            activeTab = btn.dataset.filter || 'aktif';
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
                'icon'        => '📥',
                'title'       => 'Belum Ada Permintaan Masuk',
                'description' => 'Permintaan tutoring baru dari mahasiswa akan otomatis muncul di sini.',
            ]);
            ?>
        <?php endif; ?>
    </div>
</div>
<?php require_once __DIR__ . '/../components/confirm-modal.php'; ?>
<?php require_once __DIR__ . '/../components/footer.php'; ?>