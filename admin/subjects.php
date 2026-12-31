<?php
require_once __DIR__ . '/../config/config.php';
require_role('admin');
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $kode     = strtoupper(trim($_POST['kode_mk'] ?? ''));
        $nama     = trim($_POST['nama_mk'] ?? '');
        $prodi    = trim($_POST['prodi'] ?? '');
        $semester = max(1, min(14, (int) ($_POST['semester'] ?? 1)));

        if ($kode && $nama && $prodi) {
            try {
                $conn->prepare("INSERT INTO Mata_Kuliah (kode_mk, nama_mk, prodi, semester) VALUES (?, ?, ?, ?)")
                    ->execute([$kode, $nama, $prodi, $semester]);
                $_SESSION['flash']['success'] = "Mata kuliah $kode berhasil ditambahkan.";
            } catch (mysqli_sql_exception $e) {
                $_SESSION['flash']['error'] = "Kode mata kuliah $kode sudah terdaftar.";
            }
        }
    } elseif ($aksi === 'hapus' && isset($_POST['id_mk'])) {
        try {
            $conn->prepare("DELETE FROM Mata_Kuliah WHERE id_mk = ?")->execute([(int) $_POST['id_mk']]);
            $_SESSION['flash']['success'] = 'Mata kuliah dihapus.';
        } catch (mysqli_sql_exception $e) {
            $_SESSION['flash']['error'] = 'Mata kuliah tidak bisa dihapus karena sudah dipakai tutor/materi.';
        }
    }
    header('Location: subjects.php');
    exit;
}

$rows = $conn->query("
    SELECT m.*,
           (SELECT COUNT(*) FROM Tutor_Mata_Kuliah t WHERE t.id_mk = m.id_mk AND t.status_verifikasi = 'Disetujui') AS jml_tutor,
           (SELECT COUNT(*) FROM Materi mt WHERE mt.id_mk = m.id_mk AND mt.status = 'Disetujui') AS jml_materi
    FROM Mata_Kuliah m
    ORDER BY m.prodi, m.semester, m.kode_mk
")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Mata Kuliah - Admin PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Kelola Mata Kuliah</h2>

        <div class="card" style="margin:1.5rem 0;">
            <h3>Tambah Mata Kuliah</h3>
            <form method="POST" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(160px, 1fr)); gap:0.75rem; align-items:end; margin-top:0.75rem;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                <input type="hidden" name="aksi" value="tambah">
                <div class="form-group" style="margin:0;"><label>Kode MK</label><input type="text" name="kode_mk" class="form-control" placeholder="IF302" required></div>
                <div class="form-group" style="margin:0;"><label>Nama Mata Kuliah</label><input type="text" name="nama_mk" class="form-control" placeholder="Jaringan Komputer" required></div>
                <div class="form-group" style="margin:0;"><label>Prodi</label><input type="text" name="prodi" class="form-control" placeholder="Teknik Informatika" required></div>
                <div class="form-group" style="margin:0;"><label>Semester</label><input type="number" name="semester" min="1" max="14" value="1" class="form-control" required></div>
                <button type="submit" class="btn btn-primary">+ Tambah</button>
            </form>
        </div>

        <div class="card" style="overflow-x:auto;">
            <table class="table">
                <thead><tr><th>Kode</th><th>Nama Mata Kuliah</th><th>Prodi</th><th>Semester</th><th>Tutor</th><th>Materi</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($r['kode_mk']) ?></strong></td>
                            <td><?= htmlspecialchars($r['nama_mk']) ?></td>
                            <td><?= htmlspecialchars($r['prodi']) ?></td>
                            <td><?= (int) $r['semester'] ?></td>
                            <td><?= (int) $r['jml_tutor'] ?></td>
                            <td><?= (int) $r['jml_materi'] ?></td>
                            <td>
                                <form method="POST" onsubmit="return confirm('Hapus mata kuliah ini?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                    <input type="hidden" name="aksi" value="hapus">
                                    <input type="hidden" name="id_mk" value="<?= (int) $r['id_mk'] ?>">
                                    <button class="btn btn-danger btn-sm">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>
