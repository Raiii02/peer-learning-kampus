<?php
require_once __DIR__ . '/../config/config.php';
require_role('mahasiswa');

$uid         = (int) $_SESSION['user_id'];
$token       = csrf_token();
$projectRoot = dirname(__DIR__);
$uploadDir   = $projectRoot . '/uploads/avatars';

// Pastikan folder uploads/avatars tersedia
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

// Cek apakah kolom foto_profil sudah ada di tabel Users
$hasPhotoCol = false;
try {
    $colCheck    = $conn->query("SHOW COLUMNS FROM Users LIKE 'foto_profil'");
    $hasPhotoCol = ($colCheck && $colCheck->num_rows > 0);
} catch (Throwable $e) {
    $hasPhotoCol = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? 'update_profile';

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

    $nama     = trim($_POST['nama'] ?? '');
    $prodi    = trim($_POST['prodi'] ?? '');
    $angkatan = (int) ($_POST['angkatan'] ?? date('Y'));

    if (!$nama || !$prodi || $angkatan < 2000 || $angkatan > (int) date('Y') + 1) {
        $_SESSION['flash']['error'] = 'Pastikan semua data profil valid.';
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
            $finfo   = new finfo(FILEINFO_MIME_TYPE);
            $mime    = $finfo->file($file['tmp_name']);
            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];
            if (!isset($allowed[$mime])) {
                $uploadError = 'Format foto harus JPG, PNG, atau WebP.';
            } else {
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }
                $filename = 'avatar_' . $uid . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
                $dest     = $uploadDir . '/' . $filename;
                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    $newPhotoRel = 'uploads/avatars/' . $filename;
                    // Hapus foto lama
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

    if ($uploadError !== '') {
        $_SESSION['flash']['error'] = $uploadError;
    } elseif ($hasPhotoCol && $newPhotoRel !== null) {
        $conn->prepare("UPDATE Users SET nama = ?, prodi = ?, angkatan = ?, foto_profil = ? WHERE id_user = ?")
            ->execute([$nama, $prodi, $angkatan, $newPhotoRel, $uid]);
        $_SESSION['user_name']  = $nama;
        $_SESSION['user_photo'] = $newPhotoRel;
        $_SESSION['flash']['success'] = 'Profil dan foto profil berhasil diperbarui.';
    } else {
        $conn->prepare("UPDATE Users SET nama = ?, prodi = ?, angkatan = ? WHERE id_user = ?")
            ->execute([$nama, $prodi, $angkatan, $uid]);
        $_SESSION['user_name'] = $nama;
        $_SESSION['flash']['success'] = 'Profil berhasil diperbarui.';
    }

    header('Location: profile.php');
    exit;
}

$selectCols = "nim_nip, nama, email, prodi, angkatan, role, status_akun, created_at" . ($hasPhotoCol ? ", foto_profil" : "");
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

