<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../components/notification_service.php';
require_role('mahasiswa');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'read' && isset($_POST['id'])) {
        markNotificationAsRead((int) $_POST['id'], $uid);
    } elseif ($aksi === 'read_all') {
        markAllNotificationsAsRead($uid);
        $_SESSION['flash']['success'] = 'Semua notifikasi ditandai dibaca.';
    } elseif ($aksi === 'delete' && isset($_POST['id'])) {
        deleteNotification((int) $_POST['id'], $uid);
    }
    header('Location: notifications.php');
    exit;
}

$data = getUserNotifications($uid, (int) ($_GET['page'] ?? 1), 20);

$pageTitle = 'Notifikasi - PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1.5rem;">
            <div>
                <h2 style="margin-bottom:0.15rem;">Notifikasi</h2>
                <p class="text-muted" style="margin:0; font-size:0.9rem;">Riwayat pembaruan sesi, materi, dan aktivitas akun kamu (WIB).</p>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                <input type="hidden" name="aksi" value="read_all">
                <button class="btn btn-outline btn-sm"><i class="bi bi-check2-all"></i> Tandai Semua Dibaca</button>
            </form>
        </div>
        <div class="card" style="padding:0.75rem !important;">
            <?php if ($data['items']): ?>
                <?php foreach ($data['items'] as $n): ?>
                    <div style="padding:1rem 1.15rem; border-radius:14px; margin-bottom:0.5rem; border:1px solid <?= $n['sudah_dibaca'] ? '#f1f5f9' : '#dcfce7' ?>; display:flex; justify-content:space-between; gap:1rem; align-items:flex-start; flex-wrap:wrap; background:<?= $n['sudah_dibaca'] ? '#ffffff' : '#f0fdf4' ?>;">
                        <div style="flex:1; min-width:220px;">
                            <div style="display:flex; align-items:center; gap:0.5rem; flex-wrap:wrap;">
                                <strong style="color:#0f172a;"><?= htmlspecialchars($n['judul']) ?></strong>
                                <?php if (!$n['sudah_dibaca']): ?>
                                    <span class="badge badge-success">Baru</span>
                                <?php endif; ?>
                            </div>
                            <p style="margin:0.3rem 0; color:#334155; font-size:0.92rem;"><?= htmlspecialchars($n['pesan']) ?></p>
                            <small class="text-muted" data-ts="<?= (int) strtotime($n['created_at']) ?>" data-time="<?= htmlspecialchars($n['created_at']) ?>" title="<?= date('d M Y H:i:s', strtotime($n['created_at'])) ?> WIB">
                                <?= date('d M Y H:i', strtotime($n['created_at'])) ?> WIB
                            </small>
                        </div>
                        <div style="display:flex; gap:0.4rem; flex-shrink:0;">
                            <?php if ($n['id_sesi']): ?>
                                <a href="booking-details.php?id=<?= (int) $n['id_sesi'] ?>" class="btn btn-outline btn-sm">Sesi</a>
                            <?php endif; ?>
                            <?php if (!$n['sudah_dibaca']): ?>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                    <input type="hidden" name="aksi" value="read">
                                    <input type="hidden" name="id" value="<?= (int) $n['id_notifikasi'] ?>">
                                    <button class="btn btn-outline btn-sm">Dibaca</button>
                                </form>
                            <?php endif; ?>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                <input type="hidden" name="aksi" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $n['id_notifikasi'] ?>">
                                <button class="btn btn-danger btn-sm">Hapus</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="text-muted" style="text-align:center; padding:2rem 0; margin:0;">Belum ada notifikasi.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>
