<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/notification_service.php';

if (!empty($_SESSION['user_id'])):
    $userId       = (int) $_SESSION['user_id'];
    $unreadCount  = getUnreadNotificationCount($userId);
    $recentNotifs = getUserNotifications($userId, 1, 5)['items'];
    $role         = strtolower($_SESSION['role'] ?? '');
    $docRootDd    = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $projRootDd   = str_replace('\\', '/', dirname(__DIR__));
    $base         = $docRootDd ? str_replace($docRootDd, '', $projRootDd) : '';
    $inboxUrl     = $base . ($role === 'admin' ? '/admin/notifications.php' : '/mahasiswa/notifications.php');
?>
    <div style="position: relative; display: inline-block;">
        <button type="button" id="notif-bell-btn" class="btn btn-outline btn-sm" style="position: relative; width: 40px; height: 40px; padding: 0 !important; display: inline-flex; align-items: center; justify-content: center;" aria-label="Notifikasi">
            <i class="bi bi-bell-fill" style="font-size: 1.05rem;"></i>
            <span id="notif-bell-badge"
                data-realtime="notifications-unread"
                class="badge badge-danger"
                style="position: absolute; top: -6px; right: -6px; font-size: 0.68rem; padding: 0.15rem 0.42rem; display: <?= $unreadCount > 0 ? 'inline-flex' : 'none' ?>;">
                <?= $unreadCount ?>
            </span>
        </button>

        <div id="notif-dropdown-menu" class="card" style="display: none; position: absolute; right: 0; top: 3rem; width: 340px; z-index: 1100; padding: 1rem !important;">
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.6rem; margin-bottom: 0.6rem;">
                <strong style="font-size: 0.92rem;">Notifikasi</strong>
                <div style="display: flex; gap: 0.75rem; align-items: center;">
                    <button type="button" id="notif-mark-all-btn" style="background:none; border:none; padding:0; font-size:0.78rem; color:#0f7a37; font-weight:600; cursor:pointer; display:<?= $unreadCount > 0 ? 'inline-block' : 'none' ?>;">Tandai dibaca</button>
                    <a href="<?= htmlspecialchars($inboxUrl) ?>" style="font-size: 0.78rem; color: #5b6b7c;">Lihat semua</a>
                </div>
            </div>

            <div id="notif-dropdown-list" style="display: flex; flex-direction: column; gap: 0.45rem; max-height: 290px; overflow-y: auto;">
                <?php if ($recentNotifs): ?>
                    <?php foreach ($recentNotifs as $rn): ?>
                        <a href="<?= htmlspecialchars($inboxUrl) ?>" style="padding: 0.6rem 0.7rem; border-radius: 12px; background: <?= $rn['sudah_dibaca'] ? 'transparent' : '#f0fdf4' ?>; border: 1px solid <?= $rn['sudah_dibaca'] ? 'transparent' : '#dcfce7' ?>; text-decoration: none; display: block;">
                            <div style="font-weight: 700; font-size: 0.84rem; color: #0f172a;"><?= htmlspecialchars($rn['judul']) ?></div>
                            <div style="font-size: 0.78rem; color: #5b6b7c; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?= htmlspecialchars($rn['pesan']) ?></div>
                            <div data-ts="<?= (int) strtotime($rn['created_at']) ?>" data-time="<?= htmlspecialchars($rn['created_at']) ?>" style="font-size: 0.7rem; color: #94a3b8; margin-top: 0.2rem;"><?= date('d M, H:i', strtotime($rn['created_at'])) ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted" style="font-size: 0.85rem; text-align: center; margin: 0.75rem 0;">Belum ada notifikasi.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>