<?php
require_once __DIR__ . '/../config/config.php';
require_role('mahasiswa');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $old = $_POST['old_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $cfm = $_POST['confirm_password'] ?? '';

    $st = $conn->prepare("SELECT password FROM Users WHERE id_user = ?");
    $st->execute([$uid]);
    $hash = $st->get_result()->fetch_row()[0] ?? '';

    if (!password_verify($old, $hash)) {
        $_SESSION['flash']['error'] = 'Password lama tidak sesuai.';
    } elseif (strlen($new) < 6) {
        $_SESSION['flash']['error'] = 'Password baru minimal 6 karakter.';
    } elseif ($new !== $cfm) {
        $_SESSION['flash']['error'] = 'Konfirmasi password baru tidak cocok.';
    } else {
        $conn->prepare("UPDATE Users SET password = ? WHERE id_user = ?")
            ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
        $_SESSION['flash']['success'] = 'Password berhasil diubah.';
    }
    header('Location: settings.php');
    exit;
}

$stU = $conn->prepare("SELECT email, nama, role, created_at FROM Users WHERE id_user = ?");
$stU->execute([$uid]);
$u = $stU->get_result()->fetch_assoc();

$pageTitle = 'Pengaturan Akun - PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1.5rem;">
            <div>
                <h2 style="margin-bottom:0.15rem;">Pengaturan Akun</h2>
                <p class="text-muted" style="margin:0; font-size:0.9rem;">Atur keamanan password dan preferensi akun kamu.</p>
            </div>
            <a href="profile.php" class="btn btn-outline btn-sm">
                <i class="bi bi-person"></i> Edit Profil &amp; Foto
            </a>
        </div>

        <div class="settings-grid">
            <!-- KARTU GANTI PASSWORD -->
            <div class="card">
                <h3 style="margin-bottom:0.25rem; font-size:1.1rem;">Ganti Password</h3>
                <p class="text-muted" style="margin:0 0 1.25rem; font-size:0.86rem;">Gunakan minimal 6 karakter kombinasi huruf dan angka agar akun tetap aman.</p>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">

                    <div class="form-group">
                        <label>Password Lama</label>
                        <div style="position:relative;">
                            <input type="password" name="old_password" id="old_pw" class="form-control" style="padding-right:2.6rem !important;" required>
                            <button type="button" onclick="togglePw('old_pw', this)" style="position:absolute; right:0.75rem; top:50%; transform:translateY(-50%); background:none; border:none; color:#64748b; cursor:pointer;" aria-label="Tampilkan password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Password Baru</label>
                        <div style="position:relative;">
                            <input type="password" name="new_password" id="new_pw" class="form-control" style="padding-right:2.6rem !important;" minlength="6" required>
                            <button type="button" onclick="togglePw('new_pw', this)" style="position:absolute; right:0.75rem; top:50%; transform:translateY(-50%); background:none; border:none; color:#64748b; cursor:pointer;" aria-label="Tampilkan password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Konfirmasi Password Baru</label>
                        <div style="position:relative;">
                            <input type="password" name="confirm_password" id="cfm_pw" class="form-control" style="padding-right:2.6rem !important;" minlength="6" required>
                            <button type="button" onclick="togglePw('cfm_pw', this)" style="position:absolute; right:0.75rem; top:50%; transform:translateY(-50%); background:none; border:none; color:#64748b; cursor:pointer;" aria-label="Tampilkan password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-shield-check"></i> Ubah Password
                    </button>
                </form>
            </div>

            <!-- KARTU RINGKASAN KEAMANAN -->
            <div class="card">
                <h3 style="margin-bottom:0.75rem; font-size:1.05rem;">Ringkasan Akun</h3>
                <div style="display:flex; flex-direction:column; gap:0.7rem; font-size:0.88rem; color:#475569;">
                    <div style="padding:0.75rem; background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px;">
                        <div style="font-size:0.75rem; color:#64748b; margin-bottom:0.15rem;">Email Login</div>
                        <strong style="color:#0f172a; word-break:break-all;"><?= htmlspecialchars($u['email'] ?? '-') ?></strong>
                    </div>
                    <div style="padding:0.75rem; background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px;">
                        <div style="font-size:0.75rem; color:#64748b; margin-bottom:0.15rem;">Status Keamanan</div>
                        <strong style="color:#0f7a37;"><i class="bi bi-check-circle-fill"></i> Aktif &amp; Terenkripsi (Bcrypt)</strong>
                    </div>
                    <div style="padding:0.75rem; background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px;">
                        <div style="font-size:0.75rem; color:#64748b; margin-bottom:0.15rem;">Sesi Otomatis Berakhir</div>
                        <strong style="color:#0f172a;">2 jam tidak aktif</strong>
                    </div>
                </div>
                <a href="../auth/logout.php"
                    class="btn btn-outline btn-sm"
                    style="width:100%; justify-content:center; margin-top:1.1rem; color:#dc2626; border-color:#fecaca !important;"
                    onclick="return confirmAction({
                                title: 'Keluar dari Akun?',
                                subtitle: 'Kamu harus login kembali untuk mengakses dashboard PEERS.',
                                confirmText: 'Ya, Keluar',
                                cancelText: 'Batal',
                                buttonStyle: 'danger',
                                callback: () => { window.location.href = '../auth/logout.php'; }
                            });">
                    <i class="bi bi-box-arrow-right"></i> Keluar dari Akun
                </a>
            </div>
        </div>
    </div>
</div>

<script>
    function togglePw(id, btn) {
        var inp = document.getElementById(id);
        var icon = btn.querySelector('i');
        if (!inp) return;
        if (inp.type === 'password') {
            inp.type = 'text';
            if (icon) icon.className = 'bi bi-eye-slash';
        } else {
            inp.type = 'password';
            if (icon) icon.className = 'bi bi-eye';
        }
    }
</script>
<?php require_once __DIR__ . '/../components/confirm-modal.php'; ?>
<?php require_once __DIR__ . '/../components/footer.php'; ?>