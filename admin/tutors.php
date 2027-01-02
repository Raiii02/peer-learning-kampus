<?php
require_once __DIR__ . '/../config/config.php';
require_role('admin');
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_tutor_mk'])) {
    verify_csrf();
    $id     = (int) $_POST['id_tutor_mk'];
    $aksi   = $_POST['aksi'] ?? '';
    $alasan = trim($_POST['alasan'] ?? '');

    if ($aksi === 'tolak' && $alasan === '') {
        $_SESSION['flash']['error'] = 'Isi alasan penolakan dulu.';
    } elseif (in_array($aksi, ['setuju', 'tolak', 'nonaktif'], true)) {
        $map       = ['setuju' => 'Disetujui', 'tolak' => 'Ditolak', 'nonaktif' => 'Nonaktif'];
        $status    = $map[$aksi];
        $alasanVal = $aksi === 'tolak' ? mb_substr($alasan, 0, 255) : null;

        $conn->prepare("UPDATE Tutor_Mata_Kuliah SET status_verifikasi = ?, alasan_penolakan = ?, id_admin = ?, tanggal_verifikasi = NOW() WHERE id_tutor_mk = ?")
            ->execute([$status, $alasanVal, $_SESSION['user_id'], $id]);

        $judul = 'Status tutor: ' . $status;
        $pesan = match ($aksi) {
            'setuju'   => 'Pengajuan tutor kamu disetujui! Kamu sudah bisa membuka jadwal mengajar.',
            'tolak'    => "Pengajuan tutor ditolak. Alasan: $alasanVal",
            'nonaktif' => 'Status tutor mata kuliah kamu dinonaktifkan oleh admin.',
        };
        $conn->prepare("INSERT INTO Notifikasi (id_user, judul, pesan) SELECT id_user, ?, ? FROM Tutor_Mata_Kuliah WHERE id_tutor_mk = ?")
            ->execute([$judul, $pesan, $id]);

        $_SESSION['flash']['success'] = "Status tutor diubah menjadi $status.";
    }
    header('Location: tutors.php');
    exit;
}

$rows = $conn->query("
    SELECT t.*, u.nama, u.email, u.prodi, u.nim_nip, m.kode_mk, m.nama_mk
    FROM Tutor_Mata_Kuliah t
    JOIN Users u ON u.id_user = t.id_user
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    ORDER BY FIELD(t.status_verifikasi,'Menunggu','Disetujui','Ditolak','Nonaktif'), t.tanggal_daftar DESC
")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Verifikasi Tutor - Admin PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Verifikasi Tutor</h2>
        <div class="card admin-filter-bar" data-client-filter="#tbl-admin-tutors">
            <div class="admin-filter-pills">
                <?php foreach (['' => 'Semua', 'Menunggu' => 'Menunggu', 'Disetujui' => 'Disetujui', 'Ditolak' => 'Ditolak', 'Nonaktif' => 'Nonaktif'] as $val => $lbl): ?>
                    <button type="button" class="btn btn-sm <?= $val === '' ? 'btn-primary' : 'btn-outline' ?>" data-status="<?= htmlspecialchars($val) ?>"><?= htmlspecialchars($lbl) ?></button>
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
                <table id="tbl-admin-tutors" class="table" data-no-filter>
                    <thead>
                        <tr>
                            <th>Mahasiswa</th>
                            <th>Mata Kuliah</th>
                            <th>Nilai</th>
                            <th>Tarif/jam</th>
                            <th>Status</th>
                            <?php if ($adaCatatan): ?><th>Catatan</th><?php endif; ?>
                            <th>KHS &amp; Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr data-s="<?= htmlspecialchars($r['status_verifikasi']) ?>">
                                <td><strong><?= htmlspecialchars($r['nama']) ?></strong><br><span class="text-muted"><?= htmlspecialchars($r['nim_nip']) ?> · <?= htmlspecialchars($r['prodi']) ?></span></td>
                                <td><strong><?= htmlspecialchars($r['kode_mk']) ?></strong><br><?= htmlspecialchars($r['nama_mk']) ?></td>
                                <td><?= htmlspecialchars($r['nilai_mk']) ?></td>
                                <td><?= $r['tarif_per_jam'] > 0 ? rupiah($r['tarif_per_jam']) : 'Gratis' ?></td>
                                <td>
                                    <span class="badge <?= status_badge_class($r['status_verifikasi']) ?>"><?= htmlspecialchars($r['status_verifikasi']) ?></span>
                                </td>
                                <?php if ($adaCatatan): ?>
                                    <td class="text-muted"><?= !empty($r['alasan_penolakan']) ? htmlspecialchars($r['alasan_penolakan']) : '-' ?></td>
                                <?php endif; ?>
                                <td>
                                    <a href="khs.php?id=<?= (int) $r['id_tutor_mk'] ?>" target="_blank" class="btn btn-outline btn-sm">Lihat KHS</a>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                        <input type="hidden" name="id_tutor_mk" value="<?= (int) $r['id_tutor_mk'] ?>">
                                        <?php if ($r['status_verifikasi'] !== 'Disetujui'): ?>
                                            <button name="aksi" value="setuju" class="btn btn-success btn-sm">Setujui</button>
                                        <?php endif; ?>
                                        <?php if ($r['status_verifikasi'] === 'Menunggu'): ?>
                                            <input type="text" name="alasan" class="form-control" placeholder="Alasan tolak" style="display:inline-block; width:140px;">
                                            <button name="aksi" value="tolak" class="btn btn-danger btn-sm">Tolak</button>
                                        <?php elseif ($r['status_verifikasi'] === 'Disetujui'): ?>
                                            <button name="aksi" value="nonaktif" class="btn btn-danger btn-sm">Nonaktifkan</button>
                                        <?php endif; ?>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted" style="text-align:center; padding:2rem 1rem; margin:0;">Tidak ada data pengajuan tutor.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>