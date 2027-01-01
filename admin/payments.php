<?php
require_once __DIR__ . '/../config/config.php';
require_role('admin');

$summary = $conn->query("
    SELECT COUNT(*) AS total_tx,
           COALESCE(SUM(CASE WHEN status = 'Lunas' THEN jumlah ELSE 0 END), 0) AS total_lunas,
           COALESCE(SUM(CASE WHEN status = 'Lunas' THEN jumlah_tutor ELSE 0 END), 0) AS total_tutor,
           COALESCE(SUM(CASE WHEN status = 'Lunas' THEN jumlah_komisi ELSE 0 END), 0) AS total_komisi
    FROM Pembayaran
")->fetch_assoc();

$rows = $conn->query("
    SELECT p.*, s.topik, m.nama_mk, pes.nama AS peserta, tut.nama AS tutor
    FROM Pembayaran p
    JOIN Sesi_Tutoring s ON s.id_sesi = p.id_sesi
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users pes ON pes.id_user = s.id_peserta
    JOIN Users tut ON tut.id_user = t.id_user
    ORDER BY p.waktu_dibuat DESC
")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Pembayaran - Admin PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Log Pembayaran</h2>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:1rem; margin:1.5rem 0;">
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= (int) $summary['total_tx'] ?></div>
                    <div class="stat-label">Total Transaksi</div>
                </div>
            </div>
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= rupiah($summary['total_lunas']) ?></div>
                    <div class="stat-label">Total Lunas</div>
                </div>
            </div>
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= rupiah($summary['total_tutor']) ?></div>
                    <div class="stat-label">Hak Tutor (100%)</div>
                </div>
            </div>
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= rupiah($summary['total_komisi']) ?></div>
                    <div class="stat-label">Komisi Platform (0%)</div>
                </div>
            </div>
        </div>
        <div class="card" style="overflow-x:auto;">
            <?php if ($rows): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Sesi & MK</th>
                            <th>Peserta → Tutor</th>
                            <th>Metode</th>
                            <th>Jumlah</th>
                            <th>Status</th>
                            <th>Waktu Bayar</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><code><?= htmlspecialchars($r['order_id']) ?></code><br><small class="text-muted"><?= htmlspecialchars($r['gateway']) ?></small></td>
                                <td><strong><?= htmlspecialchars($r['nama_mk']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($r['topik']) ?></small></td>
                                <td><?= htmlspecialchars($r['peserta']) ?> → <?= htmlspecialchars($r['tutor']) ?></td>
                                <td><?= ($r['status'] === 'Menunggu' && $r['metode'] === 'Midtrans Snap') ? '<span class="text-muted">Belum dipilih</span>' : htmlspecialchars($r['metode']) ?></td>
                                <td><strong><?= rupiah($r['jumlah']) ?></strong></td>
                                <td><span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span></td>
                                <td><?= $r['waktu_bayar'] ? date('d M Y H:i', strtotime($r['waktu_bayar'])) : '-' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Belum ada transaksi pembayaran.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>