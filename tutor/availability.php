<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
check_session_timeout();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'mahasiswa') {
    header('Location: ../index.php');
    exit;
}
date_default_timezone_set('Asia/Jakarta');

$uid = (int) $_SESSION['user_id'];
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
    exit('Token tidak valid');
}

$hasKuotaCol = false;
$colCheck = $conn->query("SHOW COLUMNS FROM Jadwal_Tutor LIKE 'kuota'");
if ($colCheck && $colCheck->num_rows > 0) {
    $hasKuotaCol = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idTm    = (int) ($_POST['id_tutor_mk'] ?? 0);
    $tgl     = $_POST['tanggal'] ?? '';
    $mulai   = $_POST['jam_mulai'] ?? '';
    $selesai = $_POST['jam_selesai'] ?? '';
    $metode  = $_POST['metode'] ?? 'Daring';
    $kuota   = max(1, min(20, (int) ($_POST['kuota'] ?? 1)));

    $s = $conn->prepare("SELECT 1 FROM Tutor_Mata_Kuliah WHERE id_tutor_mk = ? AND id_user = ? AND status_verifikasi = 'Disetujui'");
    $s->execute([$idTm, $uid]);
    $punya = (bool) $s->get_result()->fetch_row();

    // Cek bentrok dengan jadwal tutor ini di matkul mana pun
    $b = $conn->prepare("SELECT 1 FROM Jadwal_Tutor j JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk WHERE t.id_user = ? AND j.tanggal = ? AND j.status_slot <> 'Dibatalkan' AND j.jam_mulai < ? AND j.jam_selesai > ?");
    $b->execute([$uid, $tgl, $selesai, $mulai]);
    $bentrok = (bool) $b->get_result()->fetch_row();

    $minDate = date('Y-m-d', strtotime('+1 day'));

    if (!$punya || !in_array($metode, ['Tatap Muka', 'Daring'], true)) {
        $_SESSION['flash']['error'] = 'Isian jadwal tidak valid.';
    } elseif ($tgl < $minDate) {
        $_SESSION['flash']['error'] = 'Jadwal minimal 1 hari sebelumnya (mulai ' . date('d M Y', strtotime($minDate)) . ').';
    } elseif ($selesai <= $mulai) {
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
            $_SESSION['flash']['success'] = 'Jadwal ditambahkan.';
        } catch (mysqli_sql_exception $e) {
            $_SESSION['flash']['error'] = 'Jam itu udah pernah dipakai.';
        }
    }
    header('Location: availability.php');
    exit;
}

$s = $conn->prepare("SELECT t.id_tutor_mk, m.nama_mk FROM Tutor_Mata_Kuliah t JOIN Mata_Kuliah m ON m.id_mk = t.id_mk WHERE t.id_user = ? AND t.status_verifikasi = 'Disetujui'");
$s->execute([$uid]);
$mk = $s->get_result()->fetch_all(MYSQLI_ASSOC);

$kuotaSelect = $hasKuotaCol ? "j.kuota" : "1 AS kuota";
$s = $conn->prepare("
    SELECT j.*, {$kuotaSelect}, m.nama_mk,
           (SELECT COUNT(*) FROM Sesi_Tutoring st WHERE st.id_jadwal = j.id_jadwal AND st.status NOT IN ('Dibatalkan','Ditolak')) AS terisi
    FROM Jadwal_Tutor j
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    WHERE t.id_user = ? AND j.tanggal >= ?
    ORDER BY j.tanggal, j.jam_mulai
");
$s->execute([$uid, date('Y-m-d')]);
$jadwal = $s->get_result()->fetch_all(MYSQLI_ASSOC);

$navTitle = 'Ketersediaan';
$pageTitle = 'Ketersediaan - PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <form method="POST" class="card">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <label class="form-label">Mata Kuliah</label>
            <select name="id_tutor_mk" class="form-control" required>
                <?php foreach ($mk as $m): ?><option value="<?= (int) $m['id_tutor_mk'] ?>" style="color:#000"><?= htmlspecialchars($m['nama_mk']) ?></option><?php endforeach; ?>
            </select>
            <?php $minDate = date('Y-m-d', strtotime('+1 day')); ?>
            <label class="form-label">Tanggal <small class="text-muted">(minimal besok, <?= date('d M Y', strtotime($minDate)) ?>)</small></label>
            <input type="date" name="tanggal" class="form-control" min="<?= $minDate ?>" value="<?= $minDate ?>" required>
            <label class="form-label">Jam Mulai</label>
            <input type="time" name="jam_mulai" class="form-control" required>
            <label class="form-label">Jam Selesai</label>
            <input type="time" name="jam_selesai" class="form-control" required>
            <label class="form-label">Metode</label>
            <select name="metode" class="form-control">
                <option style="color:#000">Daring</option>
                <option style="color:#000">Tatap Muka</option>
            </select>
            <label class="form-label">Maksimal Peserta (Kuota per Slot)</label>
            <input type="number" name="kuota" class="form-control" min="1" max="20" value="1" required>
            <?php if (!$hasKuotaCol): ?>
                <small class="text-muted" style="display:block; margin-top:0.25rem;">Jalankan <code>ALTER TABLE Jadwal_Tutor ADD COLUMN kuota ...</code> agar kuota tersimpan di database.</small>
            <?php endif; ?>
            <button class="btn btn-primary" style="margin-top:1rem">Tambah Jadwal</button>
        </form>
        <div class="card" style="margin-top:1.5rem">
            <?php foreach ($jadwal as $j): ?>
                <p>
                    <?= date('d M Y', strtotime($j['tanggal'])) ?>, <?= substr($j['jam_mulai'], 0, 5) ?>-<?= substr($j['jam_selesai'], 0, 5) ?>
                    · <?= htmlspecialchars($j['nama_mk']) ?>
                    · <?= htmlspecialchars($j['metode']) ?>
                    · Kuota: <strong><?= (int) $j['terisi'] ?>/<?= (int) $j['kuota'] ?></strong>
                    · <strong><?= htmlspecialchars($j['status_slot']) ?></strong>
                </p>
            <?php endforeach; ?>
            <?php if (!$jadwal): ?><p class="text-muted">Belum ada jadwal.</p><?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../components/footer.php'; ?>