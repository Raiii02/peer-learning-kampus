<?php
require_once __DIR__ . '/../config/config.php';
require_role('admin');

$statuses = ['Menunggu', 'Menunggu Pembayaran', 'Dibayar', 'Diterima', 'Ditolak', 'Selesai', 'Dibatalkan'];
$rows = $conn->query("
    SELECT s.*, j.tanggal, j.jam_mulai, j.jam_selesai, j.metode, m.nama_mk, p.nama AS peserta, u.nama AS tutor
    FROM Sesi_Tutoring s
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users p ON p.id_user = s.id_peserta
    JOIN Users u ON u.id_user = t.id_user
    ORDER BY s.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Sesi Tutoring - Admin PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Semua Sesi Tutoring</h2>
        <div class="card admin-filter-bar" data-client-filter="#tbl-admin-bookings">
            <div class="admin-filter-pills">
                <button type="button" class="btn btn-sm btn-primary" data-status="">Semua</button>
                <?php foreach ($statuses as $v): ?>
                    <button type="button" class="btn btn-sm btn-outline" data-status="<?= htmlspecialchars($v) ?>"><?= htmlspecialchars($v) ?></button>
                <?php endforeach; ?>
            </div>
            <div style="display:flex; align-items:center; gap:0.75rem; flex-wrap:wrap;">
                <input type="search" data-cf-search class="form-control" placeholder="Cari ..." style="width:230px; padding:0.42rem 0.85rem !important; font-size:0.85rem;">
                <small data-cf-count class="text-muted"></small>
            </div>
        </div>
        <div class="card" style="overflow-x:auto;">
            <?php if ($rows): ?>
                <table id="tbl-admin-bookings" class="table" data-no-filter>
                    <thead>
                        <tr>
                            <th>NO</th>
                            <th>Mata Kuliah &amp; Topik</th>
                            <th>Peserta</th>
                            <th>Tutor</th>
                            <th>Jadwal</th>
                            <th>Tarif</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr data-s="<?= htmlspecialchars($r['status']) ?>">
                                <td data-cf-no></td>
                                <td><strong><?= htmlspecialchars($r['nama_mk']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($r['topik']) ?></small></td>
                                <td><?= htmlspecialchars($r['peserta']) ?></td>
                                <td><?= htmlspecialchars($r['tutor']) ?></td>
                                <td><?= date('d M Y', strtotime($r['tanggal'])) ?>, <?= substr($r['jam_mulai'], 0, 5) ?>–<?= substr($r['jam_selesai'], 0, 5) ?><br><small class="text-muted"><?= htmlspecialchars($r['metode']) ?></small></td>
                                <td><?= $r['tarif_saat_booking'] > 0 ? rupiah($r['tarif_saat_booking']) : 'Gratis' ?></td>
                                <td><span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted" style="text-align:center; padding:2rem 1rem; margin:0;">Belum ada sesi tutoring.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>