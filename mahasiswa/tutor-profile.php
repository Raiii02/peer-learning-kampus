<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../components/empty-state.php';

check_session_timeout();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'mahasiswa') {
    header('Location: ../index.php');
    exit;
}

$uid     = (int) $_SESSION['user_id'];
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

$stmt = $conn->prepare("
    SELECT
        t.id_tutor_mk,
        t.nilai_mk,
        t.tarif_per_jam,
        m.kode_mk,
        m.nama_mk,
        COALESCE(r.rating, 0) AS rating,
        COALESCE(r.ulasan, 0) AS ulasan,
        (SELECT COUNT(*)
         FROM Jadwal_Tutor jt
         WHERE jt.id_tutor_mk = t.id_tutor_mk
           AND jt.status_slot = 'Tersedia'
           AND TIMESTAMP(jt.tanggal, jt.jam_mulai) > NOW()) AS slot_tersedia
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

$hasTopikCol = false;
$topikCheck = $conn->query("SHOW COLUMNS FROM Jadwal_Tutor LIKE 'topik'");
if ($topikCheck && $topikCheck->num_rows > 0) {
    $hasTopikCol = true;
}
$hasDeskCol = false;
$deskCheck = $conn->query("SHOW COLUMNS FROM Jadwal_Tutor LIKE 'deskripsi_topik'");
if ($deskCheck && $deskCheck->num_rows > 0) {
    $hasDeskCol = true;
}
$topikSel = $hasTopikCol ? 'j.topik,' : "'' AS topik,";
$deskSel  = $hasDeskCol ? 'j.deskripsi_topik,' : 'NULL AS deskripsi_topik,';

$stmt = $conn->prepare("
    SELECT
        j.tanggal,
        j.jam_mulai,
        j.jam_selesai,
        j.metode,
        {$topikSel}
        {$deskSel}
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

$stmt = $conn->prepare("
    SELECT r.rating, r.komentar, r.created_at, p.nama AS peserta, m.nama_mk
    FROM Ulasan_Sesi r
    JOIN Sesi_Tutoring s ON s.id_sesi = r.id_sesi
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users p ON p.id_user = s.id_peserta
    WHERE t.id_user = ?
    ORDER BY r.created_at DESC
    LIMIT 50
");
$stmt->bind_param('i', $idTutor);
$stmt->execute();
$ulasanList = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Profil Tutor - PEERS';
$navTitle  = 'Profil Tutor';
require_once __DIR__ . '/../components/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>

    <div class="dashboard-main">
        <a href="tutors.php" class="btn btn-outline btn-sm" style="margin-bottom:1rem;">
            &larr; Kembali ke Cari Tutor
        </a>

        <!-- Profil Tutor -->
        <div class="card" style="padding:2rem; margin-bottom:1.5rem;">
            <div style="display:flex; align-items:center; gap:1.5rem; flex-wrap:wrap;">
                <?php
                $tutorPhotoPath = !empty($tutor['foto_profil']) ? dirname(__DIR__) . '/' . ltrim($tutor['foto_profil'], '/') : '';
                $tutorPhotoUrl  = ($tutorPhotoPath !== '' && is_file($tutorPhotoPath)) ? '../' . ltrim($tutor['foto_profil'], '/') : '';
                ?>
                <div style="width:90px; height:90px; min-width:90px; border-radius:50%; border:3px solid var(--primary-color); overflow:hidden; display:flex; align-items:center; justify-content:center; font-size:2.5rem; font-weight:700; color:var(--text-main);">
                    <?php if ($tutorPhotoUrl !== ''): ?>
                        <img src="<?= htmlspecialchars($tutorPhotoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($tutor['nama'], ENT_QUOTES, 'UTF-8') ?>" style="width:100%; height:100%; object-fit:cover; display:block;">
                    <?php else: ?>
                        <?= htmlspecialchars(strtoupper(substr($tutor['nama'], 0, 1)), ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                </div>

                <div>
                    <h2 style="margin-bottom:0.35rem;"><?= htmlspecialchars($tutor['nama'], ENT_QUOTES, 'UTF-8') ?></h2>
                    <p class="text-muted" style="margin:0 0 0.2rem;"><?= htmlspecialchars($tutor['prodi'] ?? '-', ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="text-muted" style="margin:0;">Angkatan <?= htmlspecialchars((string) ($tutor['angkatan'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></p>
                </div>
            </div>
        </div>

        <!-- Mata Kuliah -->
        <div class="card" style="padding:1.5rem; margin-bottom:1.5rem;">
            <h3 style="margin-bottom:1rem;">Mata Kuliah yang Diajar</h3>

            <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:1rem;">
                <?php foreach ($matkulTutor as $mk): ?>
                    <div style="border:1px solid var(--border-color); border-radius:12px; padding:1rem;">
                        <h4><?= htmlspecialchars($mk['nama_mk'], ENT_QUOTES, 'UTF-8') ?></h4>
                        <p class="text-muted" style="font-size:0.85rem;"><?= htmlspecialchars($mk['kode_mk'], ENT_QUOTES, 'UTF-8') ?></p>
                        <p style="margin-top:0.5rem;">Nilai: <strong><?= htmlspecialchars($mk['nilai_mk'], ENT_QUOTES, 'UTF-8') ?></strong></p>
                        <p>
                            <span style="color:var(--warning-color); font-weight:700;">★ <?= number_format((float) $mk['rating'], 1) ?></span>
                            <span class="text-muted">(<?= (int) $mk['ulasan'] ?> ulasan)</span>
                        </p>
                        <p style="font-weight:700; margin:0.75rem 0;">
                            <?= (float) $mk['tarif_per_jam'] > 0
                                ? rupiah($mk['tarif_per_jam']) . '/jam'
                                : 'Gratis' ?>
                        </p>

                        <?php if ((int) ($mk['slot_tersedia'] ?? 0) > 0): ?>
                            <a href="booking.php?id=<?= (int) $mk['id_tutor_mk'] ?>" class="btn btn-primary" style="width:100%;">
                                Booking Sesi (<?= (int) $mk['slot_tersedia'] ?>)
                            </a>
                        <?php else: ?>
                            <button type="button" class="btn btn-outline" disabled style="width:100%; opacity:0.55; cursor:not-allowed;">
                                Belum Ada Jadwal
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Jadwal Tersedia -->
        <div class="card" style="padding:1.5rem; margin-bottom:1.5rem;">
            <h3 style="margin-bottom:1rem;">Jadwal Tersedia</h3>

            <?php if ($jadwalTutor): ?>
                <div style="overflow-x:auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Mata Kuliah</th>
                                <th>Topik Pembahasan</th>
                                <th>Tanggal</th>
                                <th>Waktu</th>
                                <th>Metode</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($jadwalTutor as $j): ?>
                                <tr>
                                    <td><?= htmlspecialchars($j['nama_mk'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <?php if (trim((string) ($j['topik'] ?? '')) !== ''): ?>
                                            <strong><?= htmlspecialchars($j['topik'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <?php if (trim((string) ($j['deskripsi_topik'] ?? '')) !== ''): ?>
                                                <br><small class="text-muted"><?= htmlspecialchars($j['deskripsi_topik'], ENT_QUOTES, 'UTF-8') ?></small>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= date('d M Y', strtotime($j['tanggal'])) ?></td>
                                    <td><?= substr($j['jam_mulai'], 0, 5) ?> - <?= substr($j['jam_selesai'], 0, 5) ?></td>
                                    <td><?= htmlspecialchars($j['metode'], ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '📅',
                    'title'       => 'Belum Ada Jadwal Tersedia',
                    'description' => 'Tutor ini belum membuka slot jadwal baru. Cek kembali beberapa saat lagi.',
                    'compact'     => true,
                ]);
                ?>
            <?php endif; ?>
        </div>

        <!-- Ulasan Peserta (terpisah dari kondisi jadwal!) -->
        <div class="card" style="padding:1.5rem;">
            <h3 style="margin-bottom:1rem;">Ulasan Peserta (<?= count($ulasanList) ?>)</h3>

            <?php if ($ulasanList): ?>
                <div id="tp-ulasan-list" style="display:grid; gap:0.85rem;">
                    <?php foreach ($ulasanList as $u): ?>
                        <div class="tp-ulasan-item" style="border:1px solid var(--border-color); border-radius:10px; padding:0.9rem;">
                            <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:0.5rem;">
                                <strong><?= htmlspecialchars($u['peserta'], ENT_QUOTES, 'UTF-8') ?></strong>
                                <span style="color:var(--warning-color); font-weight:700;">★ <?= (int) $u['rating'] ?>/5</span>
                            </div>
                            <small class="text-muted"><?= htmlspecialchars($u['nama_mk'], ENT_QUOTES, 'UTF-8') ?> · <?= date('d M Y', strtotime($u['created_at'])) ?></small>
                            <p style="margin:0.45rem 0 0;"><?= $u['komentar'] ? nl2br(htmlspecialchars($u['komentar'], ENT_QUOTES, 'UTF-8')) : '<em class="text-muted">Tidak ada komentar.</em>' ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div id="tp-ulasan-pager" class="admin-filter-pills" style="justify-content:center; margin-top:1rem;"></div>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '⭐',
                    'title'       => 'Belum Ada Ulasan',
                    'description' => 'Belum ada peserta yang memberikan ulasan untuk tutor ini.',
                    'compact'     => true,
                ]);
                ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($ulasanList): ?>
    <script>
        (() => {
            const items = Array.from(document.querySelectorAll('#tp-ulasan-list .tp-ulasan-item'));
            const pager = document.getElementById('tp-ulasan-pager');
            const PER_PAGE = 5;
            let page = 1;

            function render() {
                const totalPages = Math.max(1, Math.ceil(items.length / PER_PAGE));
                if (page > totalPages) page = totalPages;
                const start = (page - 1) * PER_PAGE;
                items.forEach((el, i) => {
                    el.style.display = (i >= start && i < start + PER_PAGE) ? '' : 'none';
                });
                pager.innerHTML = '';
                if (totalPages > 1) {
                    for (let i = 1; i <= totalPages; i++) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.textContent = String(i);
                        btn.className = 'btn btn-sm ' + (i === page ? 'btn-primary' : 'btn-outline');
                        btn.addEventListener('click', () => {
                            page = i;
                            render();
                        });
                        pager.appendChild(btn);
                    }
                }
            }

            render();
        })();
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../components/footer.php'; ?>