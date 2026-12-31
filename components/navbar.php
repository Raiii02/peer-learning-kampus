<?php
$currentScript = basename($_SERVER['SCRIPT_NAME']);
$isLoggedIn    = isset($_SESSION['user_id']);

$docRoot     = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
$projectRoot = str_replace('\\', '/', dirname(__DIR__));
$base        = $docRoot ? str_replace($docRoot, '', $projectRoot) : '';

$role    = strtolower(trim($_SESSION['role'] ?? ''));
$isAdmin = ($role === 'admin');
$nama    = $_SESSION['user_name'] ?? $_SESSION['admin_name'] ?? 'U';

// Muat foto_profil sekali saja ke session (0 query tambahan di tiap halaman)
$avatarUrl = '';
if ($isLoggedIn) {
    if (!array_key_exists('user_photo', $_SESSION) && isset($conn)) {
        try {
            $stNav = $conn->prepare("SELECT foto_profil FROM Users WHERE id_user = ? LIMIT 1");
            $uidNav = (int) $_SESSION['user_id'];
            $stNav->execute([$uidNav]);
            $rowNav = $stNav->get_result()->fetch_assoc();
            $_SESSION['user_photo'] = $rowNav['foto_profil'] ?? '';
        } catch (Throwable $e) {
            $_SESSION['user_photo'] = '';
        }
    }
    $photoRel = trim($_SESSION['user_photo'] ?? '');
    if ($photoRel !== '' && is_file($projectRoot . '/' . ltrim($photoRel, '/'))) {
        $avatarUrl = $base . '/' . ltrim($photoRel, '/');
    }
}

if (isset($navTitle) && trim($navTitle) !== '') {
    $judul = $navTitle;
} elseif ($isAdmin) {
    $judul = 'Dashboard Admin';
} elseif ($role === 'mahasiswa') {
    $judul = 'Dashboard Mahasiswa';
} else {
    $judul = 'PEERS';
}
?>

<?php if ($isLoggedIn): ?>
    <nav class="navbar">
        <div class="navbar-container" style="display:grid; grid-template-columns:1fr auto 1fr; align-items:center;">

            <!-- LOGO (matching landing page) -->
            <a href="<?= $base; ?>/<?= $isAdmin ? 'admin' : 'mahasiswa'; ?>/dashboard.php"
               style="justify-self:start; display:inline-flex; align-items:center; gap:10px; text-decoration:none;">
                <span class="peers-logo-mark"><i class="bi bi-mortarboard-fill"></i></span>
                <span style="display:flex; flex-direction:column;">
                    <span class="peers-brand-name">PEERS</span>
                    <span class="peers-brand-sub">Peer Education and Resource Sharing</span>
                </span>
            </a>

            <!-- JUDUL -->
            <strong style="font-size:1.05rem; color:#0f172a;">
                <?= htmlspecialchars($judul, ENT_QUOTES, 'UTF-8'); ?>
            </strong>

            <!-- NOTIFIKASI DAN PROFIL -->
            <div style="justify-self:end; display:flex; align-items:center; gap:0.75rem;">
                <?php require_once __DIR__ . '/notification-dropdown.php'; ?>

                <details style="position:relative;">
                    <summary
                        style="list-style:none; cursor:pointer; width:40px; height:40px;
                        border-radius:50%; background:linear-gradient(135deg,#16a34a,#0f7a37); color:#fff;
                        display:flex; align-items:center; justify-content:center;
                        font-weight:700; overflow:hidden; border:2px solid #dcfce7;
                        box-shadow:0 6px 14px -4px rgba(22,163,74,0.45);">
                        <?php if ($avatarUrl !== ''): ?>
                            <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="<?= htmlspecialchars($nama, ENT_QUOTES, 'UTF-8'); ?>"
                                 style="width:100%; height:100%; object-fit:cover; display:block;">
                        <?php else: ?>
                            <?= htmlspecialchars(strtoupper(substr($nama, 0, 1)), ENT_QUOTES, 'UTF-8'); ?>
                        <?php endif; ?>
                    </summary>

                    <div class="card" style="position:absolute; right:0; top:2.95rem; width:205px; padding:0.75rem 1rem !important; z-index:1100;">
                        <div style="font-weight:700; font-size:0.88rem; color:#0f172a; margin-bottom:0.45rem; border-bottom:1px solid #f1f5f9; padding-bottom:0.4rem;">
                            <?= htmlspecialchars($nama, ENT_QUOTES, 'UTF-8'); ?>
                            <div style="font-weight:500; font-size:0.74rem; color:#64748b;"><?= $isAdmin ? 'Administrator' : 'Mahasiswa'; ?></div>
                        </div>
                        <a href="<?= $base; ?>/<?= $isAdmin ? 'admin' : 'mahasiswa'; ?>/profile.php" style="display:flex; align-items:center; gap:0.5rem; padding:0.38rem 0; font-size:0.87rem; color:#334155;">
                            <i class="bi bi-person"></i> Profil Saya
                        </a>
                        <a href="<?= $base; ?>/<?= $isAdmin ? 'admin/profile.php#password' : 'mahasiswa/settings.php'; ?>" style="display:flex; align-items:center; gap:0.5rem; padding:0.38rem 0; font-size:0.87rem; color:#334155;">
                            <i class="bi bi-gear"></i> Pengaturan
                        </a>
                        <a href="<?= $base; ?>/auth/logout.php" style="display:flex; align-items:center; gap:0.5rem; padding:0.38rem 0; font-size:0.87rem; color:#dc2626; margin-top:0.2rem; border-top:1px solid #f1f5f9; padding-top:0.45rem;">
                            <i class="bi bi-box-arrow-right"></i> Logout
                        </a>
                    </div>
                </details>
            </div>
        </div>
    </nav>

    <script>
        document.addEventListener('click', function(e) {
            document.querySelectorAll('.navbar details[open]').forEach(function(d) {
                if (!d.contains(e.target)) d.removeAttribute('open');
            });
            const bell = document.getElementById('notif-bell-btn');
            const notif = document.getElementById('notif-dropdown-menu');
            if (bell && notif && !bell.contains(e.target) && !notif.contains(e.target)) {
                notif.style.display = 'none';
            }
        }, true);

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.navbar details[open]').forEach(function(d) {
                    d.removeAttribute('open');
                });
            }
        });
    </script>
<?php else: ?>
    <nav class="navbar">
        <div class="navbar-container" style="display:flex; justify-content:space-between; align-items:center;">
            <a href="<?= $base; ?>/index.php" style="display:inline-flex; align-items:center; gap:10px; text-decoration:none;">
                <span class="peers-logo-mark"><i class="bi bi-mortarboard-fill"></i></span>
                <span style="display:flex; flex-direction:column;">
                    <span class="peers-brand-name">PEERS</span>
                    <span class="peers-brand-sub">Peer Education and Resource Sharing</span>
                </span>
            </a>
            <div style="display:flex; gap:0.6rem; align-items:center;">
                <a href="<?= $base; ?>/index.php" class="btn btn-outline btn-sm">Masuk</a>
                <a href="<?= $base; ?>/index.php#auth-section" class="btn btn-primary btn-sm">Daftar</a>
            </div>
        </div>
    </nav>
<?php endif; ?>