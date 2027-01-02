<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../components/empty-state.php';
require_role('mahasiswa');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_tutor_mk'])) {
    verify_csrf();
    $id       = (int) $_POST['id_tutor_mk'];
    $rawTarif = trim((string) ($_POST['tarif_per_jam'] ?? ''));

    if ($rawTarif === '' || !is_numeric($rawTarif) || (float) $rawTarif < 0 || (float) $rawTarif > 1000000) {
        $_SESSION['flash']['error'] = 'Tarif per jam harus antara Rp0 sampai Rp1.000.000.';
    } else {
        $tarif = (float) $rawTarif;
        $upd = $conn->prepare("
            UPDATE Tutor_Mata_Kuliah
            SET tarif_per_jam = ?
            WHERE id_tutor_mk = ? AND id_user = ? AND status_verifikasi = 'Disetujui'
        ");
        $upd->execute([$tarif, $id, $uid]);
        if ($upd->affected_rows > 0) {
            $_SESSION['flash']['success'] = 'Tarif per jam berhasil diperbarui.';
        } else {
            $_SESSION['flash']['error'] = 'Hanya mata kuliah yang sudah Disetujui yang tarifnya dapat diubah.';
        }
    }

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
$navTitle  = 'Mata Kuliah Saya';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1.5rem;">
            <h2 style="margin:0;">Mata Kuliah Saya</h2>
            <a href="../mahasiswa/daftar-tutor.php" class="btn btn-primary btn-sm">+ Ajukan MK Baru</a>
        </div>

        <div class="card" style="overflow-x:auto;">
            <?php if ($rows): ?>
                <?php $adaCatatan = (bool) array_filter($rows, fn($x) => !empty($x['alasan_penolakan'])); ?>
                <table class="table" data-no-filter>
                    <thead>
                        <tr>
                            <th>Mata Kuliah</th>
                            <th>Nilai KHS</th>
                            <th>Status</th>
                            <?php if ($adaCatatan): ?>
                                <th>Catatan</th>
                            <?php endif; ?>
                            <th>Tarif per Jam (0 = Gratis)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($r['kode_mk'], ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars($r['nama_mk'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                    <small class="text-muted"><?= htmlspecialchars($r['prodi'], ENT_QUOTES, 'UTF-8') ?> · Semester <?= (int) $r['semester'] ?></small>
                                </td>
                                <td><strong><?= htmlspecialchars($r['nilai_mk'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td>
                                    <span class="badge <?= status_badge_class($r['status_verifikasi']) ?>"><?= htmlspecialchars($r['status_verifikasi'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <?php if ($adaCatatan): ?>
                                    <td class="text-muted">
                                        <?= !empty($r['alasan_penolakan']) ? htmlspecialchars($r['alasan_penolakan'], ENT_QUOTES, 'UTF-8') : '-' ?>
                                    </td>
                                <?php endif; ?>
                                <td>
                                    <?php if ($r['status_verifikasi'] === 'Disetujui'): ?>
                                        <form method="POST" style="display:flex; gap:0.4rem; align-items:center; flex-wrap:wrap;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="id_tutor_mk" value="<?= (int) $r['id_tutor_mk'] ?>">
                                            <input type="number" name="tarif_per_jam" min="0" max="1000000" step="1" value="<?= (float) $r['tarif_per_jam'] ?>" class="form-control" style="max-width:140px;" required>
                                            <button type="submit" class="btn btn-outline btn-sm">Simpan</button>
                                        </form>
                                    <?php elseif ($r['status_verifikasi'] === 'Ditolak'): ?>
                                        <a href="../mahasiswa/daftar-tutor.php" class="btn btn-outline btn-sm">Ajukan Ulang</a>
                                    <?php else: ?>
                                        <span class="text-muted" style="font-size:0.85rem;">Menunggu verifikasi</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '📚',
                    'title'       => 'Belum Ada Mata Kuliah Tutor',
                    'description' => 'Kamu belum mendaftar mata kuliah untuk mengajar. Ajukan mata kuliah beserta bukti KHS sekarang.',
                    'cta_label'   => 'Daftar Sekarang',
                    'cta_url'     => '../mahasiswa/daftar-tutor.php',
                    'compact'     => true,
                ]);
                ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>