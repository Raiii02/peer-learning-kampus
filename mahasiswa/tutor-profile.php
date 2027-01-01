<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';

check_session_timeout();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'mahasiswa') {
    header('Location: ../index.php');
    exit;
}

$uid = (int) $_SESSION['user_id'];
$idTutor = (int) ($_GET['id'] ?? 0);

if ($idTutor <= 0 || $idTutor === $uid) {
    header('Location: tutors.php');
    exit;
}

// Ambil data profil tutor
$stmt = $conn->prepare("
    SELECT id_user, nama, email, prodi, angkatan, foto_profil
    FROM Users
    WHERE id_user = ?
      AND role = 'Mahasiswa'
      AND status_akun = 'Aktif'
");
$stmt->bind_param('i', $idTutor);
$stmt->execute();

$tutor = $stmt->get_result()->fetch_assoc();

if (!$tutor) {
    header('Location: tutors.php');
    exit;
}

// Ambil seluruh mata kuliah tutor yang sudah disetujui
$stmt = $conn->prepare("
    SELECT
        t.id_tutor_mk,
        t.nilai_mk,
        t.tarif_per_jam,
        m.kode_mk,
        m.nama_mk,
        COALESCE(r.rating, 0) AS rating,
        COALESCE(r.ulasan, 0) AS ulasan
    FROM Tutor_Mata_Kuliah t
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    LEFT JOIN (
        SELECT
            j.id_tutor_mk,
            AVG(u.rating) AS rating,
            COUNT(u.id_ulasan_sesi) AS ulasan
        FROM Jadwal_Tutor j
        JOIN Sesi_Tutoring s ON s.id_jadwal = j.id_jadwal
        JOIN Ulasan_Sesi u ON u.id_sesi = s.id_sesi
        GROUP BY j.id_tutor_mk
    ) r ON r.id_tutor_mk = t.id_tutor_mk
    WHERE t.id_user = ?
      AND t.status_verifikasi = 'Disetujui'
    ORDER BY m.nama_mk
");
$stmt->bind_param('i', $idTutor);
$stmt->execute();
$matkulTutor = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

if (!$matkulTutor) {
    header('Location: tutors.php');
    exit;
}

// Ambil jadwal tersedia dari seluruh mata kuliah tutor
$stmt = $conn->prepare("
    SELECT
        j.tanggal,
        j.jam_mulai,
        j.jam_selesai,
        j.metode,
        m.nama_mk
    FROM Jadwal_Tutor j
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    WHERE t.id_user = ?
      AND t.status_verifikasi = 'Disetujui'
      AND j.status_slot = 'Tersedia'
      AND TIMESTAMP(j.tanggal, j.jam_mulai) > NOW()
    ORDER BY j.tanggal, j.jam_mulai
");
$stmt->bind_param('i', $idTutor);
$stmt->execute();
$jadwalTutor = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Profil Tutor - PEERS';
$navTitle = 'Profil Tutor';

require_once __DIR__ . '/../components/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>

    <div class="dashboard-main">

        <a href="tutors.php" class="btn btn-outline" style="margin-bottom:1rem;">
            &larr; Kembali ke Cari Tutor
        </a>

        <!-- Profil Tutor -->
        <div class="card" style="padding:2rem; margin-bottom:1.5rem;">
            <div style="display:flex; align-items:center; gap:1.5rem; flex-wrap:wrap;">

                <?php
                $tutorPhotoPath = !empty($tutor['foto_profil']) ? dirname(__DIR__) . '/' . ltrim($tutor['foto_profil'], '/') : '';
                $tutorPhotoUrl  = ($tutorPhotoPath !== '' && is_file($tutorPhotoPath)) ? '../' . ltrim($tutor['foto_profil'], '/') : '';
                ?>
                <div style="
                    width:90px;
                    height:90px;
                    min-width:90px;
                    border-radius:50%;
                    border:3px solid var(--primary-color);
                    overflow:hidden;
                    display:flex;
                    align-items:center;
                    justify-content:center;
                    font-size:2.5rem;
                    font-weight:700;
                    color:var(--text-main);
                ">
                    <?php if ($tutorPhotoUrl !== ''): ?>
                        <img src="<?= htmlspecialchars($tutorPhotoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($tutor['nama'], ENT_QUOTES, 'UTF-8') ?>" style="width:100%; height:100%; object-fit:cover; display:block;">
                    <?php else: ?>
                        <?= htmlspecialchars(strtoupper(substr($tutor['nama'], 0, 1))) ?>
                    <?php endif; ?>
                </div>

                <div>
                    <h2 style="margin-bottom:0.5rem;">
                        <?= htmlspecialchars($tutor['nama']) ?>
                    </h2>

                    <p class="text-muted" style="margin-bottom:0.25rem;">
                        <?= htmlspecialchars($tutor['prodi'] ?? '-') ?>
                    </p>

                    <p class="text-muted">
                        Angkatan <?= htmlspecialchars($tutor['angkatan'] ?? '-') ?>
                    </p>
                </div>

            </div>
        </div>

        <!-- Mata Kuliah -->
        <div class="card" style="padding:1.5rem; margin-bottom:1.5rem;">
            <h3 style="margin-bottom:1rem;">Mata Kuliah yang Diajar</h3>

            <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:1rem;">

                <?php foreach ($matkulTutor as $mk): ?>
                    <div style="
                        border:1px solid var(--border-color);
                        border-radius:12px;
                        padding:1rem;
                    ">

                        <h4>
                            <?= htmlspecialchars($mk['nama_mk']) ?>
                        </h4>

                        <p class="text-muted" style="font-size:0.85rem;">
                            <?= htmlspecialchars($mk['kode_mk']) ?>
                        </p>

                        <p style="margin-top:0.5rem;">
                            Nilai:
                            <strong><?= htmlspecialchars($mk['nilai_mk']) ?></strong>
                        </p>

                        <p>
                            <span style="color:var(--warning-color); font-weight:700;">
                                ★ <?= number_format((float)$mk['rating'], 1) ?>
                            </span>
                            <span class="text-muted">
                                (<?= (int)$mk['ulasan'] ?> ulasan)
                            </span>
                        </p>

                        <p style="font-weight:700; margin:0.75rem 0;">
                            <?= (float)$mk['tarif_per_jam'] > 0
                                ? 'Rp' . number_format((float)$mk['tarif_per_jam'], 0, ',', '.') . '/jam'
                                : 'Gratis' ?>
                        </p>

                        <a href="booking.php?id=<?= (int)$mk['id_tutor_mk'] ?>"
                            class="btn btn-primary"
                            style="width:100%;">
                            Booking Sesi
                        </a>

                    </div>
                <?php endforeach; ?>

            </div>
        </div>

        <!-- Jadwal Tersedia -->
        <div class="card" style="padding:1.5rem;">
            <h3 style="margin-bottom:1rem;">Jadwal Tersedia</h3>

            <?php if ($jadwalTutor): ?>

                <div style="overflow-x:auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Mata Kuliah</th>
                                <th>Tanggal</th>
                                <th>Waktu</th>
                                <th>Metode</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($jadwalTutor as $j): ?>
                                <tr>
                                    <td><?= htmlspecialchars($j['nama_mk']) ?></td>

                                    <td>
                                        <?= date('d M Y', strtotime($j['tanggal'])) ?>
                                    </td>

                                    <td>
                                        <?= substr($j['jam_mulai'], 0, 5) ?>
                                        -
                                        <?= substr($j['jam_selesai'], 0, 5) ?>
                                    </td>

                                    <td><?= htmlspecialchars($j['metode']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php else: ?>

                <p class="text-muted">
                    Belum ada jadwal tutoring yang tersedia.
                </p>

            <?php endif; ?>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/../components/footer.php'; ?>