<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/midtrans.php';
require_once __DIR__ . '/../components/empty-state.php';
require_role('mahasiswa');
date_default_timezone_set('Asia/Jakarta');
$token = csrf_token();

$uid = (int) $_SESSION['user_id'];
$st  = $conn->prepare("
    SELECT p.*, s.topik, s.status AS status_sesi, j.tanggal, j.jam_mulai, j.jam_selesai, m.nama_mk, u.nama AS tutor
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

// Hitung ringkasan langsung dari $rows (0 query tambahan)
$totalLunasNominal    = 0.0;
$countLunas           = 0;
$totalMenungguNominal = 0.0;
$countMenunggu        = 0;

foreach ($rows as $r) {
    if ($r['status'] === 'Lunas') {
        $countLunas++;
        $totalLunasNominal += (float) $r['jumlah'];
    } elseif ($r['status'] === 'Menunggu' && $r['status_sesi'] === 'Menunggu Pembayaran') {
        $countMenunggu++;
        $totalMenungguNominal += (float) $r['jumlah'];
    }
}

$statusLabels = [
    ''            => 'Semua',
    'Menunggu'    => 'Menunggu',
    'Lunas'       => 'Lunas',
    'Gagal'       => 'Gagal',
    'Kedaluwarsa' => 'Kedaluwarsa',
];
if (in_array('Dibatalkan', array_column($rows, 'status'), true)) {
    $statusLabels['Dibatalkan'] = 'Dibatalkan';
}

$pageTitle = 'Riwayat Pembayaran - PEERS';
$navTitle  = 'Pembayaran';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Riwayat Pembayaran</h2>

        <div id="pay-msg" class="alert" hidden style="margin-top:1rem;"></div>

        <div class="pay-stats-grid">
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= rupiah($totalLunasNominal) ?></div>
                    <div class="stat-label">Total Pengeluaran</div>
                </div>
            </div>
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= $countMenunggu ?> Tagihan</div>
                    <div class="stat-label">Menunggu (<?= rupiah($totalMenungguNominal) ?>)</div>
                </div>
            </div>
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= $countLunas ?></div>
                    <div class="stat-label">Transaksi Lunas</div>
                </div>
            </div>
        </div>

        <?php if ($rows): ?>
            <div class="card" style="display:flex; gap:0.75rem; flex-wrap:wrap; align-items:center; justify-content:space-between; margin-bottom:1rem;">
                <div class="admin-filter-pills" id="pay-status-pills" style="flex:1 1 auto;">
                    <?php foreach ($statusLabels as $v => $l): ?>
                        <button type="button" class="btn btn-sm <?= $v === '' ? 'btn-primary' : 'btn-outline' ?>" data-pay-status="<?= htmlspecialchars($v, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($l, ENT_QUOTES, 'UTF-8') ?></button>
                    <?php endforeach; ?>
                </div>
                <input id="pay-search" type="search" class="form-control" placeholder="Cari order ID, MK, tutor..." style="width:240px; max-width:100%;">
            </div>

            <div style="margin-bottom:0.75rem;">
                <small id="pay-count" class="text-muted"></small>
            </div>
        <?php endif; ?>

        <div class="card" style="overflow-x:auto;">
            <?php if ($rows): ?>
                <table id="pay-table" class="table" data-no-filter>
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Sesi &amp; Tutor</th>
                            <th>Metode</th>
                            <th>Jumlah</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $isPendingActive = ($r['status'] === 'Menunggu' && $r['status_sesi'] === 'Menunggu Pembayaran');
                            $waktuBayarFmt   = !empty($r['waktu_bayar']) ? date('d M Y, H:i', strtotime($r['waktu_bayar'])) . ' WIB' : '-';
                            $jadwalFmt       = date('d M Y', strtotime($r['tanggal'])) . ', ' . substr($r['jam_mulai'], 0, 5) . '–' . substr($r['jam_selesai'], 0, 5) . ' WIB';
                            $receiptData     = [
                                'order_id'    => $r['order_id'],
                                'mk'          => $r['nama_mk'],
                                'topik'       => $r['topik'],
                                'tutor'       => $r['tutor'],
                                'jadwal'      => $jadwalFmt,
                                'metode'      => $r['metode'],
                                'status'      => $r['status'],
                                'waktu_bayar' => $waktuBayarFmt,
                                'jumlah'      => rupiah($r['jumlah']),
                            ];
                        ?>
                            <tr data-status="<?= htmlspecialchars($r['status'], ENT_QUOTES, 'UTF-8') ?>">
                                <td>
                                    <code><?= htmlspecialchars($r['order_id'], ENT_QUOTES, 'UTF-8') ?></code><br>
                                    <small class="text-muted"><?= date('d M Y H:i', strtotime($r['waktu_dibuat'])) ?> WIB</small>
                                    <?php if ($isPendingActive && !empty($r['waktu_kedaluwarsa'])): ?>
                                        <span class="pay-deadline">⏳ Batas: <?= date('d M, H:i', strtotime($r['waktu_kedaluwarsa'])) ?> WIB</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($r['nama_mk'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                    <small class="text-muted"><?= htmlspecialchars($r['topik'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($r['tutor'], ENT_QUOTES, 'UTF-8') ?></small>
                                </td>
                                <td><?= htmlspecialchars($r['metode'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><strong><?= rupiah($r['jumlah']) ?></strong></td>
                                <td><span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td style="white-space:nowrap;">
                                    <?php if ($isPendingActive && midtrans_is_configured()): ?>
                                        <button type="button" class="btn btn-success btn-sm js-midtrans-pay" data-sesi="<?= (int) $r['id_sesi'] ?>" data-csrf="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">Bayar</button>
                                        <a href="booking-details.php?id=<?= (int) $r['id_sesi'] ?>" class="btn btn-outline btn-sm">Cek Status</a>
                                    <?php elseif ($r['status'] === 'Lunas'): ?>
                                        <button type="button" class="btn btn-outline btn-sm js-open-receipt" data-receipt="<?= htmlspecialchars(json_encode($receiptData, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">Struk</button>
                                    <?php endif; ?>
                                    <a href="booking-details.php?id=<?= (int) $r['id_sesi'] ?>" class="btn btn-outline btn-sm">Detail Sesi</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div id="pay-empty" hidden>
                    <?php
                    render_empty_state([
                        'icon'        => '🔍',
                        'title'       => 'Transaksi Tidak Ditemukan',
                        'description' => 'Coba ubah filter status atau kata kunci pencarian.',
                        'compact'     => true,
                    ]);
                    ?>
                </div>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '💳',
                    'title'       => 'Belum Ada Riwayat Pembayaran',
                    'description' => 'Tagihan dan bukti pembayaran sesi tutoring berbayar akan muncul di sini.',
                    'cta_label'   => 'Cari Tutor',
                    'cta_url'     => 'tutors.php',
                ]);
                ?>
            <?php endif; ?>
        </div>

        <?php if ($rows): ?>
            <div id="pay-pager" class="admin-filter-pills" style="justify-content:center; margin-top:1.25rem;"></div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Struk Pembayaran (Print-friendly) -->
<div id="receiptModal" class="receipt-overlay" role="dialog" aria-modal="true" aria-labelledby="receiptTitle">
    <div class="receipt-card">
        <div class="receipt-brand">
            <div>
                <h3 id="receiptTitle" class="receipt-brand-title">PEERS</h3>
                <small class="text-muted">Bukti Pembayaran Sesi Tutoring</small>
            </div>
            <span id="rc-status" class="badge badge-success">Lunas</span>
        </div>

        <div class="receipt-row"><span>Order ID</span><strong id="rc-order">-</strong></div>
        <div class="receipt-row"><span>Mata Kuliah</span><strong id="rc-mk">-</strong></div>
        <div class="receipt-row"><span>Topik</span><strong id="rc-topik">-</strong></div>
        <div class="receipt-row"><span>Tutor</span><strong id="rc-tutor">-</strong></div>
        <div class="receipt-row"><span>Jadwal</span><strong id="rc-jadwal">-</strong></div>
        <div class="receipt-row"><span>Metode</span><strong id="rc-metode">-</strong></div>
        <div class="receipt-row"><span>Waktu Bayar</span><strong id="rc-waktu">-</strong></div>

        <div class="receipt-total">
            <span>Total Dibayar</span>
            <span id="rc-jumlah">Rp0</span>
        </div>

        <div class="receipt-actions">
            <button type="button" class="btn btn-outline btn-sm" id="rc-close">Tutup</button>
            <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">Cetak / Simpan PDF</button>
        </div>
    </div>
</div>

<script src="<?= peers_base_url(); ?>/assets/js/pages/mahasiswa-payments.js?v=<?= function_exists('peers_asset_ver') ? peers_asset_ver('assets/js/pages/mahasiswa-payments.js') : 1; ?>"></script>

<?php if (midtrans_is_configured()): ?>
    <script src="<?= htmlspecialchars(midtrans_snap_js_url(), ENT_QUOTES, 'UTF-8') ?>" data-client-key="<?= htmlspecialchars(MIDTRANS_CLIENT_KEY, ENT_QUOTES, 'UTF-8') ?>"></script>
    <script src="<?= peers_base_url(); ?>/assets/js/pages/mahasiswa-payments-receipt.js?v=<?= function_exists('peers_asset_ver') ? peers_asset_ver('assets/js/pages/mahasiswa-payments-receipt.js') : 1; ?>"></script>
<?php endif; ?>
<?php require_once __DIR__ . '/../components/footer.php'; ?>