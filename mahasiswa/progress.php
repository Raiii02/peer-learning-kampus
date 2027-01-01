<?php
require_once __DIR__ . '/../config/config.php';
require_role('mahasiswa');

$uid = (int) $_SESSION['user_id'];
$st  = $conn->prepare("
    SELECT h.*, s.topik, m.nama_mk, u.nama AS tutor
    FROM Hasil_Belajar h
    JOIN Sesi_Tutoring s ON s.id_sesi = h.id_sesi
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users u ON u.id_user = t.id_user
    WHERE s.id_peserta = ?
    ORDER BY h.tanggal DESC, FIELD(h.tahap,'Sesudah','Sebelum')
");
$st->execute([$uid]);
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$sebelum = array_column(array_filter($rows, fn($r) => $r['tahap'] === 'Sebelum'), 'nilai');
$sesudah = array_column(array_filter($rows, fn($r) => $r['tahap'] === 'Sesudah'), 'nilai');
$avgSeb  = $sebelum ? array_sum($sebelum) / count($sebelum) : null;
$avgSes  = $sesudah ? array_sum($sesudah) / count($sesudah) : null;

$pageTitle = 'Hasil Belajar - PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Perkembangan Hasil Belajar</h2>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:1rem; margin:1.5rem 0;">
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= $avgSeb !== null ? number_format($avgSeb, 1) : '-' ?></div>
                    <div class="stat-label">Rata-rata Sebelum</div>
                </div>
            </div>
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= $avgSes !== null ? number_format($avgSes, 1) : '-' ?></div>
                    <div class="stat-label">Rata-rata Sesudah</div>
                </div>
            </div>
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= ($avgSeb !== null && $avgSes !== null) ? sprintf('%+.1f', $avgSes - $avgSeb) : '-' ?></div>
                    <div class="stat-label">Perubahan Nilai</div>
                </div>
            </div>
        </div>
        <div class="card" style="overflow-x:auto;">
            <?php if ($rows): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Mata Kuliah & Topik</th>
                            <th>Tahap</th>
                            <th>Asesmen</th>
                            <th>Nilai</th>
                            <th>Sesi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><?= date('d M Y', strtotime($r['tanggal'])) ?></td>
                                <td><strong><?= htmlspecialchars($r['nama_mk']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($r['topik']) ?> · <?= htmlspecialchars($r['tutor']) ?></small></td>
                                <td><span class="badge <?= $r['tahap'] === 'Sesudah' ? 'badge-success' : 'badge-warning' ?>"><?= htmlspecialchars($r['tahap']) ?></span></td>
                                <td><?= htmlspecialchars($r['jenis_asesmen']) ?></td>
                                <td><strong><?= number_format((float) $r['nilai'], 1) ?></strong> / 100</td>
                                <td><a href="booking-details.php?id=<?= (int) $r['id_sesi'] ?>" class="btn btn-outline btn-sm">Detail</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Belum ada catatan hasil belajar.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>