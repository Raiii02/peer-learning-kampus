<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../components/empty-state.php';

check_session_timeout();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'mahasiswa') {
    header('Location: ../index.php');
    exit;
}
date_default_timezone_set('Asia/Jakarta');

$uid = (int) $_SESSION['user_id'];
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($token, $_POST['csrf_token'] ?? '')) {
    $_SESSION['flash']['error'] = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    header('Location: availability.php');
    exit;
}

$hasKuotaCol = false;
$colCheck = $conn->query("SHOW COLUMNS FROM Jadwal_Tutor LIKE 'kuota'");
if ($colCheck && $colCheck->num_rows > 0) {
    $hasKuotaCol = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? 'tambah';

    if ($aksi === 'hapus') {
        $idJadwal = (int) ($_POST['id_jadwal'] ?? 0);
        $cek = $conn->prepare("
            SELECT j.id_jadwal,
                   (SELECT COUNT(*) FROM Sesi_Tutoring st WHERE st.id_jadwal = j.id_jadwal AND st.status NOT IN ('Dibatalkan','Ditolak')) AS aktif,
                   (SELECT COUNT(*) FROM Sesi_Tutoring st WHERE st.id_jadwal = j.id_jadwal) AS total_ref
            FROM Jadwal_Tutor j
            JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
            WHERE j.id_jadwal = ? AND t.id_user = ?
            LIMIT 1
        ");
        $cek->execute([$idJadwal, $uid]);
        $row = $cek->get_result()->fetch_assoc();

        if (!$row) {
            $_SESSION['flash']['error'] = 'Jadwal tidak ditemukan.';
        } elseif ((int) $row['aktif'] > 0) {
            $_SESSION['flash']['error'] = 'Jadwal yang sudah memiliki peserta aktif tidak dapat dihapus.';
        } else {
            if ((int) $row['total_ref'] > 0) {
                $conn->prepare("UPDATE Jadwal_Tutor SET status_slot = 'Dibatalkan' WHERE id_jadwal = ?")
                    ->execute([$idJadwal]);
            } else {
                $conn->prepare("DELETE FROM Jadwal_Tutor WHERE id_jadwal = ?")
                    ->execute([$idJadwal]);
            }
            $_SESSION['flash']['success'] = 'Jadwal berhasil dihapus.';
        }
    } else {
        $idTm    = (int) ($_POST['id_tutor_mk'] ?? 0);
        $tgl     = trim($_POST['tanggal'] ?? '');
        $mulai   = trim($_POST['jam_mulai'] ?? '');
        $selesai = trim($_POST['jam_selesai'] ?? '');
        $metode  = $_POST['metode'] ?? 'Daring';
        $kuota   = max(1, min(20, (int) ($_POST['kuota'] ?? 1)));

        $s = $conn->prepare("SELECT 1 FROM Tutor_Mata_Kuliah WHERE id_tutor_mk = ? AND id_user = ? AND status_verifikasi = 'Disetujui'");
        $s->execute([$idTm, $uid]);
        $punya = (bool) $s->get_result()->fetch_row();

        $b = $conn->prepare("
            SELECT 1
            FROM Jadwal_Tutor j
            JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
            WHERE t.id_user = ? AND j.tanggal = ? AND j.status_slot <> 'Dibatalkan'
              AND j.jam_mulai < ? AND j.jam_selesai > ?
        ");
        $b->execute([$uid, $tgl, $selesai, $mulai]);
        $bentrok = (bool) $b->get_result()->fetch_row();

        $minDate = date('Y-m-d', strtotime('+1 day'));

        if (!$punya || !in_array($metode, ['Tatap Muka', 'Daring'], true)) {
            $_SESSION['flash']['error'] = 'Isian jadwal tidak valid.';
        } elseif ($tgl === '' || $tgl < $minDate) {
            $_SESSION['flash']['error'] = 'Jadwal minimal 1 hari sebelumnya (mulai ' . date('d M Y', strtotime($minDate)) . ').';
        } elseif ($mulai === '' || $selesai === '' || $selesai <= $mulai) {
            $_SESSION['flash']['error'] = 'Jam selesai harus lebih besar dari jam mulai.';
        } elseif ($bentrok) {
            $_SESSION['flash']['error'] = 'Jadwal bentrok dengan slot lain yang sudah ada.';
        } else {
            try {
                if ($hasKuotaCol) {
                    $conn->prepare("INSERT INTO Jadwal_Tutor (id_tutor_mk, tanggal, jam_mulai, jam_selesai, metode, kuota, status_slot) VALUES (?, ?, ?, ?, ?, ?, 'Tersedia')")
                        ->execute([$idTm, $tgl, $mulai, $selesai, $metode, $kuota]);
                } else {
                    $conn->prepare("INSERT INTO Jadwal_Tutor (id_tutor_mk, tanggal, jam_mulai, jam_selesai, metode, status_slot) VALUES (?, ?, ?, ?, ?, 'Tersedia')")
                        ->execute([$idTm, $tgl, $mulai, $selesai, $metode]);
                }
                $_SESSION['flash']['success'] = 'Jadwal berhasil ditambahkan.';
            } catch (mysqli_sql_exception $e) {
                $_SESSION['flash']['error'] = 'Slot jadwal di jam tersebut sudah pernah ditambahkan.';
            }
        }
    }

    header('Location: availability.php');
    exit;
}

$s = $conn->prepare("SELECT t.id_tutor_mk, m.nama_mk FROM Tutor_Mata_Kuliah t JOIN Mata_Kuliah m ON m.id_mk = t.id_mk WHERE t.id_user = ? AND t.status_verifikasi = 'Disetujui' ORDER BY m.nama_mk");
$s->execute([$uid]);
$mk = $s->get_result()->fetch_all(MYSQLI_ASSOC);

$kuotaSelect = $hasKuotaCol ? "j.kuota" : "1 AS kuota";
$s = $conn->prepare("
    SELECT j.*, {$kuotaSelect}, m.nama_mk,
           (SELECT COUNT(*) FROM Sesi_Tutoring st WHERE st.id_jadwal = j.id_jadwal AND st.status NOT IN ('Dibatalkan','Ditolak')) AS terisi
    FROM Jadwal_Tutor j
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    WHERE t.id_user = ? AND j.tanggal >= ? AND j.status_slot <> 'Dibatalkan'
    ORDER BY j.tanggal ASC, j.jam_mulai ASC
");
$s->execute([$uid, date('Y-m-d')]);
$jadwal = $s->get_result()->fetch_all(MYSQLI_ASSOC);

$minDate   = date('Y-m-d', strtotime('+1 day'));
$navTitle  = 'Ketersediaan';
$pageTitle = 'Ketersediaan - Tutor PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Ketersediaan Jadwal</h2>
        <?php if ($mk): ?>
            <form method="POST" class="card" style="margin-bottom:1.5rem;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="aksi" value="tambah">
                <h3 style="margin-bottom:0.85rem;">Tambah Slot Jadwal</h3>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:0.85rem;">
                    <div class="form-group" style="margin:0;">
                        <label class="form-label">Mata Kuliah</label>
                        <select name="id_tutor_mk" class="form-control" required>
                            <?php foreach ($mk as $m): ?>
                                <option value="<?= (int) $m['id_tutor_mk'] ?>"><?= htmlspecialchars($m['nama_mk'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label class="form-label">Tanggal <small class="text-muted">(min. <?= date('d M Y', strtotime($minDate)) ?>)</small></label>
                        <input type="date" name="tanggal" class="form-control" min="<?= $minDate ?>" value="<?= $minDate ?>" required>
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label class="form-label">Jam Mulai</label>
                        <input type="time" name="jam_mulai" class="form-control" required>
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label class="form-label">Jam Selesai</label>
                        <input type="time" name="jam_selesai" class="form-control" required>
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label class="form-label">Metode</label>
                        <select name="metode" class="form-control">
                            <option value="Daring">Daring</option>
                            <option value="Tatap Muka">Tatap Muka</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label class="form-label">Maks. Peserta (Kuota)</label>
                        <input type="number" name="kuota" class="form-control" min="1" max="20" value="1" required>
                    </div>
                </div>
                <?php if (!$hasKuotaCol): ?>
                    <small class="text-muted" style="display:block; margin-top:0.5rem;">Jalankan <code>ALTER TABLE Jadwal_Tutor ADD COLUMN kuota ...</code> agar kuota tersimpan di database.</small>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary" style="margin-top:1rem;">Tambah Jadwal</button>
            </form>
        <?php else: ?>
            <div style="margin-bottom:1.5rem;">
                <?php
                render_empty_state([
                    'icon'        => '📚',
                    'title'       => 'Belum Ada Mata Kuliah Disetujui',
                    'description' => 'Kamu perlu memiliki minimal satu mata kuliah tutor berstatus Disetujui sebelum menambah jadwal.',
                    'cta_label'   => 'Lihat Mata Kuliah Saya',
                    'cta_url'     => 'subjects.php',
                    'compact'     => true,
                ]);
                ?>
            </div>
        <?php endif; ?>

        <div class="card" style="overflow-x:auto;">
            <h3 style="margin-bottom:0.85rem;">Jadwal Mendatang</h3>
            <?php if ($jadwal): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Jadwal</th>
                            <th>Mata Kuliah</th>
                            <th>Metode</th>
                            <th>Kuota</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($jadwal as $j): ?>
                            <?php
                            $terisi    = (int) $j['terisi'];
                            $kuotaVal  = (int) $j['kuota'];
                            $canDelete = ($terisi === 0);
                            $delSub    = json_encode('Slot ' . date('d M Y', strtotime($j['tanggal'])) . ' (' . substr($j['jam_mulai'], 0, 5) . '–' . substr($j['jam_selesai'], 0, 5) . ') untuk "' . $j['nama_mk'] . '" akan dihapus.', JSON_UNESCAPED_UNICODE);
                            ?>
                            <tr>
                                <td>
                                    <strong><?= date('d M Y', strtotime($j['tanggal'])) ?></strong><br>
                                    <small class="text-muted"><?= substr($j['jam_mulai'], 0, 5) ?>–<?= substr($j['jam_selesai'], 0, 5) ?> WIB</small>
                                </td>
                                <td><?= htmlspecialchars($j['nama_mk'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($j['metode'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><strong><?= $terisi ?>/<?= $kuotaVal ?></strong></td>
                                <td><span class="badge <?= status_badge_class($j['status_slot']) ?>"><?= htmlspecialchars($j['status_slot'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td>
                                    <?php if ($canDelete): ?>
                                        <form method="POST" style="display:inline;" onsubmit='return confirmAction({
                                            form: this,
                                            title: "Hapus Jadwal?",
                                            subtitle: <?= htmlspecialchars($delSub, ENT_QUOTES, 'UTF-8') ?>,
                                            confirmText: "Ya, Hapus",
                                            cancelText: "Batal",
                                            buttonStyle: "danger"
                                        });'>
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="aksi" value="hapus">
                                            <input type="hidden" name="id_jadwal" value="<?= (int) $j['id_jadwal'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted" style="font-size:0.82rem;">Terisi</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '🗓️',
                    'title'       => 'Belum Ada Jadwal',
                    'description' => 'Tambahkan slot ketersediaan pertamamu agar mahasiswa bisa mulai melakukan booking.',
                    'compact'     => true,
                ]);
                ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/confirm-modal.php'; ?>
<?php require_once __DIR__ . '/../components/footer.php'; ?>