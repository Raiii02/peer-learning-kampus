<?php
require_once __DIR__ . '/../config/config.php';
require_role('admin');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();
$projectRoot = dirname(__DIR__);
$uploadDir   = $projectRoot . '/uploads/avatars';

if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

$hasPhotoCol = false;
try {
    $colCheck = $conn->query("SHOW COLUMNS FROM Users LIKE 'foto_profil'");
    $hasPhotoCol = ($colCheck && $colCheck->num_rows > 0);
} catch (Throwable $e) {
    $hasPhotoCol = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? 'update_profile';

    if ($aksi === 'change_password') {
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
            $_SESSION['flash']['success'] = 'Password admin berhasil diubah.';
        }
        header('Location: profile.php#password');
        exit;
    }

    if ($aksi === 'delete_photo' && $hasPhotoCol) {
        $stOld = $conn->prepare("SELECT foto_profil FROM Users WHERE id_user = ?");
        $stOld->execute([$uid]);
        $oldPhoto = $stOld->get_result()->fetch_row()[0] ?? '';
        if ($oldPhoto && is_file($projectRoot . '/' . ltrim($oldPhoto, '/'))) {
            @unlink($projectRoot . '/' . ltrim($oldPhoto, '/'));
        }
        $conn->prepare("UPDATE Users SET foto_profil = NULL WHERE id_user = ?")->execute([$uid]);
        $_SESSION['user_photo'] = '';
        $_SESSION['flash']['success'] = 'Foto profil berhasil dihapus.';
        header('Location: profile.php');
        exit;
    }

    $nama = trim($_POST['nama'] ?? '');
    if ($nama === '') {
        $_SESSION['flash']['error'] = 'Nama tidak boleh kosong.';
        header('Location: profile.php');
        exit;
    }

    $newPhotoRel = null;
    $uploadError = '';
    if (!empty($_FILES['foto_profil']['name']) && $hasPhotoCol) {
        $file = $_FILES['foto_profil'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $uploadError = 'Gagal mengunggah foto profil.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $uploadError = 'Ukuran foto maksimal 2 MB.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($file['tmp_name']);
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($allowed[$mime])) {
                $uploadError = 'Format foto harus JPG, PNG, atau WebP.';
            } else {
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
                    $uploadError = 'Folder upload tidak bisa dibuat.';
                } else {
                    $filename = 'avatar_admin_' . $uid . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
                    $dest = $uploadDir . '/' . $filename;
                    if (move_uploaded_file($file['tmp_name'], $dest)) {
                        $newPhotoRel = 'uploads/avatars/' . $filename;
                        $stOld = $conn->prepare("SELECT foto_profil FROM Users WHERE id_user = ?");
                        $stOld->execute([$uid]);
                        $oldPhoto = $stOld->get_result()->fetch_row()[0] ?? '';
                        if ($oldPhoto && is_file($projectRoot . '/' . ltrim($oldPhoto, '/'))) {
                            @unlink($projectRoot . '/' . ltrim($oldPhoto, '/'));
                        }
                    } else {
                        $uploadError = 'Tidak dapat menyimpan file foto.';
                    }
                }
            }
        }
    }

    if ($uploadError !== '') {
        $_SESSION['flash']['error'] = $uploadError;
    } elseif ($hasPhotoCol && $newPhotoRel !== null) {
        $conn->prepare("UPDATE Users SET nama = ?, foto_profil = ? WHERE id_user = ?")
            ->execute([$nama, $newPhotoRel, $uid]);
        $_SESSION['user_name']  = $nama;
        $_SESSION['user_photo'] = $newPhotoRel;
        $_SESSION['flash']['success'] = 'Profil dan foto profil admin berhasil diperbarui.';
    } else {
        $conn->prepare("UPDATE Users SET nama = ? WHERE id_user = ?")
            ->execute([$nama, $uid]);
        $_SESSION['user_name'] = $nama;
        $_SESSION['flash']['success'] = 'Profil admin berhasil diperbarui.';
    }
    header('Location: profile.php');
    exit;
}

