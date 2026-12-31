<?php
require_once __DIR__ . '/../config/config.php';

$currentScript = basename($_SERVER['SCRIPT_NAME']);
$base          = peers_base_url();

$pendingTutorsCount      = 0;
$pendingMaterialsCount   = 0;
$pendingWithdrawalsCount = 0;
$unreadNotifCount        = 0;

if (isset($conn) && isset($_SESSION['user_id'])) {
    $idUser = (int) $_SESSION['user_id'];

    $pendingTutorsCount      = (int) $conn->query("SELECT COUNT(*) FROM Tutor_Mata_Kuliah WHERE status_verifikasi = 'Menunggu'")->fetch_row()[0];
    $pendingMaterialsCount   = (int) $conn->query("SELECT COUNT(*) FROM Materi WHERE status = 'Menunggu'")->fetch_row()[0];
    $pendingWithdrawalsCount = (int) $conn->query("SELECT COUNT(*) FROM Penarikan WHERE status IN ('Diajukan','Diproses')")->fetch_row()[0];

    $st = $conn->prepare("SELECT COUNT(*) FROM Notifikasi WHERE id_user = ? AND sudah_dibaca = 0");
    $st->execute([$idUser]);
    $unreadNotifCount = (int) $st->get_result()->fetch_row()[0];
}

$adminMenu = [
    ['dashboard.php',     '📊', 'Overview',           0,                        ''],
    ['tutors.php',        '👨‍🏫', 'Verifikasi Tutor',   $pendingTutorsCount,      'admin-pending-tutors'],
    ['materials.php',     '📄', 'Moderasi Materi',    $pendingMaterialsCount,   'admin-pending-materials'],
    ['subjects.php',      '📚', 'Mata Kuliah',        0,                        ''],
    ['bookings.php',      '📅', 'Sesi Tutoring',      0,                        ''],
    ['payments.php',      '💳', 'Pembayaran',         0,                        ''],
    ['withdrawals.php',   '💰', 'Penarikan Saldo',    $pendingWithdrawalsCount, 'admin-pending-withdrawals'],
    ['reviews.php',       '⭐', 'Ulasan Sesi',        0,                        ''],
    ['users.php',         '👥', 'Kelola Users',       0,                        ''],
    ['notifications.php', '🔔', 'Notifikasi',         $unreadNotifCount,        'notifications-unread'],
];
?>
<aside class="dashboard-sidebar">
    <div class="text-muted" style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; margin: 0.5rem 0;">Admin Panel</div>
    <ul class="sidebar-nav">
        <?php foreach ($adminMenu as [$file, $ikon, $label, $count, $rtKey]): ?>
            <li class="sidebar-item <?= $currentScript === $file ? 'active' : '' ?>">
                <a href="<?= $base ?>/admin/<?= $file ?>" style="display:flex; justify-content:space-between; align-items:center;">
                    <span><span class="icon"><?= $ikon ?></span> <?= $label ?></span>
                    <?php if ($rtKey !== ''): ?>
                        <span class="badge <?= $file === 'notifications.php' ? 'badge-danger' : 'badge-warning' ?>"
                              data-realtime="<?= $rtKey ?>"
                              style="display: <?= $count > 0 ? 'inline-flex' : 'none' ?>;">
                            <?= $count ?>
                        </span>
                    <?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</aside>
