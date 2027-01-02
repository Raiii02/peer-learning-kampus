<?php
require_once __DIR__ . '/../config/config.php';

$uid     = (int) ($_SESSION['user_id'] ?? 0);
$current = basename($_SERVER['SCRIPT_NAME']);
$folder  = basename(dirname($_SERVER['SCRIPT_NAME']));
$base    = peers_base_url();

$st = $conn->prepare("SELECT 1 FROM Tutor_Mata_Kuliah WHERE id_user = ? AND status_verifikasi = 'Disetujui' LIMIT 1");
$st->execute([$uid]);
$isTutor = (bool) $st->get_result()->fetch_row();

$st = $conn->prepare("SELECT COUNT(*) FROM Notifikasi WHERE id_user = ? AND sudah_dibaca = 0");
$st->execute([$uid]);
$unread = (int) $st->get_result()->fetch_row()[0];

$st = $conn->prepare("SELECT COUNT(*) FROM Sesi_Tutoring s JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk WHERE t.id_user = ? AND s.status IN ('Menunggu','Dibayar','Menunggu Pembayaran') AND TIMESTAMP(j.tanggal, j.jam_mulai) >= NOW()");
$st->execute([$uid]);
$incoming = (int) $st->get_result()->fetch_row()[0];

$menu = [
    'Mahasiswa' => [
        ['mahasiswa', 'dashboard.php', '📊', 'Overview', 0, ''],
        ['mahasiswa', 'tutors.php',    '🔍', 'Cari Tutor', 0, ''],
        ['mahasiswa', 'bookings.php',  '📅', 'Sesi Saya', 0, ''],
        ['mahasiswa', 'materials.php', '📖', 'Materi Kuliah', 0, ''],
        ['mahasiswa', 'payments.php',  '💳', 'Pembayaran', 0, ''],
        ['mahasiswa', 'progress.php',  '📈', 'Hasil Belajar', 0, ''],
        ['mahasiswa', 'reviews.php',   '⭐', 'Ulasan Saya', 0, ''],
    ],
];

if ($isTutor) {
    $menu['Tutor'] = [
        ['tutor', 'requests.php',     '📥', 'Permintaan Masuk', $incoming, 'tutor-incoming'],
        ['tutor', 'sessions.php',     '🗓️', 'Jadwal Mengajar', 0, ''],
        ['tutor', 'subjects.php',     '📚', 'Mata Kuliah Saya', 0, ''],
        ['tutor', 'availability.php', '🕒', 'Ketersediaan', 0, ''],
        ['tutor', 'wallet.php',       '💰', 'Saldo & Penarikan', 0, ''],
        ['tutor', 'reviews.php',      '💬', 'Ulasan Diterima', 0, ''],
    ];
}

$menu['Akun'] = [
    ['mahasiswa', 'notifications.php', '🔔', 'Notifikasi', $unread, 'notifications-unread'],
    ['mahasiswa', 'profile.php',       '👤', 'Profil', 0, ''],
    ['mahasiswa', 'settings.php',      '⚙️', 'Pengaturan', 0, ''],
    ['mahasiswa', 'daftar-tutor.php',  '🎓', $isTutor ? 'Tambah MK Tutor' : 'Daftar Jadi Tutor', 0, ''],
];
?>
<aside class="dashboard-sidebar">
    <?php foreach ($menu as $judul => $items): ?>
        <div class="text-muted" style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; margin: 1rem 0 0.5rem;"><?= $judul ?></div>
        <ul class="sidebar-nav">
            <?php foreach ($items as [$dir, $file, $ikon, $label, $badgeCount, $rtKey]): ?>
                <li class="sidebar-item <?= $folder === $dir && $current === $file ? 'active' : '' ?>">
                    <a href="<?= $base ?>/<?= $dir ?>/<?= $file ?>" style="display:flex; justify-content:space-between; align-items:center;">
                        <span style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><span class="icon"><?= $ikon ?></span> <?= $label ?></span>
                        <?php if ($rtKey !== ''): ?>
                            <span class="badge badge-danger"
                                data-realtime="<?= $rtKey ?>"
                                style="flex-shrink:0; display: <?= $badgeCount > 0 ? 'inline-flex' : 'none' ?>;">
                                <?= $badgeCount ?>
                            </span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>
</aside>