$pageTitle = 'Profil Saya - PEERS';
$navTitle  = 'Profil';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1.5rem;">
            <div>
                <h2 style="margin-bottom:0.15rem;">Profil Saya</h2>
                <p class="text-muted" style="margin:0; font-size:0.9rem;">Kelola foto profil dan informasi akademik kamu di PEERS.</p>
            </div>
            <a href="settings.php" class="btn btn-outline btn-sm">
                <i class="bi bi-shield-lock"></i> Keamanan &amp; Password
            </a>
        </div>

        <?php if (!$hasPhotoCol): ?>
            <div class="alert alert-warning" style="margin-bottom:1.25rem;">
                Kolom <code>foto_profil</code> belum ada di database. Jalankan file <code>database/migration_foto_profil.sql</code> agar fitur upload foto profil aktif.
            </div>
        <?php endif; ?>

        <div class="profile-grid">
            <!-- KARTU FOTO PROFIL -->
            <div class="card" style="text-align:center;">
                <div style="width:124px; height:124px; margin:0 auto 1rem; border-radius:50%; background:linear-gradient(135deg,#16a34a,#0f7a37); color:#fff; display:flex; align-items:center; justify-content:center; font-size:2.6rem; font-weight:800; font-family:var(--font-heading); overflow:hidden; border:4px solid #dcfce7; box-shadow:0 12px 24px -8px rgba(22,163,74,0.4);">
                    <?php if ($hasPhoto): ?>
                        <img id="avatarPreviewImg" src="<?= htmlspecialchars($photoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Foto Profil" style="width:100%; height:100%; object-fit:cover; display:block;">
                        <span id="avatarPreviewInit" style="display:none;"><?= htmlspecialchars(strtoupper(substr($u['nama'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                    <?php else: ?>
                        <img id="avatarPreviewImg" src="" alt="Foto Profil" style="width:100%; height:100%; object-fit:cover; display:none;">
                        <span id="avatarPreviewInit"><?= htmlspecialchars(strtoupper(substr($u['nama'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                </div>

                <h3 style="margin-bottom:0.2rem; font-size:1.15rem;"><?= htmlspecialchars($u['nama'], ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="text-muted" style="margin:0 0 0.75rem; font-size:0.86rem;"><?= htmlspecialchars($u['nim_nip'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars($u['prodi'], ENT_QUOTES, 'UTF-8') ?></p>

                <div style="display:flex; justify-content:center; gap:0.45rem; flex-wrap:wrap; margin-bottom:1rem;">
                    <span class="badge badge-success"><?= htmlspecialchars($u['role'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="badge badge-info"><?= htmlspecialchars($u['status_akun'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>

                <div style="border-top:1px solid #f1f5f9; padding-top:0.85rem; text-align:left; font-size:0.84rem; color:#475569; display:flex; flex-direction:column; gap:0.45rem;">
                    <div style="display:flex; justify-content:space-between;">
                        <span>Angkatan</span>
                        <strong style="color:#0f172a;"><?= (int) $u['angkatan'] ?></strong>
                    </div>
                    <div style="display:flex; justify-content:space-between;">
                        <span>Bergabung</span>
                        <strong style="color:#0f172a;"><?= date('d M Y', strtotime($u['created_at'])) ?></strong>
                    </div>
                </div>

                <?php if ($hasPhotoCol && $hasPhoto): ?>
                    <form method="POST" style="margin-top:1rem;" data-no-ajax onsubmit="return confirmAction({
                        form: this,
                        title: 'Hapus Foto Profil?',
                        subtitle: 'Foto profil saat ini akan dihapus dan diganti kembali dengan inisial nama.',
                        confirmText: 'Ya, Hapus',
                        cancelText: 'Batal',
                        buttonStyle: 'danger'
                    });">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="aksi" value="delete_photo">
                        <button type="submit" class="btn btn-outline btn-sm" style="width:100%; justify-content:center; color:#dc2626; border-color:#fecaca !important;">
                            <i class="bi bi-trash"></i> Hapus Foto
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <!-- KARTU FORM EDIT PROFIL -->
            <div class="card">
                <h3 style="margin-bottom:0.25rem; font-size:1.1rem;">Informasi Akun</h3>
                <p class="text-muted" style="margin:0 0 1.25rem; font-size:0.86rem;">NIM dan email kampus tidak dapat diubah demi keamanan akun.</p>

                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="aksi" value="update_profile">

                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:1rem;">
                        <div class="form-group">
                            <label>NIM</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($u['nim_nip'], ENT_QUOTES, 'UTF-8') ?>" disabled style="background:#f8fafc !important; color:#64748b !important;">
                        </div>
                        <div class="form-group">
                            <label>Email Kampus</label>
                            <input type="email" class="form-control" value="<?= htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8') ?>" disabled style="background:#f8fafc !important; color:#64748b !important;">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Nama Lengkap</label>
                        <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($u['nama'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:1rem;">
                        <div class="form-group">
                            <label>Program Studi</label>
                            <input type="text" name="prodi" class="form-control" value="<?= htmlspecialchars($u['prodi'], ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Angkatan</label>
                            <input type="number" name="angkatan" class="form-control" value="<?= (int) $u['angkatan'] ?>" min="2000" max="<?= (int) date('Y') + 1 ?>" required>
                        </div>
                    </div>

                    <?php if ($hasPhotoCol): ?>
                        <div class="form-group">
                            <label>Foto Profil <span class="text-muted" style="font-weight:400;">(JPG, PNG, WebP — maks. 2 MB)</span></label>
                            <input type="file" name="foto_profil" id="fotoProfilInput" class="form-control" accept="image/jpeg,image/png,image/webp">
                            <small id="fotoProfilErr" class="text-muted" hidden style="color:#dc2626 !important; display:block; margin-top:0.35rem;"></small>
                        </div>
                    <?php endif; ?>

                    <div style="display:flex; gap:0.75rem; flex-wrap:wrap; margin-top:0.5rem;">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg"></i> Simpan Perubahan
                        </button>
                        <a href="dashboard.php" class="btn btn-outline">Kembali</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    (() => {
        const input = document.getElementById('fotoProfilInput');
        const img = document.getElementById('avatarPreviewImg');
        const init = document.getElementById('avatarPreviewInit');
        const errEl = document.getElementById('fotoProfilErr');
        if (!input || !img) return;

        input.addEventListener('change', function() {
            const file = this.files && this.files[0];
            if (errEl) {
                errEl.hidden = true;
                errEl.textContent = '';
            }
            if (!file) return;

            if (file.size > 2 * 1024 * 1024) {
                this.value = '';
                if (errEl) {
                    errEl.textContent = 'Ukuran foto maksimal 2 MB. Pilih file yang lebih kecil.';
                    errEl.hidden = false;
                }
                return;
            }

            const reader = new FileReader();
            reader.onload = function(ev) {
                img.src = ev.target.result;
                img.style.display = 'block';
                if (init) init.style.display = 'none';
            };
            reader.readAsDataURL(file);
        });
    })();
</script>
<?php require_once __DIR__ . '/../components/confirm-modal.php'; ?>
<?php require_once __DIR__ . '/../components/footer.php'; ?>