<?php
require_once __DIR__ . '/../config/config.php';
require_role('admin');

$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_tutor_mk'])) {
    verify_csrf();
    $idTutorMk = (int) $_POST['id_tutor_mk'];
    $aksi      = $_POST['aksi'] ?? '';
    $alasan    = trim($_POST['alasan'] ?? '');

    if ($aksi === 'tolak' && $alasan === '') {
        $_SESSION['flash']['error'] = 'Isi alasan penolakan dulu.';
    } elseif ($aksi === 'setuju' || $aksi === 'tolak') {
        $status = $aksi === 'setuju' ? 'Disetujui' : 'Ditolak';
        $alasan = $aksi === 'tolak' ? mb_substr($alasan, 0, 255) : null;

        $stmt = $conn->prepare("UPDATE Tutor_Mata_Kuliah SET status_verifikasi = ?, alasan_penolakan = ?, id_admin = ?, tanggal_verifikasi = NOW() WHERE id_tutor_mk = ? AND status_verifikasi = 'Menunggu'");
        $stmt->execute([$status, $alasan, $_SESSION['user_id'], $idTutorMk]);

        if ($stmt->affected_rows > 0) {
            $judul = 'Pengajuan tutor ' . strtolower($status);
            $pesan = $aksi === 'setuju' ? 'Pengajuan tutor kamu sudah disetujui. Sekarang kamu sudah bisa membuka jadwal mengajar!' : "Alasan: $alasan";
            $notif = $conn->prepare("INSERT INTO Notifikasi (id_user, judul, pesan) SELECT id_user, ?, ? FROM Tutor_Mata_Kuliah WHERE id_tutor_mk = ?");
            $notif->execute([$judul, $pesan, $idTutorMk]);
            $_SESSION['flash']['success'] = $judul . '.';
        }
    }
    header('Location: dashboard.php');
    exit;
}

$hitung = [
    'Total User'         => ['👥', "SELECT COUNT(*) FROM Users"],
    'Mahasiswa'          => ['🎓', "SELECT COUNT(*) FROM Users WHERE role = 'Mahasiswa'"],
    'Tutor Aktif'        => ['👨‍🏫', "SELECT COUNT(DISTINCT id_user) FROM Tutor_Mata_Kuliah WHERE status_verifikasi = 'Disetujui'"],
    'Pengajuan Tutor'    => ['⏳', "SELECT COUNT(*) FROM Tutor_Mata_Kuliah WHERE status_verifikasi = 'Menunggu'"],
    'Akun Nonaktif'      => ['🚫', "SELECT COUNT(*) FROM Users WHERE status_akun = 'Nonaktif'"],
    'Mata Kuliah'        => ['📚', "SELECT COUNT(*) FROM Mata_Kuliah"],
    'Total Sesi'         => ['📅', "SELECT COUNT(*) FROM Sesi_Tutoring"],
    'Sesi Selesai'       => ['✅', "SELECT COUNT(*) FROM Sesi_Tutoring WHERE status = 'Selesai'"],
    'Ulasan'             => ['⭐', "SELECT COUNT(*) FROM Ulasan_Sesi"],
    'Materi Menunggu'    => ['📄', "SELECT COUNT(*) FROM Materi WHERE status = 'Menunggu'"],
    'Penarikan Diajukan' => ['💰', "SELECT COUNT(*) FROM Penarikan WHERE status IN ('Diajukan','Diproses')"],
];
foreach ($hitung as $label => $h) {
    $hitung[$label][1] = (int) $conn->query($h[1])->fetch_row()[0];
}

$antrean = $conn->query("
    SELECT t.id_tutor_mk, t.nilai_mk, t.tanggal_daftar, u.nama, u.email, u.prodi, m.nama_mk
    FROM Tutor_Mata_Kuliah t
    JOIN Users u ON u.id_user = t.id_user
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    WHERE t.status_verifikasi = 'Menunggu'
    ORDER BY t.tanggal_daftar
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

$sesi = $conn->query("
    SELECT s.id_sesi, s.status, j.tanggal, m.nama_mk, p.nama AS peserta, u.nama AS tutor
    FROM Sesi_Tutoring s
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users p ON p.id_user = s.id_peserta
    JOIN Users u ON u.id_user = t.id_user
    ORDER BY s.created_at DESC
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Dashboard Admin - PEERS';
require_once __DIR__ . '/../components/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>

    <div class="dashboard-main">
        <h2>Halo, <?= htmlspecialchars($_SESSION['admin_name'] ?? $_SESSION['user_name'] ?? 'Admin') ?></h2>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin: 1.5rem 0 2rem;">
            <?php foreach ($hitung as $label => [$ikon, $angka]): ?>
                <div class="card stat-card">
                    <span class="stat-icon"><?= $ikon ?></span>
                    <div>
                        <div class="stat-value"><?= $angka ?></div>
                        <div class="stat-label"><?= $label ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card" style="margin-bottom: 2rem; overflow-x: auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
                <h3>Antrean Pengajuan Tutor</h3>
                <a href="tutors.php" class="btn btn-outline btn-sm">Lihat Semua</a>
            </div>
            <?php if ($antrean): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Prodi</th>
                            <th>Mata Kuliah</th>
                            <th>Nilai</th>
                            <th>Diajukan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($antrean as $a): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($a['nama']) ?></strong><br><span class="text-muted"><?= htmlspecialchars($a['email']) ?></span></td>
                                <td><?= htmlspecialchars($a['prodi'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($a['nama_mk']) ?></td>
                                <td><?= htmlspecialchars($a['nilai_mk']) ?></td>
                                <td><?= date('d M Y', strtotime($a['tanggal_daftar'])) ?></td>
                                <td>
                                    <a href="khs.php?id=<?= (int) $a['id_tutor_mk'] ?>" target="_blank" class="btn btn-outline btn-sm">Lihat KHS</a>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                        <input type="hidden" name="id_tutor_mk" value="<?= (int) $a['id_tutor_mk'] ?>">
                                        <button type="submit" name="aksi" value="setuju" class="btn btn-success btn-sm">Approve</button>
                                        <input type="text" name="alasan" class="form-control" maxlength="255" onkeydown="if (event.key === 'Enter') event.preventDefault();" placeholder="Alasan jika ditolak" style="display: inline-block; width: 170px;">
                                        <button type="submit" name="aksi" value="tolak" class="btn btn-danger btn-sm">Tolak</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Belum ada pengajuan tutor menunggu.</p>
            <?php endif; ?>
        </div>

        <div class="card" style="overflow-x: auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
                <h3>Sesi Terbaru</h3>
                <a href="bookings.php" class="btn btn-outline btn-sm">Lihat Semua</a>
            </div>
            <?php if ($sesi): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Mata Kuliah</th>
                            <th>Peserta</th>
                            <th>Tutor</th>
                            <th>Tanggal</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sesi as $s): ?>
                            <tr>
                                <td>#<?= (int) $s['id_sesi'] ?></td>
                                <td><?= htmlspecialchars($s['nama_mk']) ?></td>
                                <td><?= htmlspecialchars($s['peserta']) ?></td>
                                <td><?= htmlspecialchars($s['tutor']) ?></td>
                                <td><?= date('d M Y', strtotime($s['tanggal'])) ?></td>
                                <td><span class="badge <?= status_badge_class($s['status']) ?>"><?= htmlspecialchars($s['status']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Belum ada sesi.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../components/footer.php'; ?>