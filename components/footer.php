<?php
require_once __DIR__ . '/notifications.php';

$docRoot     = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
$projectRoot = str_replace('\\', '/', dirname(__DIR__));
$base        = $docRoot ? str_replace($docRoot, '', $projectRoot) : '';
$isLoggedIn  = isset($_SESSION['user_id']);
$isAdmin     = strtolower(trim($_SESSION['role'] ?? '')) === 'admin';
$inboxUrl    = $base . ($isAdmin ? '/admin/notifications.php' : '/mahasiswa/notifications.php');

if (!function_exists('peers_asset_ver')) {
    function peers_asset_ver(string $relativePath): string
    {
        $fullPath = dirname(__DIR__) . '/' . ltrim($relativePath, '/');
        return is_file($fullPath) ? (string) filemtime($fullPath) : '1';
    }
}

// Contact Person (ubah sesuai kontak admin/tim lu — tidak perlu tabel DB)
$cpEmail = 'admin@peers.ac.id';
$cpWa    = '6281234567890'; // format 62... tanpa + atau 0 di depan
$cpLabel = '0812-3456-7890';
?>

</main>
<?php render_toast_container(); ?>
<?php require_once __DIR__ . '/confirm-modal.php'; ?>

<footer class="footer-hw" style="padding: 1.5rem 0; margin-top: 3rem;">
    <div class="container" style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:1rem; font-size:0.88rem;">
        <div>
            &copy; <?= date('Y'); ?> <strong>PEERS</strong> &mdash; Peer Education and Resource Sharing.
        </div>
        <div style="display:flex; gap:1.25rem; flex-wrap:wrap; align-items:center;">
            <span style="color:#94a3b8;">Contact Person:</span>
            <a href="mailto:<?= htmlspecialchars($cpEmail); ?>" style="display:inline-flex; align-items:center; gap:0.35rem;">
                <i class="bi bi-envelope-fill"></i> <?= htmlspecialchars($cpEmail); ?>
            </a>
            <a href="https://wa.me/<?= htmlspecialchars($cpWa); ?>" target="_blank" rel="noopener" style="display:inline-flex; align-items:center; gap:0.35rem;">
                <i class="bi bi-whatsapp"></i> <?= htmlspecialchars($cpLabel); ?>
            </a>
        </div>
    </div>
</footer>

<script>
    window.BASE_URL = "<?= $base; ?>/";
</script>
<script src="<?= $base; ?>/assets/js/toast.js?v=<?= peers_asset_ver('assets/js/toast.js'); ?>" defer></script>
<script src="<?= $base; ?>/assets/js/main.js?v=<?= peers_asset_ver('assets/js/main.js'); ?>" defer></script>
<script src="<?= $base; ?>/assets/js/validation.js?v=<?= peers_asset_ver('assets/js/validation.js'); ?>" defer></script>
<script src="<?= $base; ?>/assets/js/notifications.js?v=<?= peers_asset_ver('assets/js/notifications.js'); ?>" defer></script>
<?php if ($isLoggedIn): ?>
    <script src="<?= $base; ?>/assets/js/realtime.js?v=<?= peers_asset_ver('assets/js/realtime.js'); ?>"
        data-api="<?= $base; ?>/api/api.php"
        data-inbox="<?= $inboxUrl; ?>"></script>
<?php endif; ?>
<script src="<?= peers_base_url(); ?>/assets/js/footer-ui.js?v=<?= function_exists('peers_asset_ver') ? peers_asset_ver('assets/js/footer-ui.js') : 1; ?>"></script>
</body>

</html>