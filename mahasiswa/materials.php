<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../components/empty-state.php';
require_role('mahasiswa');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();
$base  = peers_base_url();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'upload') {
    verify_csrf();
    $idMk      = (int) ($_POST['id_mk'] ?? 0);
    $judul     = trim($_POST['judul'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $jenis     = in_array($_POST['jenis'] ?? '', ['Catatan', 'Rangkuman', 'Soal Latihan', 'Slide'], true) ? $_POST['jenis'] : 'Catatan';

    if ($idMk > 0 && $judul !== '' && isset($_FILES['file_materi']) && $_FILES['file_materi']['error'] === UPLOAD_ERR_OK) {
        $ext     = strtolower(pathinfo($_FILES['file_materi']['name'], PATHINFO_EXTENSION));
        $allowed = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'png', 'jpg', 'jpeg', 'txt'];
        $maxSize = 10 * 1024 * 1024;

        if (!in_array($ext, $allowed, true)) {
            $_SESSION['flash']['error'] = 'Format file tidak didukung. Gunakan PDF, DOC/DOCX, PPT/PPTX, PNG/JPG, atau TXT.';
        } elseif ($_FILES['file_materi']['size'] > $maxSize) {
            $_SESSION['flash']['error'] = 'Ukuran file maksimal 10MB.';
        } else {
            $dir = __DIR__ . '/../uploads/materi';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fname   = bin2hex(random_bytes(12)) . '.' . $ext;
            $relPath = 'uploads/materi/' . $fname;

            if (move_uploaded_file($_FILES['file_materi']['tmp_name'], $dir . '/' . $fname)) {
                $conn->prepare("
                    INSERT INTO Materi (id_mk, id_pengunggah, judul, deskripsi, jenis, file_path, status)
                    VALUES (?, ?, ?, ?, ?, ?, 'Menunggu')
                ")->execute([$idMk, $uid, $judul, $deskripsi ?: null, $jenis, $relPath]);
                $conn->query("INSERT INTO Notifikasi (id_user, judul, pesan) SELECT id_user, 'Materi baru menunggu moderasi', 'Ada materi kuliah baru yang perlu ditinjau.' FROM Users WHERE role = 'Admin'");
                $_SESSION['flash']['success'] = 'Materi berhasil diunggah & menunggu persetujuan admin.';
            } else {
                $_SESSION['flash']['error'] = 'Gagal menyimpan file.';
            }
        }
    } else {
        $_SESSION['flash']['error'] = 'Lengkapi semua field dan pilih file materi.';
    }
    header('Location: materials.php');
    exit;
}

$mkList = $conn->query("SELECT * FROM Mata_Kuliah ORDER BY nama_mk")->fetch_all(MYSQLI_ASSOC);

$approved = $conn->query("
    SELECT mt.*, m.kode_mk, m.nama_mk, u.nama AS pengunggah
    FROM Materi mt
    JOIN Mata_Kuliah m ON m.id_mk = mt.id_mk
    JOIN Users u ON u.id_user = mt.id_pengunggah
    WHERE mt.status = 'Disetujui'
    ORDER BY mt.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$st = $conn->prepare("
    SELECT mt.*, m.kode_mk, m.nama_mk
    FROM Materi mt
    JOIN Mata_Kuliah m ON m.id_mk = mt.id_mk
    WHERE mt.id_pengunggah = ?
    ORDER BY mt.created_at DESC
");
$st->execute([$uid]);
$mine = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Materi Kuliah - PEERS';
$navTitle  = 'Materi Kuliah';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Bank Materi Kuliah</h2>

        <div class="card" style="margin:1.5rem 0;">
            <h3>📤 Unggah Materi Baru</h3>
            <form method="POST" enctype="multipart/form-data" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:0.85rem; margin-top:0.85rem;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="aksi" value="upload">
                <div class="form-group" style="margin:0;">
                    <label>Mata Kuliah</label>
                    <select name="id_mk" class="form-control" required>
                        <option value="">-- Pilih MK --</option>
                        <?php foreach ($mkList as $mk): ?>
                            <option value="<?= (int) $mk['id_mk'] ?>"><?= htmlspecialchars($mk['kode_mk'] . ' — ' . $mk['nama_mk'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Judul Materi</label>
                    <input type="text" name="judul" class="form-control" placeholder="Isi judul materi" required>
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Jenis</label>
                    <select name="jenis" class="form-control">
                        <option>Catatan</option>
                        <option>Rangkuman</option>
                        <option>Soal Latihan</option>
                        <option>Slide</option>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label>File (PDF/DOC/PPT/IMG/TXT, max 10MB)</label>
                    <input type="file" name="file_materi" class="form-control" accept=".pdf,.doc,.docx,.ppt,.pptx,.png,.jpg,.jpeg,.txt" required>
                </div>
                <div class="form-group" style="grid-column:1/-1; margin:0;">
                    <label>Deskripsi Singkat</label>
                    <input type="text" name="deskripsi" class="form-control" placeholder="Topik apa saja yang dibahas...">
                </div>
                <div>
                    <button type="submit" class="btn btn-primary">Unggah Materi</button>
                </div>
            </form>
        </div>

        <div class="card" style="margin-bottom:1.5rem; overflow-x:auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:0.85rem;">
                <h3>📚 Materi Disetujui</h3>
                <div style="display:flex; gap:0.5rem; flex-wrap:wrap; align-items:center;">
                    <select id="approved-mk-filter" class="form-control" style="width:auto; min-width:190px;">
                        <option value="">Semua Mata Kuliah</option>
                        <?php foreach ($mkList as $mk): ?>
                            <option value="<?= (int) $mk['id_mk'] ?>"><?= htmlspecialchars($mk['kode_mk'] . ' — ' . $mk['nama_mk'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input id="approved-search" type="search" class="form-control" placeholder="Cari judul / pengunggah..." style="width:220px; max-width:100%;">
                </div>
            </div>

            <?php if ($approved): ?>
                <div style="margin-bottom:0.65rem;">
                    <small id="approved-count" class="text-muted"></small>
                </div>
                <table id="approved-table" class="table" data-no-filter>
                    <thead>
                        <tr>
                            <th>Judul</th>
                            <th>Mata Kuliah</th>
                            <th>Jenis</th>
                            <th>Pengunggah</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($approved as $r): ?>
                            <tr data-mk="<?= (int) $r['id_mk'] ?>">
                                <td>
                                    <strong><?= htmlspecialchars($r['judul'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <?php if (!empty($r['deskripsi'])): ?>
                                        <br><small class="text-muted"><?= htmlspecialchars($r['deskripsi'], ENT_QUOTES, 'UTF-8') ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($r['kode_mk'] . ' — ' . $r['nama_mk'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><span class="badge badge-info"><?= htmlspecialchars($r['jenis'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><?= htmlspecialchars($r['pengunggah'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><a href="<?= htmlspecialchars($base . '/' . $r['file_path'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Unduh</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div id="approved-empty" hidden>
                    <?php
                    render_empty_state([
                        'icon'        => '🔍',
                        'title'       => 'Materi Tidak Ditemukan',
                        'description' => 'Coba ubah mata kuliah atau kata kunci pencarian.',
                        'compact'     => true,
                    ]);
                    ?>
                </div>
                <div id="approved-pager" class="admin-filter-pills" style="justify-content:center; margin-top:1rem;"></div>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '📚',
                    'title'       => 'Belum Ada Materi Disetujui',
                    'description' => 'Jadilah yang pertama berbagi catatan atau rangkuman mata kuliah lewat form di atas.',
                    'compact'     => true,
                ]);
                ?>
            <?php endif; ?>
        </div>

        <div class="card" style="overflow-x:auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:0.85rem;">
                <h3>Riwayat Materi yang Kamu Unggah</h3>
                <?php if ($mine): ?>
                    <div style="display:flex; gap:0.5rem; flex-wrap:wrap; align-items:center;">
                        <div class="admin-filter-pills" id="mine-status-pills">
                            <?php foreach (['' => 'Semua', 'Menunggu' => 'Menunggu', 'Disetujui' => 'Disetujui', 'Ditolak' => 'Ditolak'] as $v => $l): ?>
                                <button type="button" class="btn btn-sm <?= $v === '' ? 'btn-primary' : 'btn-outline' ?>" data-mine-status="<?= htmlspecialchars($v, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($l, ENT_QUOTES, 'UTF-8') ?></button>
                            <?php endforeach; ?>
                        </div>
                        <input id="mine-search" type="search" class="form-control" placeholder="Cari materi..." style="width:190px; max-width:100%;">
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($mine): ?>
                <div style="margin-bottom:0.65rem;">
                    <small id="mine-count" class="text-muted"></small>
                </div>
                <table id="mine-table" class="table" data-no-filter>
                    <thead>
                        <tr>
                            <th>Judul</th>
                            <th>Mata Kuliah</th>
                            <th>Jenis</th>
                            <th>Status</th>
                            <th>Catatan Admin</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mine as $r): ?>
                            <tr data-status="<?= htmlspecialchars($r['status'], ENT_QUOTES, 'UTF-8') ?>">
                                <td><?= htmlspecialchars($r['judul'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($r['nama_mk'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><span class="badge badge-info"><?= htmlspecialchars($r['jenis'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><?= htmlspecialchars($r['alasan_penolakan'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div id="mine-empty" hidden>
                    <?php
                    render_empty_state([
                        'icon'        => '🔍',
                        'title'       => 'Data Tidak Ditemukan',
                        'description' => 'Belum ada materi yang cocok dengan filter ini.',
                        'compact'     => true,
                    ]);
                    ?>
                </div>
                <div id="mine-pager" class="admin-filter-pills" style="justify-content:center; margin-top:1rem;"></div>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '📤',
                    'title'       => 'Belum Ada Materi Diunggah',
                    'description' => 'Materi yang kamu unggah akan muncul di sini beserta status moderasi admin.',
                    'compact'     => true,
                ]);
                ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
    (() => {
        const PER_PAGE = 10;

        function renderPager(container, page, totalPages, onPick) {
            if (!container) return;
            container.innerHTML = '';
            if (totalPages <= 1) return;
            for (let i = 1; i <= totalPages; i++) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.textContent = String(i);
                btn.className = 'btn btn-sm ' + (i === page ? 'btn-primary' : 'btn-outline');
                btn.addEventListener('click', () => onPick(i));
                container.appendChild(btn);
            }
        }

        // Materi Disetujui (0 ms filter MK + search + pagination)
        const appTable = document.getElementById('approved-table');
        if (appTable) {
            const rows = Array.from(appTable.querySelectorAll('tbody tr'));
            const mkSel = document.getElementById('approved-mk-filter');
            const search = document.getElementById('approved-search');
            const count = document.getElementById('approved-count');
            const empty = document.getElementById('approved-empty');
            const pager = document.getElementById('approved-pager');
            let page = 1;

            function renderApproved() {
                const mk = mkSel ? mkSel.value : '';
                const q = search ? search.value.trim().toLowerCase() : '';
                const matched = rows.filter((r) => {
                    const okMk = !mk || r.dataset.mk === mk;
                    const okQ = !q || r.textContent.toLowerCase().includes(q);
                    return okMk && okQ;
                });
                const totalPages = Math.max(1, Math.ceil(matched.length / PER_PAGE));
                if (page > totalPages) page = totalPages;
                const slice = matched.slice((page - 1) * PER_PAGE, page * PER_PAGE);

                rows.forEach((r) => {
                    r.style.display = 'none';
                });
                slice.forEach((r) => {
                    r.style.display = '';
                });
                appTable.style.display = matched.length ? '' : 'none';
                if (empty) empty.hidden = matched.length > 0;
                if (count) {
                    count.textContent = matched.length ?
                        `Menampilkan ${slice.length} dari ${matched.length} materi` :
                        'Menampilkan 0 dari 0 materi';
                }
                renderPager(pager, page, totalPages, (p) => {
                    page = p;
                    renderApproved();
                });
            }

            if (mkSel) mkSel.addEventListener('change', () => {
                page = 1;
                renderApproved();
            });
            if (search) search.addEventListener('input', () => {
                page = 1;
                renderApproved();
            });
            renderApproved();
        }

        // Riwayat Materi Saya (0 ms filter status + search + pagination)
        const mineTable = document.getElementById('mine-table');
        if (mineTable) {
            const rows = Array.from(mineTable.querySelectorAll('tbody tr'));
            const pills = Array.from(document.querySelectorAll('[data-mine-status]'));
            const search = document.getElementById('mine-search');
            const count = document.getElementById('mine-count');
            const empty = document.getElementById('mine-empty');
            const pager = document.getElementById('mine-pager');
            let status = '';
            let page = 1;

            function renderMine() {
                const q = search ? search.value.trim().toLowerCase() : '';
                const matched = rows.filter((r) => {
                    const okS = !status || r.dataset.status === status;
                    const okQ = !q || r.textContent.toLowerCase().includes(q);
                    return okS && okQ;
                });
                const totalPages = Math.max(1, Math.ceil(matched.length / PER_PAGE));
                if (page > totalPages) page = totalPages;
                const slice = matched.slice((page - 1) * PER_PAGE, page * PER_PAGE);

                rows.forEach((r) => {
                    r.style.display = 'none';
                });
                slice.forEach((r) => {
                    r.style.display = '';
                });
                mineTable.style.display = matched.length ? '' : 'none';
                if (empty) empty.hidden = matched.length > 0;
                if (count) {
                    count.textContent = matched.length ?
                        `Menampilkan ${slice.length} dari ${matched.length} materi` :
                        'Menampilkan 0 dari 0 materi';
                }
                pills.forEach((p) => {
                    const active = p.dataset.mineStatus === status;
                    p.className = 'btn btn-sm ' + (active ? 'btn-primary' : 'btn-outline');
                });
                renderPager(pager, page, totalPages, (p) => {
                    page = p;
                    renderMine();
                });
            }

            pills.forEach((p) => {
                p.addEventListener('click', () => {
                    status = p.dataset.mineStatus || '';
                    page = 1;
                    renderMine();
                });
            });
            if (search) search.addEventListener('input', () => {
                page = 1;
                renderMine();
            });
            renderMine();
        }
    })();
</script>
<?php require_once __DIR__ . '/../components/footer.php'; ?>