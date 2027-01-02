<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../components/empty-state.php';

check_session_timeout();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'mahasiswa') {
    header('Location: ../index.php');
    exit;
}
$uid = (int) $_SESSION['user_id'];

$where  = ["t.status_verifikasi = 'Disetujui'", "u.status_akun = 'Aktif'", 'u.id_user <> ?'];
$params = [$uid];

$sql = "
   SELECT t.id_tutor_mk, t.tarif_per_jam, u.nama, u.prodi, u.angkatan, u.foto_profil, m.kode_mk, m.nama_mk, t.id_user,
           AVG(r.rating) AS rating, COUNT(r.id_ulasan_sesi) AS ulasan,
           (SELECT COUNT(*)
            FROM Jadwal_Tutor jt
            WHERE jt.id_tutor_mk = t.id_tutor_mk
              AND jt.status_slot = 'Tersedia'
              AND TIMESTAMP(jt.tanggal, jt.jam_mulai) > NOW()) AS slot_tersedia
    FROM Tutor_Mata_Kuliah t
    JOIN Users u ON u.id_user = t.id_user
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    LEFT JOIN Jadwal_Tutor j ON j.id_tutor_mk = t.id_tutor_mk
    LEFT JOIN Sesi_Tutoring s ON s.id_jadwal = j.id_jadwal
    LEFT JOIN Ulasan_Sesi r ON r.id_sesi = s.id_sesi
    WHERE " . implode(' AND ', $where) . "
    GROUP BY t.id_user, t.id_tutor_mk, t.tarif_per_jam, u.nama, u.prodi, u.angkatan, u.foto_profil, m.kode_mk, m.nama_mk
";
$stmt = $conn->prepare("$sql ORDER BY rating DESC, ulasan DESC, u.nama");
$stmt->execute($params);
$tutors = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$matkul = $conn->query("SELECT id_mk, kode_mk, nama_mk FROM Mata_Kuliah ORDER BY nama_mk")->fetch_all(MYSQLI_ASSOC);
$prodiList = $conn->query("SELECT DISTINCT prodi FROM Users WHERE prodi IS NOT NULL AND prodi <> '' ORDER BY prodi")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Cari Tutor - PEERS';
$navTitle  = 'Cari Tutor';
require_once __DIR__ . '/../components/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>

    <div class="dashboard-main">
        <h2>Cari Tutor</h2>
        <form id="filter" class="card" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 1rem; align-items: end; margin-bottom: 1rem;">
            <div>
                <label class="form-label">Nama Tutor</label>
                <input type="text" name="q" class="form-control" placeholder="Masukkan nama tutor">
            </div>
            <div>
                <label class="form-label">Mata Kuliah</label>
                <select name="id_mk" class="form-control">
                    <option value="">Semua</option>
                    <?php foreach ($matkul as $m): ?>
                        <option value="<?= (int) $m['id_mk'] ?>" data-kode="<?= htmlspecialchars($m['kode_mk'], ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($m['kode_mk'] . ' - ' . $m['nama_mk'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label">Kode MK</label>
                <input type="text" name="module" class="form-control" placeholder="Masukkan kode MK">
            </div>
            <div>
                <label class="form-label">Program Studi</label>
                <select name="prodi" class="form-control">
                    <option value="">Semua</option>
                    <?php foreach ($prodiList as $p): ?>
                        <option value="<?= htmlspecialchars($p['prodi'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($p['prodi'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label">Min Rating</label>
                <select name="rating" class="form-control">
                    <option value="">Semua</option>
                    <?php foreach ([4.5, 4.0, 3.5] as $r): ?>
                        <option value="<?= $r ?>"><?= number_format($r, 1) ?>+ ★</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display: flex; gap: 0.5rem;">
                <button type="reset" class="btn btn-outline">Reset</button>
            </div>
        </form>

        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.85rem;">
            <small id="tutor-count" class="text-muted"></small>
        </div>

        <div id="tutor-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem;">
            <?php foreach ($tutors as $t): ?>
                <div class="kartu"
                    data-nama="<?= htmlspecialchars(strtolower($t['nama']), ENT_QUOTES, 'UTF-8') ?>"
                    data-mk="<?= htmlspecialchars($t['kode_mk'], ENT_QUOTES, 'UTF-8') ?>"
                    data-prodi="<?= htmlspecialchars($t['prodi'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    data-rating="<?= (float) $t['rating'] ?>">
                    <?php require __DIR__ . '/../components/tutor-card.php'; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div id="kosong" <?= $tutors ? 'hidden' : '' ?>>
            <?php
            render_empty_state([
                'icon'        => '🔍',
                'title'       => 'Belum Ada Tutor yang Cocok',
                'description' => 'Coba ubah kata kunci, mata kuliah, atau filter rating untuk melihat tutor lain.',
            ]);
            ?>
        </div>

        <div id="halaman" class="admin-filter-pills" style="justify-content: center; margin-top: 1.5rem;"></div>
    </div>
</div>

<script>
    (() => {
        const form = document.getElementById('filter');
        const kartu = Array.from(document.querySelectorAll('.kartu'));
        const nav = document.getElementById('halaman');
        const counter = document.getElementById('tutor-count');
        const kosong = document.getElementById('kosong');
        const perHalaman = 6;
        let halaman = 1;

        function tampilkan() {
            const f = form.elements;
            const nama = f.q.value.trim().toLowerCase();
            const kode = f.module.value.trim().toLowerCase();
            const mk = f.id_mk.selectedIndex > 0 ? f.id_mk.selectedOptions[0].dataset.kode : '';
            const prodi = f.prodi.value;
            const rating = Number(f.rating.value) || 0;

            const cocok = kartu.filter((k) => {
                const d = k.dataset;
                return d.nama.includes(nama) &&
                    d.mk.toLowerCase().includes(kode) &&
                    (!mk || d.mk === mk) &&
                    (!prodi || d.prodi === prodi) &&
                    Number(d.rating) >= rating;
            });

            const total = Math.max(1, Math.ceil(cocok.length / perHalaman));
            if (halaman > total) halaman = total;

            const awal = (halaman - 1) * perHalaman;
            const slice = cocok.slice(awal, awal + perHalaman);

            kartu.forEach((k) => {
                k.hidden = true;
            });
            slice.forEach((k) => {
                k.hidden = false;
            });

            kosong.hidden = cocok.length > 0;
            if (counter) {
                counter.textContent = cocok.length ?
                    `Menampilkan ${slice.length} dari ${cocok.length} tutor` :
                    'Menampilkan 0 dari 0 tutor';
            }

            nav.innerHTML = '';
            if (total > 1) {
                for (let i = 1; i <= total; i++) {
                    const tombol = document.createElement('button');
                    tombol.type = 'button';
                    tombol.textContent = String(i);
                    tombol.className = 'btn btn-sm ' + (i === halaman ? 'btn-primary' : 'btn-outline');
                    tombol.addEventListener('click', () => {
                        halaman = i;
                        tampilkan();
                        window.scrollTo({
                            top: 0,
                            behavior: 'smooth'
                        });
                    });
                    nav.appendChild(tombol);
                }
            }
        }

        function saring() {
            halaman = 1;
            tampilkan();
        }

        form.addEventListener('input', saring);
        form.addEventListener('change', saring);
        form.addEventListener('submit', (e) => e.preventDefault());
        form.addEventListener('reset', () => setTimeout(saring, 0));
        tampilkan();
    })();
</script>

<?php require_once __DIR__ . '/../components/footer.php'; ?>