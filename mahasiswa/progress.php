<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../components/empty-state.php';
require_role('mahasiswa');

$uid = (int) $_SESSION['user_id'];
$st  = $conn->prepare("
    SELECT h.*, s.topik, m.nama_mk, u.nama AS tutor
    FROM Hasil_Belajar h
    JOIN Sesi_Tutoring s ON s.id_sesi = h.id_sesi
    JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
    JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
    JOIN Mata_Kuliah m ON m.id_mk = t.id_mk
    JOIN Users u ON u.id_user = t.id_user
    WHERE s.id_peserta = ?
    ORDER BY h.tanggal DESC, FIELD(h.tahap,'Sesudah','Sebelum')
");
$st->execute([$uid]);
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$sebelum = array_column(array_filter($rows, fn($r) => $r['tahap'] === 'Sebelum'), 'nilai');
$sesudah = array_column(array_filter($rows, fn($r) => $r['tahap'] === 'Sesudah'), 'nilai');
$avgSeb  = $sebelum ? array_sum($sebelum) / count($sebelum) : null;
$avgSes  = $sesudah ? array_sum($sesudah) / count($sesudah) : null;
$delta   = ($avgSeb !== null && $avgSes !== null) ? ($avgSes - $avgSeb) : null;
$deltaColor = $delta === null ? '' : ($delta > 0 ? 'color:#15803d;' : ($delta < 0 ? 'color:#dc2626;' : ''));

$pageTitle = 'Hasil Belajar - PEERS';
$navTitle  = 'Hasil Belajar';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Perkembangan Hasil Belajar</h2>

        <div class="pay-stats-grid">
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= $avgSeb !== null ? number_format($avgSeb, 1) : '-' ?></div>
                    <div class="stat-label">Rata-rata Sebelum</div>
                </div>
            </div>
            <div class="card stat-card">
                <div>
                    <div class="stat-value"><?= $avgSes !== null ? number_format($avgSes, 1) : '-' ?></div>
                    <div class="stat-label">Rata-rata Sesudah</div>
                </div>
            </div>
            <div class="card stat-card">
                <div>
                    <div class="stat-value" <?= $deltaColor !== '' ? 'style="' . $deltaColor . '"' : '' ?>>
                        <?= $delta !== null ? sprintf('%+.1f', $delta) : '-' ?>
                    </div>
                    <div class="stat-label">Perubahan Nilai</div>
                </div>
            </div>
        </div>

        <?php if ($rows): ?>
            <div class="card" style="display:flex; gap:0.75rem; flex-wrap:wrap; align-items:center; justify-content:space-between; margin-bottom:1rem;">
                <div class="admin-filter-pills" id="prog-tahap-pills">
                    <?php foreach (['' => 'Semua', 'Sebelum' => 'Sebelum', 'Sesudah' => 'Sesudah'] as $v => $l): ?>
                        <button type="button" class="btn btn-sm <?= $v === '' ? 'btn-primary' : 'btn-outline' ?>" data-prog-tahap="<?= htmlspecialchars($v, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($l, ENT_QUOTES, 'UTF-8') ?></button>
                    <?php endforeach; ?>
                </div>
                <input id="prog-search" type="search" class="form-control" placeholder="Cari MK, topik, tutor..." style="width:240px; max-width:100%;">
            </div>

            <div style="margin-bottom:0.75rem;">
                <small id="prog-count" class="text-muted"></small>
            </div>
        <?php endif; ?>

        <div class="card" style="overflow-x:auto;">
            <?php if ($rows): ?>
                <table id="prog-table" class="table" data-no-filter>
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Mata Kuliah &amp; Topik</th>
                            <th>Tahap</th>
                            <th>Asesmen</th>
                            <th>Nilai</th>
                            <th>Sesi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr data-tahap="<?= htmlspecialchars($r['tahap'], ENT_QUOTES, 'UTF-8') ?>">
                                <td><?= date('d M Y', strtotime($r['tanggal'])) ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($r['nama_mk'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                    <small class="text-muted"><?= htmlspecialchars($r['topik'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($r['tutor'], ENT_QUOTES, 'UTF-8') ?></small>
                                </td>
                                <td><span class="badge <?= $r['tahap'] === 'Sesudah' ? 'badge-success' : 'badge-warning' ?>"><?= htmlspecialchars($r['tahap'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><?= htmlspecialchars($r['jenis_asesmen'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><strong><?= number_format((float) $r['nilai'], 1) ?></strong> / 100</td>
                                <td><a href="booking-details.php?id=<?= (int) $r['id_sesi'] ?>" class="btn btn-outline btn-sm">Detail</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div id="prog-empty" hidden>
                    <?php
                    render_empty_state([
                        'icon'        => '🔍',
                        'title'       => 'Data Tidak Ditemukan',
                        'description' => 'Coba ubah filter tahap atau kata kunci pencarian.',
                        'compact'     => true,
                    ]);
                    ?>
                </div>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '📈',
                    'title'       => 'Belum Ada Catatan Hasil Belajar',
                    'description' => 'Catat nilai Sebelum & Sesudah dari sesi tutoring kamu untuk memantau perkembangan belajarmu.',
                    'cta_label'   => 'Lihat Sesi Saya',
                    'cta_url'     => 'bookings.php',
                ]);
                ?>
            <?php endif; ?>
        </div>

        <?php if ($rows): ?>
            <div id="prog-pager" class="admin-filter-pills" style="justify-content:center; margin-top:1.25rem;"></div>
        <?php endif; ?>
    </div>
</div>

<?php if ($rows): ?>
    <script>
        (() => {
            const table = document.getElementById('prog-table');
            if (!table) return;
            const rows = Array.from(table.querySelectorAll('tbody tr'));
            const pills = Array.from(document.querySelectorAll('[data-prog-tahap]'));
            const search = document.getElementById('prog-search');
            const count = document.getElementById('prog-count');
            const empty = document.getElementById('prog-empty');
            const pager = document.getElementById('prog-pager');
            const PER_PAGE = 10;

            let tahap = '';
            let page = 1;

            function render() {
                const q = search ? search.value.trim().toLowerCase() : '';
                const matched = rows.filter((r) => {
                    const okT = !tahap || r.dataset.tahap === tahap;
                    const okQ = !q || r.textContent.toLowerCase().includes(q);
                    return okT && okQ;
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
                table.style.display = matched.length ? '' : 'none';
                if (empty) empty.hidden = matched.length > 0;

                if (count) {
                    count.textContent = matched.length ?
                        `Menampilkan ${slice.length} dari ${matched.length} catatan` :
                        'Menampilkan 0 dari 0 catatan';
                }

                pills.forEach((p) => {
                    const active = p.dataset.progTahap === tahap;
                    p.className = 'btn btn-sm ' + (active ? 'btn-primary' : 'btn-outline');
                });

                pager.innerHTML = '';
                if (totalPages > 1) {
                    for (let i = 1; i <= totalPages; i++) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.textContent = String(i);
                        btn.className = 'btn btn-sm ' + (i === page ? 'btn-primary' : 'btn-outline');
                        btn.addEventListener('click', () => {
                            page = i;
                            render();
                            window.scrollTo({
                                top: 0,
                                behavior: 'smooth'
                            });
                        });
                        pager.appendChild(btn);
                    }
                }
            }

            pills.forEach((p) => {
                p.addEventListener('click', () => {
                    tahap = p.dataset.progTahap || '';
                    page = 1;
                    render();
                });
            });
            if (search) {
                search.addEventListener('input', () => {
                    page = 1;
                    render();
                });
            }

            render();
        })();
    </script>
<?php endif; ?>
<?php require_once __DIR__ . '/../components/footer.php'; ?>