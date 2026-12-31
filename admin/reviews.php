<?php
require_once __DIR__ . '/../config/config.php';
require_role('admin');

$rows = $conn->query("
    SELECT r.*, s.topik, m.nama_mk, p.nama AS peserta, u.nama AS tutor
    FROM Ulasan_Sesi r
    JOIN Sesi_Tutoring s ON s.id_sesi = r.id_sesi
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users p ON p.id_user = s.id_peserta
    JOIN Users u ON u.id_user = t.id_user
    ORDER BY r.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$avg = $conn->query("SELECT AVG(rating) FROM Ulasan_Sesi")->fetch_row()[0];

$pageTitle = 'Ulasan Sesi - Admin PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Ulasan Sesi (Rata-rata: ⭐ <?= $avg ? number_format((float) $avg, 2) : '-' ?>)</h2>
        <div class="card" style="overflow-x:auto; margin-top:1.5rem;">
            <?php if ($rows): ?>
                <table class="table">
                    <thead><tr><th>Mata Kuliah & Topik</th><th>Peserta</th><th>Tutor</th><th>Rating</th><th>Komentar</th><th>Tanggal</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($r['nama_mk']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($r['topik']) ?></small></td>
                                <td><?= htmlspecialchars($r['peserta']) ?></td>
                                <td><?= htmlspecialchars($r['tutor']) ?></td>
                                <td><?= str_repeat('⭐', (int) $r['rating']) ?> (<?= (int) $r['rating'] ?>)</td>
                                <td><?= htmlspecialchars($r['komentar'] ?? '-') ?></td>
                                <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Belum ada ulasan sesi.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>
