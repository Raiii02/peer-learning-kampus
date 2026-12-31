<?php
require_once __DIR__ . '/../config/config.php';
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

$pageTitle = 'Ulasan Saya - PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Ulasan Saya</h2>

        <?php if ($belum): ?>
            <div class="card" style="margin:1.5rem 0; overflow-x:auto;">
                <h3>⏳ Sesi Selesai Belum Diulas</h3>
                <table class="table">
                    <thead><tr><th>Mata Kuliah & Topik</th><th>Tutor</th><th>Tanggal</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($belum as $b): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($b['nama_mk']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($b['topik']) ?></small></td>
                                <td><?= htmlspecialchars($b['tutor']) ?></td>
                                <td><?= date('d M Y', strtotime($b['tanggal'])) ?></td>
                                <td><a href="booking-details.php?id=<?= (int) $b['id_sesi'] ?>" class="btn btn-primary btn-sm">Beri Ulasan</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div class="card" style="margin-top:1.5rem; overflow-x:auto;">
            <h3>⭐ Ulasan yang Sudah Diberikan</h3>
            <?php if ($reviews): ?>
                <table class="table">
                    <thead><tr><th>Mata Kuliah & Topik</th><th>Tutor</th><th>Rating</th><th>Komentar</th><th>Tanggal</th></tr></thead>
                    <tbody>
                        <?php foreach ($reviews as $r): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($r['nama_mk']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($r['topik']) ?></small></td>
                                <td><?= htmlspecialchars($r['tutor']) ?></td>
                                <td><?= str_repeat('⭐', (int) $r['rating']) ?> (<?= (int) $r['rating'] ?>)</td>
                                <td><?= htmlspecialchars($r['komentar'] ?? '-') ?></td>
                                <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Belum ada ulasan yang diberikan.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>
