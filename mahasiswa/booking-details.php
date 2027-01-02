<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/midtrans.php';
require_role('mahasiswa');
date_default_timezone_set('Asia/Jakarta');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();
$id    = (int) ($_GET['id'] ?? 0);

$s = $conn->prepare("
    SELECT s.*, j.tanggal, j.jam_mulai, j.jam_selesai, j.metode, t.id_user AS id_tutor, m.nama_mk, u.nama AS tutor, u.email
    FROM Sesi_Tutoring s
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users u ON u.id_user = t.id_user
    WHERE s.id_sesi = ? AND s.id_peserta = ?
");
$s->execute([$id, $uid]);
$b = $s->get_result()->fetch_assoc();
if (!$b) {
    header('Location: bookings.php');
    exit;
}

$bisaBatal = ($b['status'] === 'Menunggu Pembayaran')
    && strtotime($b['tanggal'] . ' ' . $b['jam_mulai']) > time();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? 'batal';

    if ($aksi === 'batal' && $bisaBatal) {
        $conn->begin_transaction();
        $conn->prepare("UPDATE Pembayaran SET status = 'Dibatalkan', snap_token = NULL WHERE id_sesi = ? AND status = 'Menunggu'")->execute([$id]);
        $conn->prepare("UPDATE Sesi_Tutoring SET status = 'Dibatalkan' WHERE id_sesi = ?")->execute([$id]);
        $conn->prepare("UPDATE Jadwal_Tutor SET status_slot = 'Tersedia' WHERE id_jadwal = ?")->execute([$b['id_jadwal']]);
        $conn->prepare("INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, 'Sesi dibatalkan', 'Peserta membatalkan sesi tutoring.')")->execute([$b['id_tutor'], $id]);
        $conn->commit();
        $_SESSION['flash']['success'] = 'Sesi berhasil dibatalkan.';
    } elseif ($aksi === 'ganti_metode' && $b['status'] === 'Menunggu Pembayaran') {
        $conn->prepare("UPDATE Pembayaran SET status = 'Dibatalkan', snap_token = NULL WHERE id_sesi = ? AND status = 'Menunggu' AND gateway = 'Midtrans'")
            ->execute([$id]);
        $_SESSION['flash']['success'] = 'Metode lama dibatalkan. Klik Bayar Sekarang untuk pilih metode baru.';
    } elseif ($aksi === 'bayar' && $b['status'] === 'Menunggu Pembayaran') {
        $metode  = $_POST['metode'] ?? 'QRIS';
        $jumlah  = (float) $b['tarif_saat_booking'];
        $orderId = 'ORD-' . $id . '-' . strtoupper(bin2hex(random_bytes(3)));
        $trxId   = 'SIM-' . time() . '-' . $id;

        $conn->begin_transaction();
        $cek = $conn->prepare("SELECT id_pembayaran FROM Pembayaran WHERE id_sesi = ? AND status = 'Menunggu' LIMIT 1");
        $cek->execute([$id]);
        $pay = $cek->get_result()->fetch_assoc();

        if ($pay) {
            $conn->prepare("UPDATE Pembayaran SET metode = ?, gateway_transaction_id = ?, status = 'Lunas', waktu_bayar = NOW() WHERE id_pembayaran = ?")
                ->execute([$metode, $trxId, $pay['id_pembayaran']]);
        } else {
            $conn->prepare("
                INSERT INTO Pembayaran (id_sesi, order_id, gateway, gateway_transaction_id, jumlah, persentase_komisi, jumlah_komisi, jumlah_tutor, metode, status, waktu_bayar)
                VALUES (?, ?, 'Simulasi', ?, ?, 0.00, 0.00, ?, ?, 'Lunas', NOW())
            ")->execute([$id, $orderId, $trxId, $jumlah, $jumlah, $metode]);
        }

        $conn->prepare("UPDATE Sesi_Tutoring SET status = 'Dibayar' WHERE id_sesi = ?")->execute([$id]);
        if ($jumlah > 0) {
            $conn->prepare("
                INSERT INTO Mutasi_Saldo (id_user, id_sesi, jenis_akun, jenis, jumlah)
                VALUES (?, ?, 'Tutor', 'Pendapatan Sesi', ?)
            ")->execute([$b['id_tutor'], $id, $jumlah]);
        }
        $conn->prepare("INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, 'Pembayaran diterima', 'Peserta telah membayar sesi. Silakan konfirmasi jadwal!')")
            ->execute([$b['id_tutor'], $id]);
        $conn->commit();
        $_SESSION['flash']['success'] = 'Pembayaran berhasil dikonfirmasi (simulasi). Menunggu konfirmasi tutor.';
    } elseif ($aksi === 'ulasan' && $b['status'] === 'Selesai') {
        $rating   = (int) ($_POST['rating'] ?? 0);
        $komentar = trim($_POST['komentar'] ?? '');
        if ($rating >= 1 && $rating <= 5) {
            $conn->prepare("
                INSERT INTO Ulasan_Sesi (id_sesi, rating, komentar)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE rating = VALUES(rating), komentar = VALUES(komentar)
            ")->execute([$id, $rating, $komentar ?: null]);
            $conn->prepare("INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, 'Ulasan baru diterima', ?)")
                ->execute([$b['id_tutor'], $id, "Peserta memberi rating $rating/5 untuk sesi {$b['topik']}."]);
            $_SESSION['flash']['success'] = 'Ulasan berhasil disimpan. Terima kasih!';
        } else {
            $_SESSION['flash']['error'] = 'Pilih rating 1 sampai 5.';
        }
    } elseif ($aksi === 'hasil' && in_array($b['status'], ['Diterima', 'Selesai'], true)) {
        $tahap = in_array($_POST['tahap'] ?? '', ['Sebelum', 'Sesudah'], true) ? $_POST['tahap'] : '';
        $jenis = in_array($_POST['jenis_asesmen'] ?? '', ['Kuis', 'Tugas', 'UTS', 'Mini-tes'], true) ? $_POST['jenis_asesmen'] : 'Mini-tes';
        $nilai = max(0, min(100, (float) ($_POST['nilai'] ?? 0)));
        $tgl   = $_POST['tanggal'] ?? date('Y-m-d');

        $cekSt = $conn->prepare("SELECT tahap FROM Hasil_Belajar WHERE id_sesi = ?");
        $cekSt->execute([$id]);
        $existing = array_column($cekSt->get_result()->fetch_all(MYSQLI_ASSOC), 'tahap');
        $hasPre   = in_array('Sebelum', $existing, true);
        $hasPost  = in_array('Sesudah', $existing, true);

        if ($hasPre && $hasPost) {
            $_SESSION['flash']['error'] = 'Nilai Sebelum & Sesudah sudah lengkap dan terkunci.';
        } elseif ($tahap === 'Sebelum') {
            if ($hasPre) {
                $_SESSION['flash']['error'] = 'Nilai tahap Sebelum sudah pernah diisi.';
            } else {
                $conn->prepare("INSERT INTO Hasil_Belajar (id_sesi, tahap, jenis_asesmen, nilai, tanggal) VALUES (?, 'Sebelum', ?, ?, ?)")
                    ->execute([$id, $jenis, $nilai, $tgl]);
                $_SESSION['flash']['success'] = 'Nilai Sebelum sesi berhasil disimpan.';
            }
        } elseif ($tahap === 'Sesudah') {
            if ($b['status'] !== 'Selesai') {
                $_SESSION['flash']['error'] = 'Sesi harus berstatus Selesai terlebih dahulu untuk mengisi Nilai Sesudah.';
            } elseif (!$hasPre) {
                $_SESSION['flash']['error'] = 'Isi Nilai Sebelum terlebih dahulu sebelum menginput Nilai Sesudah.';
            } elseif ($hasPost) {
                $_SESSION['flash']['error'] = 'Nilai tahap Sesudah sudah pernah diisi.';
            } else {
                $conn->prepare("INSERT INTO Hasil_Belajar (id_sesi, tahap, jenis_asesmen, nilai, tanggal) VALUES (?, 'Sesudah', ?, ?, ?)")
                    ->execute([$id, $jenis, $nilai, $tgl]);
                $_SESSION['flash']['success'] = 'Nilai Sesudah sesi berhasil disimpan.';
            }
        } else {
            $_SESSION['flash']['error'] = 'Tahap penilaian tidak valid.';
        }
    }

    header("Location: booking-details.php?id=$id");
    exit;
}

$st = $conn->prepare("SELECT * FROM Ulasan_Sesi WHERE id_sesi = ? LIMIT 1");
$st->execute([$id]);
$ulasan = $st->get_result()->fetch_assoc();

$st = $conn->prepare("SELECT * FROM Hasil_Belajar WHERE id_sesi = ? ORDER BY FIELD(tahap,'Sebelum','Sesudah'), tanggal");
$st->execute([$id]);
$hasilList = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$st = $conn->prepare("SELECT * FROM Pembayaran WHERE id_sesi = ? ORDER BY waktu_dibuat DESC LIMIT 1");
$st->execute([$id]);
$pembayaran = $st->get_result()->fetch_assoc();

if (
    $b['status'] === 'Menunggu Pembayaran'
    && $pembayaran
    && $pembayaran['status'] === 'Menunggu'
    && ($pembayaran['gateway'] ?? '') === 'Midtrans'
    && midtrans_is_configured()
) {
    $cek = midtrans_check_status($pembayaran['order_id']);
    if ($cek['ok']) {
        $d      = $cek['data'];
        $ts     = $d['transaction_status'] ?? '';
        $fs     = $d['fraud_status'] ?? '';
        $trxId  = $d['transaction_id'] ?? null;
        $metode = strtoupper(str_replace('_', ' ', $d['payment_type'] ?? 'Midtrans'));
        if ($metode === 'BANK TRANSFER' && !empty($d['va_numbers'][0]['bank'])) {
            $metode = 'VA ' . strtoupper($d['va_numbers'][0]['bank']);
        }

        if ($ts === 'settlement' || ($ts === 'capture' && $fs !== 'challenge')) {
            $conn->begin_transaction();
            try {
                $upd = $conn->prepare("UPDATE Pembayaran SET status='Lunas', gateway_transaction_id=?, metode=?, waktu_bayar=COALESCE(waktu_bayar, NOW()), payload_notifikasi=? WHERE id_pembayaran=? AND status='Menunggu'");
                $upd->execute([$trxId, mb_substr($metode, 0, 50), json_encode($d), (int) $pembayaran['id_pembayaran']]);
                if ($upd->affected_rows === 1) {
                    $conn->prepare("UPDATE Sesi_Tutoring SET status='Dibayar' WHERE id_sesi=? AND status='Menunggu Pembayaran'")
                        ->execute([$id]);
                    $jumlahTutor = (float) $pembayaran['jumlah_tutor'];
                    if ($jumlahTutor > 0) {
                        $conn->prepare("INSERT INTO Mutasi_Saldo (id_user, id_sesi, jenis_akun, jenis, jumlah) VALUES (?, ?, 'Tutor', 'Pendapatan Sesi', ?)")
                            ->execute([(int) $b['id_tutor'], $id, $jumlahTutor]);
                    }
                    $conn->prepare("INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, 'Pembayaran diterima', ?)")
                        ->execute([(int) $b['id_tutor'], $id, 'Peserta telah melunasi sesi "' . $b['topik'] . '" via Midtrans (' . $metode . ').']);
                }
                $conn->commit();
                $b['status'] = 'Dibayar';
                $pembayaran['status'] = 'Lunas';
                $pembayaran['metode'] = $metode;
                $bisaBatal = false;
            } catch (Throwable $e) {
                $conn->rollback();
            }
        } elseif ($ts === 'expire') {
            $conn->begin_transaction();
            try {
                $conn->prepare("UPDATE Pembayaran SET status='Kedaluwarsa' WHERE id_pembayaran=? AND status='Menunggu'")->execute([(int) $pembayaran['id_pembayaran']]);
                $conn->prepare("UPDATE Sesi_Tutoring SET status='Dibatalkan' WHERE id_sesi=? AND status='Menunggu Pembayaran'")->execute([$id]);
                $conn->prepare("UPDATE Jadwal_Tutor SET status_slot='Tersedia' WHERE id_jadwal=?")->execute([(int) $b['id_jadwal']]);
                $conn->commit();
                $b['status'] = 'Dibatalkan';
                $pembayaran['status'] = 'Kedaluwarsa';
                $bisaBatal = false;
            } catch (Throwable $e) {
                $conn->rollback();
            }
        }
    }
}

$pageTitle = 'Detail Sesi - PEERS';
$navTitle  = 'Detail Sesi';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <div class="card" style="max-width:780px; margin-bottom:1.5rem;">
            <span class="badge <?= status_badge_class($b['status']) ?>"><?= htmlspecialchars($b['status'], ENT_QUOTES, 'UTF-8') ?></span>
            <h2 style="margin-top:0.5rem;"><?= htmlspecialchars($b['topik'], ENT_QUOTES, 'UTF-8') ?></h2>
            <p class="text-muted"><?= htmlspecialchars($b['nama_mk'], ENT_QUOTES, 'UTF-8') ?></p>
            <p>Tutor: <strong><?= htmlspecialchars($b['tutor'], ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars($b['email'], ENT_QUOTES, 'UTF-8') ?>)</p>
            <p>📅 <?= date('d M Y', strtotime($b['tanggal'])) ?>, <?= substr($b['jam_mulai'], 0, 5) ?>–<?= substr($b['jam_selesai'], 0, 5) ?> (<?= htmlspecialchars($b['metode'], ENT_QUOTES, 'UTF-8') ?>)</p>
            <p>Tarif: <strong><?= $b['tarif_saat_booking'] > 0 ? rupiah($b['tarif_saat_booking']) . '/jam' : 'Gratis' ?></strong></p>

            <?php if ($pembayaran): ?>
                <p>Pembayaran: <code><?= htmlspecialchars($pembayaran['order_id'], ENT_QUOTES, 'UTF-8') ?></code> — <span class="badge <?= status_badge_class($pembayaran['status']) ?>"><?= htmlspecialchars($pembayaran['status'], ENT_QUOTES, 'UTF-8') ?></span> (<?= htmlspecialchars($pembayaran['metode'], ENT_QUOTES, 'UTF-8') ?>)</p>
            <?php endif; ?>

            <?php if ($b['status'] === 'Menunggu Pembayaran' && $pembayaran && $pembayaran['status'] === 'Menunggu' && !empty($pembayaran['waktu_kedaluwarsa'])): ?>
                <p style="font-size:0.9rem; color:#b45309;">
                    ⏳ Batas waktu bayar: <strong><?= date('d M Y, H:i', strtotime($pembayaran['waktu_kedaluwarsa'])) ?> WIB</strong> (otomatis dibatalkan jika lewat 24 jam).
                </p>
            <?php endif; ?>

            <?php if ($b['catatan_tutor']): ?>
                <?php $isLink = filter_var($b['catatan_tutor'], FILTER_VALIDATE_URL) && preg_match('/^https?:\/\//i', $b['catatan_tutor']); ?>
                <div style="margin-top:0.75rem; padding:0.75rem; background:var(--bg-secondary, #f5f7fb); border-radius:8px;">
                    <?php if ($isLink): ?>
                        <strong>Link Pertemuan Online:</strong><br>
                        <a href="<?= htmlspecialchars($b['catatan_tutor'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-primary btn-sm" style="margin-top:0.4rem;">🎥 Gabung Sesi Online</a>
                    <?php else: ?>
                        <strong><?= $b['metode'] === 'Tatap Muka' ? 'Lokasi / Ruangan' : 'Catatan Tutor' ?>:</strong> <?= nl2br(htmlspecialchars($b['catatan_tutor'], ENT_QUOTES, 'UTF-8')) ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div style="margin-top:1.25rem; display:flex; gap:0.6rem; flex-wrap:wrap; align-items:center;">
                <a href="bookings.php" class="btn btn-outline">Kembali</a>

                <?php if ($b['status'] === 'Menunggu Pembayaran' && (float) $b['tarif_saat_booking'] > 0): ?>
                    <?php if (midtrans_is_configured()): ?>
                        <button type="button" id="btn-midtrans-pay" class="btn btn-success" data-sesi="<?= (int) $id ?>" data-csrf="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                            💳 Bayar Sekarang (<?= rupiah($b['tarif_saat_booking']) ?>)
                        </button>
                        <?php if ($pembayaran && $pembayaran['status'] === 'Menunggu' && ($pembayaran['gateway'] ?? '') === 'Midtrans'): ?>
                            <form method="POST" style="display:inline;" onsubmit="return confirmAction({
                                form: this,
                                title: 'Ganti Metode Pembayaran?',
                                subtitle: 'Tagihan lama akan dibatalkan supaya kamu bisa memilih metode bayar baru di Midtrans.',
                                confirmText: 'Ya, Ganti',
                                cancelText: 'Kembali'
                            });">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="aksi" value="ganti_metode">
                                <button type="submit" class="btn btn-outline">Ganti Metode</button>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <form method="POST" data-no-ajax style="display:inline;" onsubmit="return confirmAction({
                                form: this,
                                title: 'Ganti Metode Pembayaran?',
                                subtitle: 'Tagihan lama akan dibatalkan supaya kamu bisa memilih metode bayar baru di Midtrans.',
                                confirmText: 'Ya, Ganti',
                                cancelText: 'Kembali'
                            });">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="aksi" value="bayar">
                            <input type="hidden" name="metode" value="QRIS">
                            <button type="submit" class="btn btn-success">💳 Bayar Sekarang</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($bisaBatal):
                    $cancelSub   = json_encode('Sesi tutoring "' . $b['topik'] . '" akan dibatalkan dan slot jadwal akan dibuka kembali.', JSON_UNESCAPED_UNICODE);
                    $cancelAlert = json_encode('Tagihan pembayaran yang masih menunggu akan ikut dibatalkan.', JSON_UNESCAPED_UNICODE);
                ?>
                    <form method="POST" style="display:inline;" onsubmit='return confirmAction({
                        form: this,
                        title: "Batalkan Sesi?",
                        subtitle: <?= htmlspecialchars($cancelSub, ENT_QUOTES, 'UTF-8') ?>,
                        alertText: <?= htmlspecialchars($cancelAlert, ENT_QUOTES, 'UTF-8') ?>,
                        confirmText: "Ya, Batalkan",
                        cancelText: "Kembali",
                        buttonStyle: "danger"
                    });'>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="aksi" value="batal">
                        <button type="submit" class="btn btn-danger">Batalkan Sesi</button>
                    </form>
                <?php endif; ?>
            </div>

            <?php if ($b['status'] === 'Menunggu Pembayaran' && (float) $b['tarif_saat_booking'] > 0 && midtrans_is_configured()): ?>
                <div id="midtrans-msg" style="display:none; margin-top:0.85rem;"></div>
                <script src="<?= htmlspecialchars(midtrans_snap_js_url(), ENT_QUOTES, 'UTF-8') ?>" data-client-key="<?= htmlspecialchars(MIDTRANS_CLIENT_KEY, ENT_QUOTES, 'UTF-8') ?>"></script>
                <script>
                    (() => {
                        const btn = document.getElementById('btn-midtrans-pay');
                        const msgBox = document.getElementById('midtrans-msg');
                        if (!btn) return;

                        function showMsg(text, type) {
                            msgBox.style.display = 'block';
                            msgBox.className = 'alert alert-' + type;
                            msgBox.textContent = text;
                        }

                        async function startPay() {
                            window.__snapOpen = true;
                            btn.disabled = true;
                            const oldText = btn.textContent;
                            btn.textContent = 'Menyiapkan pembayaran...';
                            msgBox.style.display = 'none';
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
                                    window.__snapOpen = false;
                                    showMsg(data.error || 'Gagal membuat transaksi Midtrans.', 'danger');
                                    btn.disabled = false;
                                    btn.textContent = oldText;
                                    return;
                                }

                                if (typeof window.snap === 'undefined') {
                                    window.__snapOpen = false;
                                    showMsg('Modul pembayaran Midtrans belum siap. Coba refresh halaman atau klik Bayar lagi.', 'danger');
                                    btn.disabled = false;
                                    btn.textContent = oldText;
                                    return;
                                }

                                window.snap.pay(data.snap_token, {
                                    onSuccess: () => {
                                        showMsg('Pembayaran berhasil! Memuat ulang status...', 'success');
                                        setTimeout(() => location.replace('booking-details.php?id=<?= (int) $id ?>'), 1200);
                                    },
                                    onPending: () => {
                                        window.__snapOpen = false;
                                        showMsg('Menunggu pembayaran diselesaikan.', 'info');
                                        btn.disabled = false;
                                        btn.textContent = oldText;
                                    },
                                    onError: () => {
                                        window.__snapOpen = false;
                                        showMsg('Pembayaran gagal diproses. Silakan coba lagi.', 'danger');
                                        btn.disabled = false;
                                        btn.textContent = oldText;
                                    },
                                    onClose: () => {
                                        window.__snapOpen = false;
                                        btn.disabled = false;
                                        btn.textContent = oldText;
                                    }
                                });
                            } catch (_) {
                                window.__snapOpen = false;
                                showMsg('Koneksi ke server gagal. Coba beberapa saat lagi.', 'danger');
                                btn.disabled = false;
                                btn.textContent = oldText;
                            }
                        }

                        btn.addEventListener('click', startPay);
                    })();
                </script>
            <?php endif; ?>
        </div>

        <?php if ($b['status'] === 'Selesai'): ?>
            <div class="card" style="max-width:780px; margin-bottom:1.5rem;">
                <h3>⭐ Ulasan Sesi</h3>
                <form method="POST" style="margin-top:0.75rem;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="aksi" value="ulasan">
                    <div class="form-group">
                        <label>Rating (1–5)</label>
                        <select name="rating" class="form-control" style="max-width:160px;" required>
                            <?php for ($r = 5; $r >= 1; $r--): ?>
                                <option value="<?= $r ?>" <?= ($ulasan['rating'] ?? 5) == $r ? 'selected' : '' ?>><?= str_repeat('⭐', $r) ?> (<?= $r ?>)</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Komentar</label>
                        <textarea name="komentar" class="form-control" rows="3" placeholder="Gimana pengalaman belajar bareng tutor ini?"><?= htmlspecialchars($ulasan['komentar'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= $ulasan ? 'Update Ulasan' : 'Kirim Ulasan' ?></button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (in_array($b['status'], ['Diterima', 'Selesai'], true)): ?>
            <?php
            $hasilMap = [];
            foreach ($hasilList as $h) {
                $hasilMap[$h['tahap']] = $h;
            }
            $hasSebelum = isset($hasilMap['Sebelum']);
            $hasSesudah = isset($hasilMap['Sesudah']);
            $lengkap    = $hasSebelum && $hasSesudah;
            $isSelesai  = ($b['status'] === 'Selesai');
            ?>
            <div class="card" style="max-width:780px; overflow-x:auto;">
                <h3>📈 Hasil Belajar (Sebelum vs Sesudah)</h3>
                <?php if ($hasilList): ?>
                    <table class="table" data-no-filter style="margin:0.85rem 0 1rem;">
                        <thead>
                            <tr>
                                <th>Tahap</th>
                                <th>Jenis Asesmen</th>
                                <th>Nilai</th>
                                <th>Tanggal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($hasilList as $h): ?>
                                <tr>
                                    <td><span class="badge <?= $h['tahap'] === 'Sesudah' ? 'badge-success' : 'badge-warning' ?>"><?= htmlspecialchars($h['tahap'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td><?= htmlspecialchars($h['jenis_asesmen'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><strong><?= number_format((float) $h['nilai'], 1) ?></strong> / 100</td>
                                    <td><?= date('d M Y', strtotime($h['tanggal'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="text-muted" style="margin-top:0.5rem;">Belum ada nilai hasil belajar tercatat.</p>
                <?php endif; ?>

                <?php if ($lengkap): ?>
                    <?php
                    $delta  = (float) $hasilMap['Sesudah']['nilai'] - (float) $hasilMap['Sebelum']['nilai'];
                    $dClass = $delta > 0 ? 'badge-success' : ($delta < 0 ? 'badge-danger' : 'badge-secondary');
                    $dSign  = $delta > 0 ? '+' : '';
                    ?>
                    <div style="display:flex; align-items:center; gap:0.6rem; flex-wrap:wrap; margin-top:0.5rem;">
                        <span class="badge <?= $dClass ?>">Selisih: <?= $dSign . number_format($delta, 1) ?> poin</span>
                    </div>
                <?php elseif (!$isSelesai && $hasSebelum): ?>
                    <small class="text-muted">Nilai Sebelum sudah tersimpan. Nilai Sesudah bisa diisi setelah sesi ditandai <strong>Selesai</strong>.</small>
                <?php else:
                    $targetTahap = !$hasSebelum ? 'Sebelum' : 'Sesudah';
                ?>
                    <small class="text-muted" style="display:block; margin:0.5rem 0 0.65rem;">
                        <?php if (!$hasSebelum && $isSelesai): ?>
                            Isi <strong>Nilai Sebelum</strong> terlebih dahulu sebelum menginput Nilai Sesudah.
                        <?php elseif (!$hasSebelum): ?>
                            Catat nilai sebelum sesi (opsional).
                        <?php else: ?>
                            Sesi sudah selesai — silakan input <strong>Nilai Sesudah</strong>.
                        <?php endif; ?>
                    </small>
                    <form method="POST" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(140px, 1fr)); gap:0.75rem; align-items:end;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="aksi" value="hasil">
                        <input type="hidden" name="tahap" value="<?= $targetTahap ?>">
                        <div class="form-group" style="margin:0;">
                            <label>Tahap</label>
                            <input type="text" class="form-control" value="<?= $targetTahap ?>" disabled>
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label>Asesmen</label>
                            <select name="jenis_asesmen" class="form-control">
                                <option>Kuis</option>
                                <option>Tugas</option>
                                <option>UTS</option>
                                <option>Mini-tes</option>
                            </select>
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label>Nilai (0–100)</label>
                            <input type="number" name="nilai" min="0" max="100" step="0.5" placeholder="0–100" class="form-control" required>
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label>Tanggal</label>
                            <input type="date" name="tanggal" value="<?= date('Y-m-d') ?>" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Simpan Nilai <?= $targetTahap ?></button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($b['status'] === 'Menunggu Pembayaran'): ?>
    <script>
        (() => {
            let lastSig = null;
            document.addEventListener('peers:realtime', (ev) => {
                if (window.__snapOpen) return;
                const sig = ev.detail?.payments_sig;
                if (typeof sig !== 'string') return;
                if (lastSig === null) {
                    lastSig = sig;
                    return;
                }
                if (sig !== lastSig) {
                    lastSig = sig;
                    location.reload();
                }
            });
        })();
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../components/confirm-modal.php'; ?>
<?php require_once __DIR__ . '/../components/footer.php'; ?>