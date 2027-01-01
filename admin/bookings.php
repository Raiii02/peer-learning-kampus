<?php
require_once __DIR__ . '/../config/config.php';
require_role('admin');

$filter = $_GET['status'] ?? '';
$params = [];
$where  = '';
$valid  = ['Menunggu', 'Menunggu Pembayaran', 'Dibayar', 'Diterima', 'Ditolak', 'Selesai', 'Dibatalkan'];
if (in_array($filter, $valid, true)) {
    $where    = 'WHERE s.status = ?';
    $params[] = $filter;
}

$st = $conn->prepare("
    SELECT s.*, j.tanggal, j.jam_mulai, j.jam_selesai, j.metode, m.nama_mk, p.nama AS peserta, u.nama AS tutor
    FROM Sesi_Tutoring s
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users p ON p.id_user = s.id_peserta
    JOIN Users u ON u.id_user = t.id_user
    $where
    ORDER BY s.created_at DESC
");
$st->execute($params);
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Sesi Tutoring - Admin PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; margin-bottom:1.5rem;">
            <h2>Semua Sesi Tutoring</h2>
            <div style="display:flex; gap:0.4rem; flex-wrap:wrap;">
                <a href="bookings.php" class="btn btn-sm <?= $filter === '' ? 'btn-primary' : 'btn-outline' ?>">Semua</a>
                <?php foreach ($valid as $v): ?>
                    <a href="bookings.php?status=<?= urlencode($v) ?>" class="btn btn-sm <?= $filter === $v ? 'btn-primary' : 'btn-outline' ?>"><?= $v ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="card" style="overflow-x:auto;">
            <?php if ($rows): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Mata Kuliah & Topik</th>
                            <th>Peserta</th>
                            <th>Tutor</th>
                            <th>Jadwal</th>
                            <th>Tarif</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td>#<?= (int) $r['id_sesi'] ?></td>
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
                <p class="text-muted">Belum ada sesi tutoring.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>