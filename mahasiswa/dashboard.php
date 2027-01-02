<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../components/empty-state.php';
require_role('mahasiswa');

$uid = (int) $_SESSION['user_id'];

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total,
           COALESCE(SUM(s.status IN ('Menunggu','Menunggu Pembayaran','Dibayar')), 0) AS menunggu,
           COALESCE(SUM(s.status = 'Diterima' AND j.tanggal >= CURDATE()), 0) AS mendatang,
           COALESCE(SUM(s.status = 'Selesai'), 0) AS selesai
    FROM Sesi_Tutoring s
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    WHERE s.id_peserta = ?
");
$stmt->execute([$uid]);
$angka = $stmt->get_result()->fetch_assoc();

$stmt = $conn->prepare("
    SELECT s.id_sesi, s.topik, s.status, j.tanggal, j.jam_mulai, j.metode, m.nama_mk, u.nama AS tutor
    FROM Sesi_Tutoring s
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users u ON u.id_user = t.id_user
    WHERE s.id_peserta = ?
    ORDER BY s.created_at DESC
    LIMIT 5
");
$stmt->execute([$uid]);
$sesi = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare("
    SELECT t.id_tutor_mk, u.id_user AS id_tutor, u.nama, m.nama_mk, t.tarif_per_jam,
           AVG(r.rating) AS rating, COUNT(r.id_ulasan_sesi) AS ulasan,
           (SELECT COUNT(*)
            FROM Jadwal_Tutor jt
            WHERE jt.id_tutor_mk = t.id_tutor_mk
              AND jt.status_slot = 'Tersedia'
              AND TIMESTAMP(jt.tanggal, jt.jam_mulai) > NOW()) AS slot_tersedia
    FROM Tutor_Mata_Kuliah t
    JOIN Users u ON u.id_user = t.id_user
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    LEFT JOIN Jadwal_Tutor j ON j.id_tutor_mk = t.id_tutor_mk
    LEFT JOIN Sesi_Tutoring s ON s.id_jadwal = j.id_jadwal
    LEFT JOIN Ulasan_Sesi r ON r.id_sesi = s.id_sesi
    WHERE t.status_verifikasi = 'Disetujui' AND u.status_akun = 'Aktif' AND u.id_user <> ?
    GROUP BY t.id_tutor_mk, u.id_user, u.nama, m.nama_mk, t.tarif_per_jam
    ORDER BY rating DESC, ulasan DESC
    LIMIT 3
");
$stmt->execute([$uid]);
$tutor = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Dashboard - PEERS';
require_once __DIR__ . '/../components/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>

    <div class="dashboard-main">
        <h2>Halo, <?= htmlspecialchars($_SESSION['user_name'] ?? 'Mahasiswa', ENT_QUOTES, 'UTF-8') ?></h2>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin: 1.5rem 0;">
            <?php foreach (['total' => 'Total Booking', 'menunggu' => 'Menunggu Bayar / Konfirmasi', 'mendatang' => 'Sesi Mendatang', 'selesai' => 'Selesai'] as $k => $label): ?>
                <div class="card stat-card">
                    <div>
                        <div class="stat-value"><?= (int) ($angka[$k] ?? 0) ?></div>
                        <div class="stat-label"><?= $label ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card" style="margin-bottom: 2rem; overflow-x: auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
                <h3>Sesi Terbaru</h3>
            </div>
            <?php if ($sesi): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Mata Kuliah</th>
                            <th>Topik</th>
                            <th>Tutor</th>
                            <th>Jadwal</th>
                            <th>Metode</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sesi as $s): ?>
                            <tr>
                                <td><?= htmlspecialchars($s['nama_mk'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($s['topik'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($s['tutor'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= date('d M Y', strtotime($s['tanggal'])) ?>, <?= substr($s['jam_mulai'], 0, 5) ?></td>
                                <td><?= htmlspecialchars($s['metode'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><span class="badge <?= status_badge_class($s['status']) ?>"><?= htmlspecialchars($s['status'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><a href="booking-details.php?id=<?= (int) $s['id_sesi'] ?>" class="btn btn-outline btn-sm">Detail</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '📅',
                    'title'       => 'Belum Ada Sesi Tutoring',
                    'description' => 'Yuk mulai belajar bareng tutor sebaya sesuai mata kuliah yang kamu butuhkan.',
                    'cta_label'   => 'Cari Tutor Sekarang',
                    'cta_url'     => 'tutors.php',
                ]);
                ?>
            <?php endif; ?>
        </div>

        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
                <h3>Rekomendasi Tutor</h3>
                <a href="tutors.php" class="btn btn-outline btn-sm">Semua Tutor</a>
            </div>
            <?php if ($tutor): ?>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
                    <?php foreach ($tutor as $t): ?>
                        <div class="card">
                            <strong><?= htmlspecialchars($t['nama'], ENT_QUOTES, 'UTF-8') ?></strong>
                            <p class="text-muted"><?= htmlspecialchars($t['nama_mk'], ENT_QUOTES, 'UTF-8') ?></p>
                            <p>⭐ <?= $t['rating'] ? number_format((float) $t['rating'], 1) : '-' ?> (<?= (int) $t['ulasan'] ?>)</p>
                            <p><?= $t['tarif_per_jam'] > 0 ? rupiah($t['tarif_per_jam']) . '/jam' : 'Gratis' ?></p>
                            <?php if ((int) ($t['slot_tersedia'] ?? 0) > 0): ?>
                                <a href="booking.php?id=<?= (int) $t['id_tutor_mk'] ?>" class="btn btn-primary btn-sm" style="margin-top:0.5rem;">
                                    Booking (<?= (int) $t['slot_tersedia'] ?>)
                                </a>
                            <?php else: ?>
                                <button type="button" class="btn btn-outline btn-sm" disabled style="margin-top:0.5rem; opacity:0.55; cursor:not-allowed;">
                                    Belum Ada Jadwal
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '🎓',
                    'title'       => 'Belum Ada Rekomendasi Tutor',
                    'description' => 'Punya nilai bagus di mata kuliah tertentu? Bantu temanmu dengan mendaftar jadi tutor.',
                    'cta_label'   => 'Daftar Jadi Tutor',
                    'cta_url'     => 'daftar-tutor.php',
                    'cta_class'   => 'btn btn-outline btn-sm',
                ]);
                ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../components/footer.php'; ?>