$selectCols = "nim_nip, nama, email, role, status_akun, created_at" . ($hasPhotoCol ? ", foto_profil" : "");
$st = $conn->prepare("SELECT $selectCols FROM Users WHERE id_user = ?");
$st->execute([$uid]);
$u = $st->get_result()->fetch_assoc();

$docRoot  = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
$base     = $docRoot ? str_replace($docRoot, '', str_replace('\\', '/', $projectRoot)) : '';
$photoRel = $hasPhotoCol ? trim($u['foto_profil'] ?? '') : '';
$hasPhoto = ($photoRel !== '' && is_file($projectRoot . '/' . ltrim($photoRel, '/')));
$photoUrl = $hasPhoto ? ($base . '/' . ltrim($photoRel, '/')) : '';
if ($hasPhotoCol) {
    $_SESSION['user_photo'] = $hasPhoto ? $photoRel : '';
}

$pageTitle = 'Profil Admin - PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <div style="margin-bottom:1.5rem;">
            <h2 style="margin-bottom:0.15rem;">Profil Admin</h2>
            <p class="text-muted" style="margin:0; font-size:0.9rem;">Kelola foto profil, informasi akun, dan password administrator.</p>
        </div>

        <div style="display:grid; grid-template-columns:minmax(260px, 320px) minmax(0, 1fr); gap:1.5rem; align-items:start;">
            <div class="card" style="text-align:center;">
                <div style="width:120px; height:120px; margin:0 auto 1rem; border-radius:50%; background:linear-gradient(135deg,#16a34a,#0f7a37); color:#fff; display:flex; align-items:center; justify-content:center; font-size:2.5rem; font-weight:800; font-family:var(--font-heading); overflow:hidden; border:4px solid #dcfce7;">
                    <?php if ($hasPhoto): ?>
                        <img src="<?= htmlspecialchars($photoUrl) ?>" alt="Foto Profil" style="width:100%; height:100%; object-fit:cover; display:block;">
                    <?php else: ?>
                        <?= htmlspecialchars(strtoupper(substr($u['nama'], 0, 1))) ?>
                    <?php endif; ?>
                </div>
                <h3 style="margin-bottom:0.2rem; font-size:1.1rem;"><?= htmlspecialchars($u['nama']) ?></h3>
                <p class="text-muted" style="margin:0 0 0.75rem; font-size:0.85rem;"><?= htmlspecialchars($u['email']) ?></p>
                <span class="badge badge-success"><?= htmlspecialchars($u['role']) ?></span>

                <?php if ($hasPhotoCol && $hasPhoto): ?>
                    <form method="POST" style="margin-top:1rem;" data-no-ajax>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                        <input type="hidden" name="aksi" value="delete_photo">
                        <button type="submit" class="btn btn-outline btn-sm" style="width:100%; justify-content:center; color:#dc2626; border-color:#fecaca !important;" onclick="return confirm('Hapus foto profil?');">
                            <i class="bi bi-trash"></i> Hapus Foto
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <div style="display:flex; flex-direction:column; gap:1.5rem;">
                <div class="card">
                    <h3 style="margin-bottom:1rem; font-size:1.05rem;">Informasi Admin</h3>
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                        <input type="hidden" name="aksi" value="update_profile">
                        <div class="form-group">
                            <label>Nama Lengkap</label>
                            <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($u['nama']) ?>" required>
                        </div>
                        <?php if ($hasPhotoCol): ?>
                            <div class="form-group">
                                <label>Foto Profil <span class="text-muted" style="font-weight:400;">(JPG, PNG, WebP — maks. 2 MB)</span></label>
                                <input type="file" name="foto_profil" class="form-control" accept="image/jpeg,image/png,image/webp">
                            </div>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Simpan Profil</button>
                    </form>
                </div>

                <div class="card" id="password">
                    <h3 style="margin-bottom:1rem; font-size:1.05rem;">Ganti Password</h3>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                        <input type="hidden" name="aksi" value="change_password">
                        <div class="form-group">
                            <label>Password Lama</label>
                            <input type="password" name="old_password" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Password Baru</label>
                            <input type="password" name="new_password" class="form-control" minlength="6" required>
                        </div>
                        <div class="form-group">
                            <label>Konfirmasi Password Baru</label>
                            <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-shield-check"></i> Ubah Password</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>