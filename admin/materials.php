<?php
require_once __DIR__ . '/../config/config.php';
require_role('admin');
$token = csrf_token();
$base  = peers_base_url();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_materi'])) {
    verify_csrf();
    $id     = (int) $_POST['id_materi'];
    $aksi   = $_POST['aksi'] ?? '';
    $alasan = trim($_POST['alasan'] ?? '');

    if ($aksi === 'tolak' && $alasan === '') {
        $_SESSION['flash']['error'] = 'Isi alasan penolakan materi.';
    } elseif (in_array($aksi, ['setuju', 'tolak'], true)) {
        $status    = $aksi === 'setuju' ? 'Disetujui' : 'Ditolak';
        $alasanVal = $aksi === 'tolak' ? mb_substr($alasan, 0, 255) : null;
        $conn->prepare("UPDATE Materi SET status = ?, alasan_penolakan = ?, id_admin = ? WHERE id_materi = ?")
            ->execute([$status, $alasanVal, $_SESSION['user_id'], $id]);

        $judul = 'Materi ' . strtolower($status);
        $pesan = $aksi === 'setuju' ? 'Materi yang kamu unggah sudah disetujui dan tampil di bank materi!' : "Materi ditolak. Alasan: $alasanVal";
        $conn->prepare("INSERT INTO Notifikasi (id_user, judul, pesan) SELECT id_pengunggah, ?, ? FROM Materi WHERE id_materi = ?")
            ->execute([$judul, $pesan, $id]);

        $_SESSION['flash']['success'] = "Materi berhasil diubah menjadi $status.";
    }
    header('Location: materials.php');
    exit;
}

$rows = $conn->query("
    SELECT mt.*, m.kode_mk, m.nama_mk, u.nama AS pengunggah
    FROM Materi mt
    JOIN Mata_Kuliah m ON m.id_mk = mt.id_mk
    JOIN Users u ON u.id_user = mt.id_pengunggah
    ORDER BY FIELD(mt.status,'Menunggu','Disetujui','Ditolak'), mt.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Moderasi Materi - Admin PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Moderasi Materi</h2>
        <div class="card admin-filter-bar" data-client-filter="#tbl-admin-materials">
            <div class="admin-filter-pills">
                <?php foreach (['' => 'Semua', 'Menunggu' => 'Menunggu', 'Disetujui' => 'Disetujui', 'Ditolak' => 'Ditolak'] as $v => $l): ?>
                    <button type="button" class="btn btn-sm <?= $v === '' ? 'btn-primary' : 'btn-outline' ?>" data-status="<?= htmlspecialchars($v) ?>"><?= htmlspecialchars($l) ?></button>
                <?php endforeach; ?>
            </div>
            <div style="display:flex; align-items:center; gap:0.75rem; flex-wrap:wrap;">
                <input type="search" data-cf-search class="form-control" placeholder="Cari ..." style="width:230px; padding:0.42rem 0.85rem !important; font-size:0.85rem;">
                <small data-cf-count class="text-muted"></small>
            </div>
        </div>
        <div class="card" style="overflow-x:auto;">
            <?php if ($rows): ?>
                <?php $adaCatatan = (bool) array_filter($rows, fn($x) => !empty($x['alasan_penolakan'])); ?>
                <table id="tbl-admin-materials" class="table" data-no-filter>
                    <thead>
                        <tr>
                            <th>Judul</th>
                            <th>Mata Kuliah</th>
                            <th>Jenis</th>
                            <th>Pengunggah</th>
                            <th>Status</th>
                            <?php if ($adaCatatan): ?><th>Catatan</th><?php endif; ?>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr data-s="<?= htmlspecialchars($r['status']) ?>">
                                <td><strong><?= htmlspecialchars($r['judul']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($r['deskripsi'] ?? '-') ?></small></td>
                                <td><?= htmlspecialchars($r['kode_mk']) ?> — <?= htmlspecialchars($r['nama_mk']) ?></td>
                                <td><?= htmlspecialchars($r['jenis']) ?></td>
                                <td><?= htmlspecialchars($r['pengunggah']) ?></td>
                                <td>
                                    <span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span>
                                </td>
                                <?php if ($adaCatatan): ?>
                                    <td class="text-muted"><?= !empty($r['alasan_penolakan']) ? htmlspecialchars($r['alasan_penolakan']) : '-' ?></td>
                                <?php endif; ?>
                                <td>
                                    <a href="<?= $base . '/' . htmlspecialchars($r['file_path']) ?>" target="_blank" class="btn btn-outline btn-sm">File</a>
                                    <?php if ($r['status'] === 'Menunggu'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                            <input type="hidden" name="id_materi" value="<?= (int) $r['id_materi'] ?>">
                                            <button name="aksi" value="setuju" class="btn btn-success btn-sm">Setujui</button>
                                            <input type="text" name="alasan" class="form-control" placeholder="Alasan tolak" style="display:inline-block; width:140px;">
                                            <button name="aksi" value="tolak" class="btn btn-danger btn-sm">Tolak</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted" style="text-align:center; padding:2rem 1rem; margin:0;">Belum ada materi.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>