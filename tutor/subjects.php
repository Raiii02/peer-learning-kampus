<?php
require_once __DIR__ . '/../config/config.php';
require_role('mahasiswa');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_tutor_mk'])) {
    verify_csrf();
    $id    = (int) $_POST['id_tutor_mk'];
    $tarif = max(0, (float) ($_POST['tarif_per_jam'] ?? 0));
    $conn->prepare("UPDATE Tutor_Mata_Kuliah SET tarif_per_jam = ? WHERE id_tutor_mk = ? AND id_user = ?")
        ->execute([$tarif, $id, $uid]);
    $_SESSION['flash']['success'] = 'Tarif per jam berhasil diperbarui.';
    header('Location: subjects.php');
    exit;
}

$st = $conn->prepare("
    SELECT t.*, m.kode_mk, m.nama_mk, m.prodi, m.semester
    FROM Tutor_Mata_Kuliah t
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    WHERE t.id_user = ?
    ORDER BY t.tanggal_daftar DESC
");
$st->execute([$uid]);
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Mata Kuliah Saya - Tutor PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
            <h2>Mata Kuliah Saya</h2>
            <a href="../mahasiswa/daftar-tutor.php" class="btn btn-primary btn-sm">+ Ajukan MK Baru</a>
        </div>
        <div class="card" style="overflow-x:auto;">
            <?php if ($rows): ?>
                <table class="table">
                    <thead><tr><th>Mata Kuliah</th><th>Nilai KHS</th><th>Status</th><th>Tarif per Jam (0 = Gratis)</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($r['kode_mk']) ?> — <?= htmlspecialchars($r['nama_mk']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($r['prodi']) ?> · Semester <?= (int) $r['semester'] ?></small></td>
                                <td><?= htmlspecialchars($r['nilai_mk']) ?></td>
                                <td>
                                    <span class="badge <?= status_badge_class($r['status_verifikasi']) ?>"><?= htmlspecialchars($r['status_verifikasi']) ?></span>
                                    <?php if ($r['alasan_penolakan']): ?><br><small class="text-muted"><?= htmlspecialchars($r['alasan_penolakan']) ?></small><?php endif; ?>
                                </td>
                                <td>
                                    <form method="POST" style="display:flex; gap:0.4rem; align-items:center;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                        <input type="hidden" name="id_tutor_mk" value="<?= (int) $r['id_tutor_mk'] ?>">
                                        <input type="number" name="tarif_per_jam" min="0" step="1000" value="<?= (float) $r['tarif_per_jam'] ?>" class="form-control" style="max-width:140px;">
                                        <button class="btn btn-outline btn-sm">Simpan</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Kamu belum mendaftar mata kuliah tutor. <a href="../mahasiswa/daftar-tutor.php">Daftar sekarang</a>.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>
