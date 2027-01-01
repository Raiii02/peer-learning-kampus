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
    $jumlah   = floor((float) ($_POST['jumlah'] ?? 0));
    $bank     = mb_substr(trim($_POST['nama_bank'] ?? ''), 0, 50);
    $rekening = preg_replace('/[^0-9]/', '', (string) ($_POST['nomor_rekening'] ?? ''));
    $atasNama = mb_substr(trim($_POST['atas_nama'] ?? ''), 0, 100);

    if ($jumlah < 10000) {
        $_SESSION['flash']['error'] = 'Minimal penarikan adalah Rp10.000.';
    } elseif ($bank === '' || $atasNama === '') {
        $_SESSION['flash']['error'] = 'Lengkapi nama bank/e-wallet dan atas nama terlebih dahulu.';
    } elseif (strlen($rekening) < 6 || strlen($rekening) > 25) {
        $_SESSION['flash']['error'] = 'Nomor rekening/e-wallet harus berupa angka 6–25 digit.';
    } else {
        $conn->begin_transaction();
        try {
            // Kunci baris user untuk mencegah race condition / double-withdraw
            $lock = $conn->prepare("SELECT id_user FROM Users WHERE id_user = ? FOR UPDATE");
            $lock->execute([$uid]);
            $lock->get_result()->fetch_assoc();

            $balStmt = $conn->prepare("SELECT COALESCE(SUM(jumlah), 0) FROM Mutasi_Saldo WHERE id_user = ?");
            $balStmt->execute([$uid]);
            $saldoAktual = (float) $balStmt->get_result()->fetch_row()[0];

            if ($jumlah > $saldoAktual) {
                $conn->rollback();
                $_SESSION['flash']['error'] = 'Saldo tidak mencukupi.';
            } else {
                $stmt = $conn->prepare("INSERT INTO Penarikan (id_user, jumlah, nama_bank, nomor_rekening, atas_nama, status) VALUES (?, ?, ?, ?, ?, 'Diajukan')");
                $stmt->execute([$uid, $jumlah, $bank, $rekening, $atasNama]);
                $idPenarikan = $conn->insert_id;

                $conn->prepare("INSERT INTO Mutasi_Saldo (id_user, id_penarikan, jenis_akun, jenis, jumlah) VALUES (?, ?, 'Tutor', 'Penarikan', ?)")
                    ->execute([$uid, $idPenarikan, -$jumlah]);

                $conn->query("INSERT INTO Notifikasi (id_user, judul, pesan) SELECT id_user, 'Pengajuan penarikan saldo', 'Ada pengajuan penarikan saldo tutor baru.' FROM Users WHERE role = 'Admin'");
                $conn->commit();
                $_SESSION['flash']['success'] = 'Pengajuan penarikan sebesar ' . rupiah($jumlah) . ' berhasil dikirim.';
            }
        } catch (Throwable $e) {
            $conn->rollback();
            $_SESSION['flash']['error'] = 'Gagal memproses pengajuan penarikan. Silakan coba lagi.';
        }
    }
    header('Location: wallet.php');
    exit;
}

