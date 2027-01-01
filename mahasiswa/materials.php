<?php
require_once __DIR__ . '/../config/config.php';
require_role('mahasiswa');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();
$base  = peers_base_url();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'upload') {
    verify_csrf();
    $idMk      = (int) ($_POST['id_mk'] ?? 0);
    $judul     = trim($_POST['judul'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $jenis     = in_array($_POST['jenis'] ?? '', ['Catatan', 'Rangkuman', 'Soal Latihan', 'Slide'], true) ? $_POST['jenis'] : 'Catatan';

    if ($idMk > 0 && $judul !== '' && isset($_FILES['file_materi']) && $_FILES['file_materi']['error'] === UPLOAD_ERR_OK) {
        $ext     = strtolower(pathinfo($_FILES['file_materi']['name'], PATHINFO_EXTENSION));
        $allowed = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'png', 'jpg', 'jpeg', 'txt'];
        $maxSize = 10 * 1024 * 1024;

        if (!in_array($ext, $allowed, true)) {
            $_SESSION['flash']['error'] = 'Format file tidak didukung. Gunakan PDF, DOC/DOCX, PPT/PPTX, PNG/JPG, atau TXT.';
        } elseif ($_FILES['file_materi']['size'] > $maxSize) {
            $_SESSION['flash']['error'] = 'Ukuran file maksimal 10MB.';
        } else {
            $dir = __DIR__ . '/../uploads/materi';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fname   = bin2hex(random_bytes(12)) . '.' . $ext;
            $relPath = 'uploads/materi/' . $fname;

            if (move_uploaded_file($_FILES['file_materi']['tmp_name'], $dir . '/' . $fname)) {
                $conn->prepare("
                    INSERT INTO Materi (id_mk, id_pengunggah, judul, deskripsi, jenis, file_path, status)
                    VALUES (?, ?, ?, ?, ?, ?, 'Menunggu')
                ")->execute([$idMk, $uid, $judul, $deskripsi ?: null, $jenis, $relPath]);
                $conn->query("INSERT INTO Notifikasi (id_user, judul, pesan) SELECT id_user, 'Materi baru menunggu moderasi', 'Ada materi kuliah baru yang perlu ditinjau.' FROM Users WHERE role = 'Admin'");
                $_SESSION['flash']['success'] = 'Materi berhasil diunggah & menunggu persetujuan admin.';
            } else {
                $_SESSION['flash']['error'] = 'Gagal menyimpan file.';
            }
        }
    } else {
        $_SESSION['flash']['error'] = 'Lengkapi semua field dan pilih file materi.';
    }
    header('Location: materials.php');
    exit;
}

$mkList = $conn->query("SELECT * FROM Mata_Kuliah ORDER BY nama_mk")->fetch_all(MYSQLI_ASSOC);

$filterMk = (int) ($_GET['mk'] ?? 0);
$params   = [];
$where    = "WHERE mt.status = 'Disetujui'";
if ($filterMk > 0) {
    $where   .= ' AND mt.id_mk = ?';
    $params[] = $filterMk;
}
$st = $conn->prepare("
    SELECT mt.*, m.kode_mk, m.nama_mk, u.nama AS pengunggah
    FROM Materi mt
    JOIN Mata_Kuliah m ON m.id_mk = mt.id_mk
    JOIN Users u ON u.id_user = mt.id_pengunggah
    $where
    ORDER BY mt.created_at DESC
");
$st->execute($params);
$approved = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$st = $conn->prepare("
    SELECT mt.*, m.kode_mk, m.nama_mk
    FROM Materi mt
    JOIN Mata_Kuliah m ON m.id_mk = mt.id_mk
    WHERE mt.id_pengunggah = ?
    ORDER BY mt.created_at DESC
");
$st->execute([$uid]);
$mine = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Materi Kuliah - PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Bank Materi Kuliah</h2>

        <div class="card" style="margin:1.5rem 0;">
            <h3>📤 Unggah Materi Baru</h3>
            <form method="POST" enctype="multipart/form-data" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(500px, 1fr)); gap:0.75rem; margin-top:0.75rem;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                <input type="hidden" name="aksi" value="upload">
                <div class="form-group" style="margin:0;">
                    <label>Mata Kuliah</label>
                    <select name="id_mk" class="form-control" required>
                        <option value="">-- Pilih MK --</option>
                        <?php foreach ($mkList as $mk): ?>
                            <option value="<?= (int) $mk['id_mk'] ?>"><?= htmlspecialchars($mk['kode_mk']) ?> — <?= htmlspecialchars($mk['nama_mk']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin:0;"><label>Judul Materi</label><input type="text" name="judul" class="form-control" placeholder="Isi judul materi" required></div>
                <div class="form-group" style="margin:0;">
                    <label>Jenis</label>
                    <select name="jenis" class="form-control">
                        <option>Catatan</option>
                        <option>Rangkuman</option>
                        <option>Soal Latihan</option>
                        <option>Slide</option>
                    </select>
                </div>
                <div class="form-group" style="margin:0;"><label>File (PDF/DOC/PPT/IMG, max 10MB)</label><input type="file" name="file_materi" class="form-control" required></div>
                <div class="form-group" style="grid-column:1/-1; margin:0;"><label>Deskripsi Singkat</label><input type="text" name="deskripsi" class="form-control" placeholder="Topik apa saja yang dibahas..."></div>
                <div><button type="submit" class="btn btn-primary">Unggah Materi</button></div>
            </form>
        </div>

        <div class="card" style="margin-bottom:1.5rem; overflow-x:auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1rem;">
                <h3>📚 Materi Disetujui</h3>
                <form method="GET" style="display:flex; gap:0.4rem;">
                    <select name="mk" class="form-control" onchange="this.form.submit()">
                        <option value="0">Semua Mata Kuliah</option>
                        <?php foreach ($mkList as $mk): ?>
                            <option value="<?= (int) $mk['id_mk'] ?>" <?= $filterMk === (int) $mk['id_mk'] ? 'selected' : '' ?>><?= htmlspecialchars($mk['nama_mk']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            <?php if ($approved): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Judul</th>
                            <th>Mata Kuliah</th>
                            <th>Jenis</th>
                            <th>Pengunggah</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($approved as $r): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($r['judul']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($r['deskripsi'] ?? '') ?></small></td>
                                <td><?= htmlspecialchars($r['kode_mk']) ?> — <?= htmlspecialchars($r['nama_mk']) ?></td>
                                <td><span class="badge badge-info"><?= htmlspecialchars($r['jenis']) ?></span></td>
                                <td><?= htmlspecialchars($r['pengunggah']) ?></td>
                                <td><a href="<?= $base . '/' . htmlspecialchars($r['file_path']) ?>" target="_blank" class="btn btn-outline btn-sm">Unduh</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Belum ada materi yang disetujui.</p>
            <?php endif; ?>
        </div>

        <div class="card" style="overflow-x:auto;">
            <h3>Riwayat Materi yang Kamu Unggah</h3>
            <?php if ($mine): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Judul</th>
                            <th>Mata Kuliah</th>
                            <th>Jenis</th>
                            <th>Status</th>
                            <th>Catatan Admin</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mine as $r): ?>
                            <tr>
                                <td><?= htmlspecialchars($r['judul']) ?></td>
                                <td><?= htmlspecialchars($r['nama_mk']) ?></td>
                                <td><?= htmlspecialchars($r['jenis']) ?></td>
                                <td><span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span></td>
                                <td><?= htmlspecialchars($r['alasan_penolakan'] ?? '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Kamu belum mengunggah materi.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>