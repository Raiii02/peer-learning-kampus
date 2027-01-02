<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../components/empty-state.php';

check_session_timeout();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'mahasiswa') {
    header('Location: ../index.php');
    exit;
}

$uid = (int) $_SESSION['user_id'];
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$daftarNilai = ['A', 'A-', 'B+', 'B'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idMk  = (int) ($_POST['id_mk'] ?? 0);
    $nilai = $_POST['nilai_mk'] ?? '';
    $tarif = $_POST['tarif_per_jam'] ?? '';
    $file  = $_FILES['bukti_nilai'] ?? null;
    $tipe  = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    $ext   = null;

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $error = 'Form kedaluwarsa atau file terlalu besar, coba lagi.';
    } elseif (!$idMk || !in_array($nilai, $daftarNilai, true)) {
        $error = 'Pilih mata kuliah dan nilai.';
    } elseif (!ctype_digit($tarif) || (int) $tarif > 1000000) {
        $error = 'Tarif harus angka 0 sampai 1.000.000.';
    } elseif (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
        $error = 'Upload bukti KHS, maksimal 2 MB.';
    } else {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);
        $ext   = $tipe[$mime] ?? null;
        if (!$ext) {
            $error = 'File harus PDF, JPG, atau PNG.';
        }
    }

    if (!$error) {
        $cek = $conn->prepare("SELECT 1 FROM Mata_Kuliah WHERE id_mk = ?");
        $cek->execute([$idMk]);
        if (!$cek->get_result()->fetch_row()) {
            $error = 'Mata kuliah tidak ditemukan.';
        }
    }

    if (!$error) {
        $cek = $conn->prepare("SELECT id_tutor_mk, status_verifikasi FROM Tutor_Mata_Kuliah WHERE id_user = ? AND id_mk = ?");
        $cek->execute([$uid, $idMk]);
        $lama = $cek->get_result()->fetch_assoc();

        if ($lama && $lama['status_verifikasi'] !== 'Ditolak') {
            $error = 'Mata kuliah ini sudah pernah kamu ajukan.';
        } else {
            // Folder KHS ditutup dari akses langsung
            $dir = __DIR__ . '/../uploads/khs';
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            if (!file_exists("$dir/.htaccess")) {
                file_put_contents("$dir/.htaccess", "Require all denied\n");
            }
            $namaFile = bin2hex(random_bytes(16)) . ".$ext";

            if (!move_uploaded_file($file['tmp_name'], "$dir/$namaFile")) {
                $error = 'Gagal menyimpan file KHS.';
            } else {
                if ($lama) {
                    $s = $conn->prepare("UPDATE Tutor_Mata_Kuliah SET nilai_mk = ?, bukti_nilai = ?, tarif_per_jam = ?, status_verifikasi = 'Menunggu', id_admin = NULL, tanggal_verifikasi = NULL, alasan_penolakan = NULL, tanggal_daftar = NOW() WHERE id_tutor_mk = ?");
                    $s->execute([$nilai, $namaFile, $tarif, $lama['id_tutor_mk']]);
                } else {
                    $s = $conn->prepare("INSERT INTO Tutor_Mata_Kuliah (id_user, id_mk, nilai_mk, bukti_nilai, tarif_per_jam, status_verifikasi, tanggal_daftar) VALUES (?, ?, ?, ?, ?, 'Menunggu', NOW())");
                    $s->execute([$uid, $idMk, $nilai, $namaFile, $tarif]);
                }
                $conn->query("INSERT INTO Notifikasi (id_user, judul, pesan) SELECT id_user, 'Pengajuan tutor baru', 'Ada pengajuan tutor yang perlu dicek.' FROM Users WHERE role = 'Admin'");

                $_SESSION['flash']['success'] = 'Pengajuan terkirim, tunggu verifikasi admin.';
                header('Location: daftar-tutor.php');
                exit;
            }
        }
    }
}

$matkul = $conn->query("SELECT id_mk, kode_mk, nama_mk FROM Mata_Kuliah ORDER BY nama_mk")->fetch_all(MYSQLI_ASSOC);

