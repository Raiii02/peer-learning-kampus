<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
check_session_timeout();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'mahasiswa') {
    header('Location: ../index.php');
    exit;
}
date_default_timezone_set('Asia/Jakarta');
$uid = (int) $_SESSION['user_id'];
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
    exit('Token tidak valid');
}

$s = $conn->prepare("
    SELECT s.id_sesi, s.topik, s.status, j.tanggal, j.jam_mulai, j.jam_selesai, j.metode, m.nama_mk, u.nama AS tutor
    FROM Sesi_Tutoring s
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users u ON u.id_user = t.id_user
    WHERE s.id_peserta = ?
    ORDER BY j.tanggal DESC, j.jam_mulai DESC
");
$s->execute([$uid]);
$sesi = $s->get_result()->fetch_all(MYSQLI_ASSOC);

$navTitle  = 'Sesi Saya';
$pageTitle = 'Sesi Saya - PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <div class="card" style="display:flex; gap:.5rem; flex-wrap:wrap; align-items:center; margin-bottom:1.5rem;">
            <?php foreach (['' => 'Semua', 'Menunggu' => 'Menunggu', 'Menunggu Pembayaran' => 'Menunggu Pembayaran', 'Dibayar' => 'Dibayar', 'Diterima' => 'Diterima', 'Selesai' => 'Selesai', 'Dibatalkan' => 'Dibatalkan', 'Ditolak' => 'Ditolak'] as $v => $l): ?>
                <button type="button" class="btn btn-sm <?= $v === '' ? 'btn-primary' : 'btn-outline' ?>" data-status="<?= htmlspecialchars($v) ?>"><?= htmlspecialchars($l) ?></button>
            <?php endforeach; ?>
            <input id="cari" class="form-control" placeholder="Cari topik atau tutor" style="width:220px; margin-left:auto;">
        </div>

        <div id="grid-sesi" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(280px, 1fr)); gap:1rem">
            <?php foreach ($sesi as $b) require __DIR__ . '/../components/booking-card.php'; ?>
        </div>

        <div id="kosong" class="card" hidden style="text-align:center; padding:3rem 1.5rem; margin-top:0.5rem;">
            <div style="font-size:2.75rem; line-height:1; margin-bottom:0.75rem;">📅</div>
            <h3 style="margin:0 0 0.4rem;">Belum Ada Sesi</h3>
            <p id="kosong-desc" class="text-muted" style="max-width:420px; margin:0 auto 1.25rem;">
                Kamu belum memiliki sesi tutoring di kategori ini. Yuk cari tutor sesuai mata kuliah yang ingin kamu pelajari.
            </p>
            <a href="tutors.php" class="btn btn-primary">Cari Tutor</a>
        </div>

        <div id="halaman" style="display:flex; gap:.5rem; justify-content:center; margin-top:1.5rem"></div>

        <script>
            (() => {
                const kartu = [...document.querySelectorAll('.booking-card')];
                const tombol = document.querySelectorAll('[data-status]');
                const cari = document.getElementById('cari');
                const nav = document.getElementById('halaman');
                const kosong = document.getElementById('kosong');
                const kosongDesc = document.getElementById('kosong-desc');
                let status = '',
                    hal = 1;

                function tampil() {
                    const kata = cari.value.trim().toLowerCase();
                    const cocok = kartu.filter(k => (!status || k.dataset.s === status) && k.dataset.cari.includes(kata));
                    kartu.forEach(k => k.hidden = true);
                    cocok.slice((hal - 1) * 6, hal * 6).forEach(k => k.hidden = false);

                    kosong.hidden = cocok.length > 0;
                    if (cocok.length === 0) {
                        if (kata) {
                            kosongDesc.textContent = 'Tidak ada sesi yang cocok dengan pencarian "' + cari.value.trim() + '". Coba kata kunci lain.';
                        } else if (status) {
                            kosongDesc.textContent = 'Belum ada sesi dengan status "' + status + '".';
                        } else {
                            kosongDesc.textContent = 'Kamu belum memiliki sesi tutoring. Yuk cari tutor sesuai mata kuliah yang ingin kamu pelajari.';
                        }
                    }

                    nav.innerHTML = '';
                    const totalHal = Math.ceil(cocok.length / 6);
                    if (totalHal > 1) {
                        for (let i = 1; i <= totalHal; i++) {
                            const b = document.createElement('button');
                            b.textContent = i;
                            b.className = 'btn btn-sm ' + (i === hal ? 'btn-primary' : 'btn-outline');
                            b.onclick = () => {
                                hal = i;
                                tampil();
                            };
                            nav.appendChild(b);
                        }
                    }
                }
                tombol.forEach(t => t.onclick = () => {
                    status = t.dataset.status;
                    hal = 1;
                    tombol.forEach(x => x.className = 'btn btn-sm ' + (x === t ? 'btn-primary' : 'btn-outline'));
                    tampil();
                });
                cari.oninput = () => {
                    hal = 1;
                    tampil();
                };
                tampil();
            })();
        </script>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>