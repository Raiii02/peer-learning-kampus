<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/midtrans.php';
require_role('mahasiswa');
$token = csrf_token();

$uid = (int) $_SESSION['user_id'];
$st  = $conn->prepare("
    SELECT p.*, s.topik, s.status AS status_sesi, m.nama_mk, u.nama AS tutor
    FROM Pembayaran p
    JOIN Sesi_Tutoring s ON s.id_sesi = p.id_sesi
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users u ON u.id_user = t.id_user
    WHERE s.id_peserta = ?
    ORDER BY p.waktu_dibuat DESC
");
$st->execute([$uid]);
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Riwayat Pembayaran - PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Riwayat Pembayaran</h2>
        <div class="card" style="overflow-x:auto; margin-top:1.5rem;">
            <?php if ($rows): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Sesi & Tutor</th>
                            <th>Metode</th>
                            <th>Jumlah</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><code><?= htmlspecialchars($r['order_id']) ?></code><br><small class="text-muted"><?= date('d M Y H:i', strtotime($r['waktu_dibuat'])) ?></small></td>
                                <td><strong><?= htmlspecialchars($r['nama_mk']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($r['topik']) ?> · <?= htmlspecialchars($r['tutor']) ?></small></td>
                                <td><?= htmlspecialchars($r['metode']) ?></td>
                                <td><strong><?= rupiah($r['jumlah']) ?></strong></td>
                                <td><span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span></td>
                                <td style="white-space:nowrap;">
                                    <?php if ($r['status'] === 'Menunggu' && $r['status_sesi'] === 'Menunggu Pembayaran' && midtrans_is_configured()): ?>
                                        <button type="button" class="btn btn-success btn-sm js-midtrans-pay" data-sesi="<?= (int) $r['id_sesi'] ?>" data-csrf="<?= htmlspecialchars($token) ?>">Bayar</button>
                                    <?php endif; ?>
                                    <a href="booking-details.php?id=<?= (int) $r['id_sesi'] ?>" class="btn btn-outline btn-sm">Detail Sesi</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Belum ada riwayat pembayaran.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php if (midtrans_is_configured()): ?>
    <script src="<?= htmlspecialchars(midtrans_snap_js_url()) ?>" data-client-key="<?= htmlspecialchars(MIDTRANS_CLIENT_KEY) ?>"></script>
    <script>
        document.querySelectorAll('.js-midtrans-pay').forEach(function(btn) {
            btn.addEventListener('click', async function() {
                btn.disabled = true;
                const oldText = btn.textContent;
                btn.textContent = '...';
                try {
                    const res = await fetch('../api/midtrans_token.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({
                            id_sesi: Number(btn.dataset.sesi),
                            csrf_token: btn.dataset.csrf
                        })
                    });
                    const data = await res.json();
                    if (!res.ok || !data.ok || !data.snap_token) {
                        alert(data.error || 'Gagal membuat transaksi Midtrans.');
                        btn.disabled = false;
                        btn.textContent = oldText;
                        return;
                    }
                    window.snap.pay(data.snap_token, {
                        onSuccess: () => location.reload(),
                        onPending: () => location.reload(),
                        onError: () => {
                            alert('Pembayaran gagal.');
                            btn.disabled = false;
                            btn.textContent = oldText;
                        },
                        onClose: () => {
                            btn.disabled = false;
                            btn.textContent = oldText;
                        }
                    });
                } catch (e) {
                    alert('Koneksi ke server gagal.');
                    btn.disabled = false;
                    btn.textContent = oldText;
                }
            });
        });
    </script>
<?php endif; ?>
<?php require_once __DIR__ . '/../components/footer.php'; ?>