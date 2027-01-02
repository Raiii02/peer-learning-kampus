<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../components/empty-state.php';
require_role('mahasiswa');

$uid = (int) $_SESSION['user_id'];
$st  = $conn->prepare("
    SELECT r.*, s.topik, m.nama_mk, u.nama AS tutor
    FROM Ulasan_Sesi r
    JOIN Sesi_Tutoring s ON s.id_sesi = r.id_sesi
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users u ON u.id_user = t.id_user
    WHERE s.id_peserta = ?
    ORDER BY r.created_at DESC
");
$st->execute([$uid]);
$reviews = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$st = $conn->prepare("
    SELECT s.id_sesi, s.topik, m.nama_mk, u.nama AS tutor, j.tanggal
    FROM Sesi_Tutoring s
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users u ON u.id_user = t.id_user
    LEFT JOIN Ulasan_Sesi r ON r.id_sesi = s.id_sesi
    WHERE s.id_peserta = ? AND s.status = 'Selesai' AND r.id_ulasan_sesi IS NULL
    ORDER BY j.tanggal DESC
");
$st->execute([$uid]);
$belum = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$ratings = array_column($reviews, 'rating');
$avgRating = $ratings ? array_sum($ratings) / count($ratings) : null;

$pageTitle = 'Ulasan Saya - PEERS';
$navTitle  = 'Ulasan Saya';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Ulasan Saya</h2>

        <div class="pay-stats-grid">
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= count($belum) ?></div>
                    <div class="stat-label">Menunggu Diulas</div>
                </div>
            </div>
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= count($reviews) ?></div>
                    <div class="stat-label">Sudah Diulas</div>
                </div>
            </div>
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= $avgRating !== null ? number_format($avgRating, 1) . ' ★' : '-' ?></div>
                    <div class="stat-label">Rata-rata Rating Diberikan</div>
                </div>
            </div>
        </div>

        <?php if ($belum): ?>
            <div class="card" style="margin-bottom:1.5rem; overflow-x:auto;">
                <h3 style="margin-bottom:0.85rem;">⏳ Sesi Selesai Belum Diulas</h3>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Mata Kuliah &amp; Topik</th>
                            <th>Tutor</th>
                            <th>Tanggal</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($belum as $b): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($b['nama_mk'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                    <small class="text-muted"><?= htmlspecialchars($b['topik'], ENT_QUOTES, 'UTF-8') ?></small>
                                </td>
                                <td><?= htmlspecialchars($b['tutor'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= date('d M Y', strtotime($b['tanggal'])) ?></td>
                                <td><a href="booking-details.php?id=<?= (int) $b['id_sesi'] ?>" class="btn btn-primary btn-sm">Beri Ulasan</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div class="card" style="overflow-x:auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:0.85rem;">
                <h3>⭐ Ulasan yang Sudah Diberikan</h3>
                <?php if ($reviews): ?>
                    <div style="display:flex; gap:0.5rem; flex-wrap:wrap; align-items:center;">
                        <div class="admin-filter-pills" id="rev-rating-pills">
                            <button type="button" class="btn btn-sm btn-primary" data-rev-rating="">Semua</button>
                            <?php for ($rt = 5; $rt >= 1; $rt--): ?>
                                <button type="button" class="btn btn-sm btn-outline" data-rev-rating="<?= $rt ?>"><?= $rt ?> ★</button>
                            <?php endfor; ?>
                        </div>
                        <input id="rev-search" type="search" class="form-control" placeholder="Cari MK, tutor, komentar..." style="width:220px; max-width:100%;">
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($reviews): ?>
                <div style="margin-bottom:0.65rem;">
                    <small id="rev-count" class="text-muted"></small>
                </div>
                <table id="rev-table" class="table" data-no-filter>
                    <thead>
                        <tr>
                            <th>Mata Kuliah &amp; Topik</th>
                            <th>Tutor</th>
                            <th>Rating</th>
                            <th>Komentar</th>
                            <th>Tanggal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reviews as $r): ?>
                            <tr data-rating="<?= (int) $r['rating'] ?>">
                                <td>
                                    <strong><?= htmlspecialchars($r['nama_mk'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                    <small class="text-muted"><?= htmlspecialchars($r['topik'], ENT_QUOTES, 'UTF-8') ?></small>
                                </td>
                                <td><?= htmlspecialchars($r['tutor'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td style="white-space:nowrap;"><?= str_repeat('⭐', (int) $r['rating']) ?> (<?= (int) $r['rating'] ?>)</td>
                                <td><?= htmlspecialchars($r['komentar'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td style="white-space:nowrap;"><?= date('d M Y', strtotime($r['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div id="rev-empty" hidden>
                    <?php
                    render_empty_state([
                        'icon'        => '🔍',
                        'title'       => 'Ulasan Tidak Ditemukan',
                        'description' => 'Coba ubah filter rating atau kata kunci pencarian.',
                        'compact'     => true,
                    ]);
                    ?>
                </div>
                <div id="rev-pager" class="admin-filter-pills" style="justify-content:center; margin-top:1rem;"></div>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '⭐',
                    'title'       => 'Belum Ada Ulasan',
                    'description' => 'Selesaikan sesi tutoring lalu bagikan pengalaman belajarmu untuk membantu mahasiswa lain.',
                    'cta_label'   => 'Lihat Sesi Saya',
                    'cta_url'     => 'bookings.php',
                    'compact'     => true,
                ]);
                ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($reviews): ?>
    <script src="<?= peers_base_url(); ?>/assets/js/pages/mahasiswa-reviews.js?v=<?= function_exists('peers_asset_ver') ? peers_asset_ver('assets/js/pages/mahasiswa-reviews.js') : 1; ?>"></script>
<?php endif; ?>
<?php require_once __DIR__ . '/../components/footer.php'; ?>