$st = $conn->prepare("
    SELECT m.*, p.status AS status_penarikan
    FROM Mutasi_Saldo m
    LEFT JOIN Penarikan p ON p.id_penarikan = m.id_penarikan
    WHERE m.id_user = ?
    ORDER BY m.waktu DESC
    LIMIT 30
");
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
        <h2>Saldo &amp; Penarikan</h2>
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
                <div class="form-group" style="margin:0;">
                    <label>Jumlah (min. 10.000)</label>
                    <input type="number" name="jumlah" min="10000" max="<?= max(10000, $saldo) ?>" step="1000" class="form-control" required>
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Nama Bank / E-Wallet</label>
                    <input type="text" name="nama_bank" class="form-control" placeholder="BCA / BNI / GoPay" required>
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Nomor Rekening</label>
                    <input type="text" name="nomor_rekening" class="form-control" placeholder="Angka 6–25 digit" required>
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Atas Nama</label>
                    <input type="text" name="atas_nama" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-primary" <?= $saldo < 10000 ? 'disabled' : '' ?>>Ajukan Penarikan</button>
            </form>
        </div>

        <div class="card" style="margin-bottom:1.5rem; overflow-x:auto;">
            <h3>Riwayat Penarikan</h3>
            <?php if ($penarikan): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Jumlah</th>
                            <th>Rekening</th>
                            <th>Status</th>
                            <th>Ref / Alasan</th>
                        </tr>
                    </thead>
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
                <div style="text-align:center; padding:2rem 1rem;">
                    <div style="font-size:2.2rem; margin-bottom:0.4rem;">🏦</div>
                    <p class="text-muted" style="margin:0;">Belum ada pengajuan penarikan saldo.</p>
                </div>
            <?php endif; ?>
        </div>

        <div class="card" style="overflow-x:auto;">
            <h3>Mutasi Saldo</h3>
            <?php if ($mutasi): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Jenis</th>
                            <th>Status</th>
                            <th>Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mutasi as $m): ?>
                            <tr>
                                <td><?= date('d M Y H:i', strtotime($m['waktu'])) ?></td>
                                <td><?= htmlspecialchars($m['jenis']) ?></td>
                                <td>
                                    <?php if ($m['jenis'] === 'Pengembalian Penarikan'): ?>
                                        <span class="badge badge-success">Dikembalikan</span>
                                    <?php elseif (!empty($m['status_penarikan'])): ?>
                                        <span class="badge <?= status_badge_class($m['status_penarikan']) ?>"><?= htmlspecialchars($m['status_penarikan']) ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-success">Berhasil</span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-weight:700; color:<?= $m['jumlah'] >= 0 ? '#16a34a' : '#dc2626' ?>;">
                                    <?= $m['jumlah'] >= 0 ? '+' : '' ?><?= rupiah($m['jumlah']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div style="text-align:center; padding:2rem 1rem;">
                    <div style="font-size:2.2rem; margin-bottom:0.4rem;">📒</div>
                    <p class="text-muted" style="margin:0;">Belum ada mutasi saldo.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
    (() => {
        let lastSig = null;
        document.addEventListener("peers:realtime", async (e) => {
            const sig = e.detail?.withdrawals_sig;
            if (typeof sig !== "string") return;
            if (lastSig === null) {
                lastSig = sig;
                return;
            }
            if (sig === lastSig) return;
            lastSig = sig;

            // Jangan timpa saat tutor sedang ngetik di form tarik saldo
            const active = document.activeElement;
            if (active && ["INPUT", "TEXTAREA", "SELECT"].includes(active.tagName)) return;

            try {
                const res = await fetch(window.location.href, {
                    credentials: "same-origin",
                    cache: "no-store"
                });
                const doc = new DOMParser().parseFromString(await res.text(), "text/html");
                const newMain = doc.querySelector(".dashboard-main");
                const curMain = document.querySelector(".dashboard-main");
                if (newMain && curMain) curMain.innerHTML = newMain.innerHTML;
            } catch (_) {}
        });
    })();
</script>
<script>
    (() => {
        let lastSig = null;
        let refreshing = false;

        document.addEventListener("peers:realtime", async (e) => {
            const sig = e.detail?.withdrawals_sig;
            const bal = e.detail?.balance?.amount;
            const key = (typeof sig === "string" ? sig : "") + "|bal:" + String(bal ?? "");

            if (lastSig === null) {
                lastSig = key;
                return;
            }
            if (key === lastSig || refreshing) return;

            // Jangan timpa saat tutor lagi ngetik di form Ajukan Penarikan
            const active = document.activeElement;
            if (active && active.closest("form") && ["INPUT", "TEXTAREA", "SELECT"].includes(active.tagName)) return;

            refreshing = true;
            try {
                const url = window.location.pathname + window.location.search + (window.location.search ? "&" : "?") + "_rt=" + Date.now();
                const res = await fetch(url, {
                    credentials: "same-origin",
                    cache: "no-store"
                });
                if (!res.ok) return;
                const doc = new DOMParser().parseFromString(await res.text(), "text/html");
                const newMain = doc.querySelector(".dashboard-main");
                const curMain = document.querySelector(".dashboard-main");
                if (newMain && curMain) {
                    curMain.innerHTML = newMain.innerHTML;
                    lastSig = key;
                }
            } catch (_) {} finally {
                refreshing = false;
            }
        });
    })();
</script>

<?php require_once __DIR__ . '/../components/footer.php'; ?>