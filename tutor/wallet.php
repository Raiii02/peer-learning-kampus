<?php
require_once __DIR__ . '/../config/config.php';
require_role('mahasiswa');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();

$st = $conn->prepare("SELECT COALESCE(SUM(jumlah), 0) FROM Mutasi_Saldo WHERE id_user = ?");
$st->execute([$uid]);
$saldo = (float) $st->get_result()->fetch_row()[0];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tarik') {
    verify_csrf();
    $jumlah   = (float) ($_POST['jumlah'] ?? 0);
    $bank     = trim($_POST['nama_bank'] ?? '');
    $rekening = trim($_POST['nomor_rekening'] ?? '');
    $atasNama = trim($_POST['atas_nama'] ?? '');

    if ($jumlah < 10000) {
        $_SESSION['flash']['error'] = 'Minimal penarikan adalah Rp10.000.';
    } elseif ($jumlah > $saldo) {
        $_SESSION['flash']['error'] = 'Saldo tidak mencukupi.';
    } elseif ($bank && $rekening && $atasNama) {
        $conn->begin_transaction();
        $stmt = $conn->prepare("INSERT INTO Penarikan (id_user, jumlah, nama_bank, nomor_rekening, atas_nama, status) VALUES (?, ?, ?, ?, ?, 'Diajukan')");
        $stmt->execute([$uid, $jumlah, $bank, $rekening, $atasNama]);
        $idPenarikan = $conn->insert_id;

        $conn->prepare("INSERT INTO Mutasi_Saldo (id_user, id_penarikan, jenis_akun, jenis, jumlah) VALUES (?, ?, 'Tutor', 'Penarikan', ?)")
            ->execute([$uid, $idPenarikan, -$jumlah]);

        $conn->query("INSERT INTO Notifikasi (id_user, judul, pesan) SELECT id_user, 'Pengajuan penarikan saldo', 'Ada pengajuan penarikan saldo tutor baru.' FROM Users WHERE role = 'Admin'");
        $conn->commit();
        $_SESSION['flash']['success'] = 'Pengajuan penarikan sebesar ' . rupiah($jumlah) . ' berhasil dikirim.';
    } else {
        $_SESSION['flash']['error'] = 'Lengkapi data rekening bank terlebih dahulu.';
    }
    header('Location: wallet.php');
    exit;
}

$st = $conn->prepare("SELECT * FROM Mutasi_Saldo WHERE id_user = ? ORDER BY waktu DESC LIMIT 30");
$st->execute([$uid]);
$mutasi = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$st = $conn->prepare("SELECT * FROM Penarikan WHERE id_user = ? ORDER BY waktu_ajuan DESC");
$st->execute([$uid]);
$penarikan = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Saldo & Penarikan - Tutor PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Saldo & Penarikan</h2>
        <div class="card stat-card" style="max-width:340px; margin:1.5rem 0;">
            <div>
                <div class="stat-value"><?= rupiah($saldo) ?></div>
                <div class="stat-label">Saldo Tersedia (100% pendapatan sesi)</div>
            </div>
        </div>

        <div class="card" style="margin-bottom:1.5rem;">
            <h3>Ajukan Penarikan Saldo</h3>
            <form method="POST" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:0.75rem; align-items:end; margin-top:0.75rem;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                <input type="hidden" name="aksi" value="tarik">
                <div class="form-group" style="margin:0;"><label>Jumlah (min. 10.000)</label><input type="number" name="jumlah" min="10000" max="<?= max(10000, $saldo) ?>" step="1000" class="form-control" required></div>
                <div class="form-group" style="margin:0;"><label>Nama Bank / E-Wallet</label><input type="text" name="nama_bank" class="form-control" placeholder="BCA / BNI / GoPay" required></div>
                <div class="form-group" style="margin:0;"><label>Nomor Rekening</label><input type="text" name="nomor_rekening" class="form-control" required></div>
                <div class="form-group" style="margin:0;"><label>Atas Nama</label><input type="text" name="atas_nama" class="form-control" required></div>
                <button type="submit" class="btn btn-primary" <?= $saldo < 10000 ? 'disabled' : '' ?>>Ajukan Penarikan</button>
            </form>
        </div>

        <div class="card" style="margin-bottom:1.5rem; overflow-x:auto;">
            <h3>Riwayat Penarikan</h3>
            <?php if ($penarikan): ?>
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>Jumlah</th><th>Rekening</th><th>Status</th><th>Ref / Alasan</th></tr></thead>
                    <tbody>
                        <?php foreach ($penarikan as $p): ?>
                            <tr>
                                <td><?= date('d M Y H:i', strtotime($p['waktu_ajuan'])) ?></td>
                                <td><strong><?= rupiah($p['jumlah']) ?></strong></td>
                                <td><?= htmlspecialchars($p['nama_bank']) ?> — <?= htmlspecialchars($p['nomor_rekening']) ?> (<?= htmlspecialchars($p['atas_nama']) ?>)</td>
                                <td><span class="badge <?= status_badge_class($p['status']) ?>"><?= htmlspecialchars($p['status']) ?></span></td>
                                <td><?= htmlspecialchars($p['referensi_transfer'] ?: ($p['alasan_penolakan'] ?: '-')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Belum ada pengajuan penarikan.</p>
            <?php endif; ?>
        </div>

        <div class="card" style="overflow-x:auto;">
            <h3>Mutasi Saldo</h3>
            <?php if ($mutasi): ?>
                <table class="table">
                    <thead><tr><th>Waktu</th><th>Jenis</th><th>Jumlah</th></tr></thead>
                    <tbody>
                        <?php foreach ($mutasi as $m): ?>
                            <tr>
                                <td><?= date('d M Y H:i', strtotime($m['waktu'])) ?></td>
                                <td><?= htmlspecialchars($m['jenis']) ?></td>
                                <td style="font-weight:700; color:<?= $m['jumlah'] >= 0 ? '#16a34a' : '#dc2626' ?>;">
                                    <?= $m['jumlah'] >= 0 ? '+' : '' ?><?= rupiah($m['jumlah']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Belum ada mutasi saldo.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>
