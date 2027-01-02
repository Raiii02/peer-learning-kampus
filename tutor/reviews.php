<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../components/empty-state.php';
require_role('mahasiswa');

$uid = (int) $_SESSION['user_id'];
$st  = $conn->prepare("
    SELECT r.*, s.topik, m.nama_mk, p.nama AS peserta
    FROM Ulasan_Sesi r
    JOIN Sesi_Tutoring s ON s.id_sesi = r.id_sesi
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users p ON p.id_user = s.id_peserta
    WHERE t.id_user = ?
    ORDER BY r.created_at DESC
");
$st->execute([$uid]);
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$avg = $rows ? array_sum(array_column($rows, 'rating')) / count($rows) : 0;

$pageTitle = 'Ulasan Diterima - Tutor PEERS';
$navTitle  = 'Ulasan Diterima';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Ulasan Diterima (⭐ <?= $avg ? number_format($avg, 1) : '-' ?> · <?= count($rows) ?> ulasan)</h2>
        <div class="card" style="overflow-x:auto; margin-top:1.5rem;">
            <?php if ($rows): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Peserta</th>
                            <th>Mata Kuliah &amp; Topik</th>
                            <th>Rating</th>
                            <th>Komentar</th>
                            <th>Tanggal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($r['peserta'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td>
                                    <?= htmlspecialchars($r['nama_mk'], ENT_QUOTES, 'UTF-8') ?><br>
                                    <small class="text-muted"><?= htmlspecialchars($r['topik'], ENT_QUOTES, 'UTF-8') ?></small>
                                </td>
                                <td><?= str_repeat('⭐', (int) $r['rating']) ?> (<?= (int) $r['rating'] ?>)</td>
                                <td><?= htmlspecialchars(!empty($r['komentar']) ? $r['komentar'] : '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '⭐',
                    'title'       => 'Belum Ada Ulasan',
                    'description' => 'Ulasan dari peserta setelah sesi tutoring selesai akan tampil di sini.',
                    'compact'     => true,
                ]);
                ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>