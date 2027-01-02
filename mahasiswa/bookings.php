<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../components/empty-state.php';
require_role('mahasiswa');
date_default_timezone_set('Asia/Jakarta');
$uid = (int) $_SESSION['user_id'];
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
    exit('Token tidak valid');
}

$s = $conn->prepare("
    SELECT s.id_sesi, s.topik, s.status, j.tanggal, j.jam_mulai, j.jam_selesai, j.metode, m.nama_mk, u.nama AS tutor
    FROM Sesi_Tutoring s
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users u ON u.id_user = t.id_user
    WHERE s.id_peserta = ?
    ORDER BY j.tanggal DESC, j.jam_mulai DESC
");
$s->execute([$uid]);
$sesi = $s->get_result()->fetch_all(MYSQLI_ASSOC);

$navTitle  = 'Sesi Saya';
$pageTitle = 'Sesi Saya - PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Sesi Saya</h2>
        <div class="card" style="display:flex; gap:.75rem; flex-wrap:wrap; align-items:center; justify-content:space-between; margin-bottom:1rem;">
            <div class="admin-filter-pills" style="flex:1 1 auto;">
                <?php foreach (['' => 'Semua', 'Menunggu' => 'Menunggu', 'Menunggu Pembayaran' => 'Menunggu Pembayaran', 'Dibayar' => 'Dibayar', 'Diterima' => 'Diterima', 'Selesai' => 'Selesai', 'Dibatalkan' => 'Dibatalkan', 'Ditolak' => 'Ditolak'] as $v => $l): ?>
                    <button type="button" class="btn btn-sm <?= $v === '' ? 'btn-primary' : 'btn-outline' ?>" data-status="<?= htmlspecialchars($v, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($l, ENT_QUOTES, 'UTF-8') ?></button>
                <?php endforeach; ?>
            </div>
            <input id="cari" type="search" class="form-control" placeholder="Cari topik atau tutor" style="width:240px; max-width:100%;">
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.85rem;">
            <small id="sesi-count" class="text-muted"></small>
        </div>

        <div id="grid-sesi" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(280px, 1fr)); gap:1rem">
            <?php foreach ($sesi as $b) require __DIR__ . '/../components/booking-card.php'; ?>
        </div>

        <div id="kosong" hidden>
            <?php
            render_empty_state([
                'icon'        => '📅',
                'title'       => 'Belum Ada Sesi',
                'description' => 'Kamu belum memiliki sesi tutoring di kategori ini. Yuk cari tutor sesuai mata kuliah yang ingin kamu pelajari.',
                'cta_label'   => 'Cari Tutor',
                'cta_url'     => 'tutors.php',
            ]);
            ?>
        </div>

        <div id="halaman" class="admin-filter-pills" style="justify-content:center; margin-top:1.5rem"></div>

        <script src="<?= peers_base_url(); ?>/assets/js/pages/mahasiswa-bookings.js?v=<?= function_exists('peers_asset_ver') ? peers_asset_ver('assets/js/pages/mahasiswa-bookings.js') : 1; ?>"></script>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>