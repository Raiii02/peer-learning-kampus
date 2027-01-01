<?php
require_once __DIR__ . '/../config/config.php';
require_role('admin');
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_penarikan'])) {
    verify_csrf();
    $id     = (int) $_POST['id_penarikan'];
    $aksi   = $_POST['aksi'] ?? '';
    $ref    = trim($_POST['referensi_transfer'] ?? '');
    $alasan = trim($_POST['alasan_penolakan'] ?? '');

    if ($aksi === 'tolak' && $alasan === '') {
        $_SESSION['flash']['error'] = 'Isi alasan penolakan dulu.';
        header('Location: withdrawals.php');
        exit;
    }

    $conn->begin_transaction();
    try {
        // Kunci baris penarikan untuk mencegah double-process / double-refund
        $st = $conn->prepare("SELECT * FROM Penarikan WHERE id_penarikan = ? FOR UPDATE");
        $st->execute([$id]);
        $w = $st->get_result()->fetch_assoc();

        if ($w && in_array($w['status'], ['Diajukan', 'Diproses'], true)) {
            if ($aksi === 'proses' && $w['status'] === 'Diajukan') {
                $upd = $conn->prepare("UPDATE Penarikan SET status = 'Diproses', id_admin = ?, waktu_proses = NOW() WHERE id_penarikan = ? AND status = 'Diajukan'");
                $upd->execute([$_SESSION['user_id'], $id]);
                if ($upd->affected_rows === 1) {
                    $conn->prepare("INSERT INTO Notifikasi (id_user, judul, pesan) VALUES (?, 'Penarikan sedang diproses', ?)")
                        ->execute([$w['id_user'], 'Pengajuan penarikan ' . rupiah($w['jumlah']) . ' ke ' . $w['nama_bank'] . ' sedang diproses admin.']);
                    $_SESSION['flash']['success'] = 'Status penarikan diubah menjadi Diproses.';
                }
            } elseif ($aksi === 'selesai') {
                $refCode = $ref !== '' ? mb_substr($ref, 0, 100) : ('TRF-' . time());
                $upd = $conn->prepare("UPDATE Penarikan SET status = 'Selesai', id_admin = ?, waktu_proses = NOW(), referensi_transfer = ? WHERE id_penarikan = ? AND status IN ('Diajukan','Diproses')");
                $upd->execute([$_SESSION['user_id'], $refCode, $id]);
                if ($upd->affected_rows === 1) {
                    $conn->prepare("INSERT INTO Notifikasi (id_user, judul, pesan) VALUES (?, 'Penarikan saldo selesai', ?)")
                        ->execute([$w['id_user'], 'Transfer sebesar ' . rupiah($w['jumlah']) . ' ke ' . $w['nama_bank'] . ' sudah selesai. Ref: ' . $refCode]);
                    $_SESSION['flash']['success'] = 'Penarikan ditandai Selesai.';
                }
            } elseif ($aksi === 'tolak') {
                $alasanTrim = mb_substr($alasan, 0, 255);
                $upd = $conn->prepare("UPDATE Penarikan SET status = 'Ditolak', id_admin = ?, waktu_proses = NOW(), alasan_penolakan = ? WHERE id_penarikan = ? AND status IN ('Diajukan','Diproses')");
                $upd->execute([$_SESSION['user_id'], $alasanTrim, $id]);
                if ($upd->affected_rows === 1) {
                    // Refund otomatis ke Mutasi_Saldo (dijamin hanya sekali)
                    $conn->prepare("INSERT INTO Mutasi_Saldo (id_user, id_penarikan, jenis_akun, jenis, jumlah) VALUES (?, ?, 'Tutor', 'Pengembalian Penarikan', ?)")
                        ->execute([$w['id_user'], $id, abs((float) $w['jumlah'])]);
                    $conn->prepare("INSERT INTO Notifikasi (id_user, judul, pesan) VALUES (?, 'Penarikan ditolak (saldo dikembalikan)', ?)")
                        ->execute([$w['id_user'], 'Penarikan ' . rupiah($w['jumlah']) . " ditolak. Alasan: $alasanTrim. Saldo telah dikembalikan."]);
                    $_SESSION['flash']['success'] = 'Penarikan ditolak & saldo dikembalikan ke tutor.';
                }
            }
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        $_SESSION['flash']['error'] = 'Gagal memproses status penarikan. Silakan coba lagi.';
    }
    header('Location: withdrawals.php');
    exit;
}

$rows = $conn->query("
    SELECT p.*, u.nama AS tutor, u.email
    FROM Penarikan p
    JOIN Users u ON u.id_user = p.id_user
    ORDER BY FIELD(p.status,'Diajukan','Diproses','Selesai','Ditolak'), p.waktu_ajuan DESC
")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Penarikan Saldo - Admin PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Kelola Penarikan Saldo Tutor</h2>
        <div class="card" style="overflow-x:auto; margin-top:1.5rem;">
            <?php if ($rows): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Tutor</th>
                            <th>Jumlah</th>
                            <th>Rekening Tujuan</th>
                            <th>Status</th>
                            <th>Diajukan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($r['tutor']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($r['email']) ?></small></td>
                                <td><strong><?= rupiah($r['jumlah']) ?></strong></td>
                                <td><?= htmlspecialchars($r['nama_bank']) ?> — <?= htmlspecialchars($r['nomor_rekening']) ?><br><small class="text-muted">a.n. <?= htmlspecialchars($r['atas_nama']) ?></small></td>
                                <td>
                                    <span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span>
                                    <?php if ($r['referensi_transfer']): ?><br><small class="text-muted">Ref: <?= htmlspecialchars($r['referensi_transfer']) ?></small><?php endif; ?>
                                    <?php if ($r['alasan_penolakan']): ?><br><small class="text-muted"><?= htmlspecialchars($r['alasan_penolakan']) ?></small><?php endif; ?>
                                </td>
                                <td><?= date('d M Y H:i', strtotime($r['waktu_ajuan'])) ?></td>
                                <td>
                                    <?php if (in_array($r['status'], ['Diajukan', 'Diproses'], true)): ?>
                                        <form method="POST" style="display:flex; flex-direction:column; gap:0.35rem; min-width:200px;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                            <input type="hidden" name="id_penarikan" value="<?= (int) $r['id_penarikan'] ?>">
                                            <input type="text" name="referensi_transfer" class="form-control" placeholder="No. Ref transfer">
                                            <div style="display:flex; gap:0.25rem;">
                                                <?php if ($r['status'] === 'Diajukan'): ?>
                                                    <button name="aksi" value="proses" class="btn btn-outline btn-sm">Proses</button>
                                                <?php endif; ?>
                                                <button name="aksi" value="selesai" class="btn btn-success btn-sm">Selesai</button>
                                            </div>
                                            <input type="text" name="alasan_penolakan" class="form-control" placeholder="Alasan jika ditolak">
                                            <button name="aksi" value="tolak" class="btn btn-danger btn-sm">Tolak & Refund</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Belum ada pengajuan penarikan saldo.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>