$s = $conn->prepare("
    SELECT m.nama_mk, t.nilai_mk, t.tarif_per_jam, t.status_verifikasi, t.alasan_penolakan
    FROM Tutor_Mata_Kuliah t
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    WHERE t.id_user = ?
    ORDER BY t.tanggal_daftar DESC
");
$s->execute([$uid]);
$riwayat = $s->get_result()->fetch_all(MYSQLI_ASSOC);

$stTutor = $conn->prepare("SELECT 1 FROM Tutor_Mata_Kuliah WHERE id_user = ? AND status_verifikasi = 'Disetujui' LIMIT 1");
$stTutor->execute([$uid]);
$isTutor = (bool) $stTutor->get_result()->fetch_row();

$judulHalaman = $isTutor ? 'Tambah MK Tutor' : 'Daftar Jadi Tutor';
$pageTitle    = $judulHalaman . ' - PEERS';
$navTitle     = $judulHalaman;
require_once __DIR__ . '/../components/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>

    <div class="dashboard-main">
        <h2><?= htmlspecialchars($judulHalaman, ENT_QUOTES, 'UTF-8') ?></h2>
        <div class="card" style="margin-bottom: 2rem;">
            <h3>Ajukan Mata Kuliah</h3>
            <?php if ($error): ?>
                <div class="alert alert-danger" style="margin-top:0.75rem;"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" style="margin-top:1rem;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="form-group">
                    <label class="form-label">Mata Kuliah</label>
                    <select name="id_mk" class="form-control" required>
                        <option value="">Pilih mata kuliah</option>
                        <?php foreach ($matkul as $m): ?>
                            <option value="<?= (int) $m['id_mk'] ?>"><?= htmlspecialchars($m['kode_mk'] . ' - ' . $m['nama_mk'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Nilai</label>
                    <select name="nilai_mk" class="form-control" required>
                        <?php foreach ($daftarNilai as $n): ?>
                            <option value="<?= $n ?>"><?= $n ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Tarif per Jam (0 = gratis)</label>
                    <input type="number" name="tarif_per_jam" class="form-control" min="0" max="1000000" step="1" value="0" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Bukti Nilai / KHS (PDF, JPG, PNG, maks 2 MB)</label>
                    <input type="file" name="bukti_nilai" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required>
                </div>
                <button type="submit" class="btn btn-primary">Kirim Pengajuan</button>
            </form>
        </div>

        <div class="card" style="overflow-x: auto;">
            <h3 style="margin-bottom:0.85rem;">Riwayat Pengajuan</h3>
            <?php if ($riwayat): ?>
                <?php $adaCatatan = (bool) array_filter($riwayat, fn($x) => !empty($x['alasan_penolakan'])); ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Mata Kuliah</th>
                            <th>Nilai</th>
                            <th>Tarif</th>
                            <th>Status</th>
                            <?php if ($adaCatatan): ?>
                                <th>Alasan</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($riwayat as $r): ?>
                            <tr>
                                <td><?= htmlspecialchars($r['nama_mk'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><strong><?= htmlspecialchars($r['nilai_mk'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td><?= (float) $r['tarif_per_jam'] > 0 ? rupiah($r['tarif_per_jam']) . '/jam' : 'Gratis' ?></td>
                                <td>
                                    <span class="badge <?= status_badge_class($r['status_verifikasi']) ?>"><?= htmlspecialchars($r['status_verifikasi'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <?php if ($adaCatatan): ?>
                                    <td class="text-muted">
                                        <?= !empty($r['alasan_penolakan']) ? htmlspecialchars($r['alasan_penolakan'], ENT_QUOTES, 'UTF-8') : '-' ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '🎓',
                    'title'       => 'Belum Ada Pengajuan',
                    'description' => 'Ajukan mata kuliah yang kamu kuasai beserta bukti KHS untuk mulai mengajar di PEERS.',
                    'compact'     => true,
                ]);
                ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../components/footer.php'; ?>