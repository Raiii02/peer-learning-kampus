<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../components/notification_service.php';
require_once __DIR__ . '/../components/empty-state.php';
require_role('mahasiswa');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi   = $_POST['aksi'] ?? '';
    $isAjax = (($_POST['ajax'] ?? '') === '1');

    if ($aksi === 'read' && isset($_POST['id'])) {
        markNotificationAsRead((int) $_POST['id'], $uid);
        if ($isAjax) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['ok' => true]);
            exit;
        }
    } elseif ($aksi === 'read_all') {
        markAllNotificationsAsRead($uid);
        $_SESSION['flash']['success'] = 'Semua notifikasi ditandai dibaca.';
    } elseif ($aksi === 'delete' && isset($_POST['id'])) {
        deleteNotification((int) $_POST['id'], $uid);
        $_SESSION['flash']['success'] = 'Notifikasi berhasil dihapus.';
    } elseif ($aksi === 'delete_all') {
        $stDel = $conn->prepare("DELETE FROM Notifikasi WHERE id_user = ?");
        $stDel->execute([$uid]);
        $_SESSION['flash']['success'] = 'Semua notifikasi berhasil dihapus.';
    }
    header('Location: notifications.php');
    exit;
}

$notifData   = getUserNotifications($uid, 1, 100);
$notifItems  = $notifData['items'] ?? [];
$notifUnread = count(array_filter($notifItems, fn($n) => empty($n['sudah_dibaca'])));

// Resolve tujuan link sesi berdasarkan peran user (peserta vs tutor)
$sesiLinkMap = [];
$sesiIds = array_values(array_unique(array_filter(array_map(fn($n) => (int) ($n['id_sesi'] ?? 0), $notifItems))));
if ($sesiIds) {
    $ph = implode(',', array_fill(0, count($sesiIds), '?'));
    $stS = $conn->prepare("
        SELECT s.id_sesi, s.id_peserta, s.status, t.id_user AS id_tutor
        FROM Sesi_Tutoring s
        JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
        JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
        WHERE s.id_sesi IN ($ph)
    ");
    $stS->execute($sesiIds);
    foreach ($stS->get_result()->fetch_all(MYSQLI_ASSOC) as $sr) {
        $sid = (int) $sr['id_sesi'];
        if ((int) $sr['id_peserta'] === $uid) {
            $sesiLinkMap[$sid] = [
                'url'   => 'booking-details.php?id=' . $sid,
                'label' => 'Lihat Sesi',
                'short' => 'Sesi',
            ];
        } elseif ((int) $sr['id_tutor'] === $uid) {
            if (in_array($sr['status'], ['Menunggu', 'Menunggu Pembayaran', 'Dibayar'], true)) {
                $sesiLinkMap[$sid] = [
                    'url'   => '../tutor/requests.php',
                    'label' => 'Permintaan Masuk',
                    'short' => 'Permintaan',
                ];
            } else {
                $sesiLinkMap[$sid] = [
                    'url'   => '../tutor/sessions.php',
                    'label' => 'Jadwal Mengajar',
                    'short' => 'Jadwal',
                ];
            }
        }
    }
}

$pageTitle = 'Notifikasi - PEERS';
$navTitle  = 'Notifikasi';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1.25rem;">
            <div>
                <h2 style="margin-bottom:0.15rem;">Notifikasi</h2>
                <p class="text-muted" style="margin:0; font-size:0.9rem;">Riwayat pembaruan sesi, materi, dan aktivitas akun kamu (WIB).</p>
            </div>
            <?php if ($notifItems): ?>
                <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                    <?php if ($notifUnread > 0): ?>
                        <form method="POST" id="notif-read-all-form">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="aksi" value="read_all">
                            <button type="submit" class="btn btn-outline btn-sm"><i class="bi bi-check2-all"></i> Tandai Semua Dibaca</button>
                        </form>
                    <?php endif; ?>
                    <form method="POST" onsubmit="return confirmAction({
                        form: this,
                        title: 'Hapus Semua Notifikasi?',
                        subtitle: 'Seluruh riwayat notifikasi kamu akan dihapus secara permanen.',
                        confirmText: 'Ya, Hapus Semua',
                        cancelText: 'Batal',
                        buttonStyle: 'danger'
                    });">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="aksi" value="delete_all">
                        <button type="submit" class="btn btn-danger btn-sm"><i class="bi bi-trash"></i> Hapus Semua</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($notifItems): ?>
            <div class="card" style="display:flex; gap:0.75rem; flex-wrap:wrap; align-items:center; justify-content:space-between; margin-bottom:1rem;">
                <div class="admin-filter-pills" id="notif-filter-pills">
                    <button type="button" class="btn btn-sm btn-primary" data-notif-filter="all">Semua (<span id="notif-total-num"><?= count($notifItems) ?></span>)</button>
                    <button type="button" class="btn btn-sm btn-outline" data-notif-filter="unread">Belum Dibaca (<span id="notif-unread-num"><?= $notifUnread ?></span>)</button>
                </div>
                <input id="notif-search" type="search" class="form-control" placeholder="Cari judul atau pesan..." style="width:240px; max-width:100%;">
            </div>

            <div style="margin-bottom:0.75rem;">
                <small id="notif-count" class="text-muted"></small>
            </div>
        <?php endif; ?>

        <div class="card" style="padding:0.75rem !important;">
            <?php if ($notifItems): ?>
                <div id="notif-list">
                    <?php foreach ($notifItems as $n):
                        $isUnread = empty($n['sudah_dibaca']);
                        $ts       = (int) strtotime($n['created_at']);
                        $waktuFmt = date('d M Y, H:i', $ts) . ' WIB';
                        $sid      = !empty($n['id_sesi']) ? (int) $n['id_sesi'] : 0;
                        $linkInfo = ($sid > 0 && isset($sesiLinkMap[$sid])) ? $sesiLinkMap[$sid] : null;
                        $detail   = [
                            'id'     => (int) $n['id_notifikasi'],
                            'judul'  => $n['judul'],
                            'pesan'  => $n['pesan'],
                            'waktu'  => $waktuFmt,
                            'unread' => $isUnread,
                            'url'    => $linkInfo['url'] ?? '',
                            'label'  => $linkInfo['label'] ?? 'Lihat Sesi',
                        ];
                    ?>
                        <div class="notif-row <?= $isUnread ? 'is-unread' : '' ?>" data-unread="<?= $isUnread ? '1' : '0' ?>" data-id="<?= (int) $n['id_notifikasi'] ?>">
                            <div class="notif-row-main js-open-notif" data-notif="<?= htmlspecialchars(json_encode($detail, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                                <div style="display:flex; align-items:center; gap:0.5rem; flex-wrap:wrap;">
                                    <strong class="notif-row-title"><?= htmlspecialchars($n['judul'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <?php if ($isUnread): ?>
                                        <span class="badge badge-success js-unread-badge">Baru</span>
                                    <?php endif; ?>
                                </div>
                                <p style="margin:0.3rem 0; color:#334155; font-size:0.92rem;"><?= htmlspecialchars($n['pesan'], ENT_QUOTES, 'UTF-8') ?></p>
                                <small class="text-muted" data-ts="<?= $ts ?>" data-time="<?= htmlspecialchars($n['created_at'], ENT_QUOTES, 'UTF-8') ?>" title="<?= date('d M Y H:i:s', $ts) ?> WIB">
                                    <?= $waktuFmt ?>
                                </small>
                            </div>
                            <div style="display:flex; gap:0.4rem; flex-shrink:0; flex-wrap:wrap;">
                                <?php if ($linkInfo): ?>
                                    <a href="<?= htmlspecialchars($linkInfo['url'], ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline btn-sm"><?= htmlspecialchars($linkInfo['short'], ENT_QUOTES, 'UTF-8') ?></a>
                                <?php endif; ?>
                                <?php if ($isUnread): ?>
                                    <form method="POST" class="js-read-form">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="aksi" value="read">
                                        <input type="hidden" name="id" value="<?= (int) $n['id_notifikasi'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">Dibaca</button>
                                    </form>
                                <?php endif; ?>
                                <form method="POST" onsubmit="return confirmAction({
                                    form: this,
                                    title: 'Hapus Notifikasi?',
                                    subtitle: 'Notifikasi ini akan dihapus dari riwayat kamu.',
                                    confirmText: 'Hapus',
                                    cancelText: 'Batal',
                                    buttonStyle: 'danger'
                                });">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="aksi" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $n['id_notifikasi'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div id="notif-empty" hidden>
                    <?php
                    render_empty_state([
                        'icon'        => '🔍',
                        'title'       => 'Notifikasi Tidak Ditemukan',
                        'description' => 'Tidak ada notifikasi yang cocok dengan filter atau pencarian ini.',
                        'compact'     => true,
                    ]);
                    ?>
                </div>
            <?php else: ?>
                <?php
                render_empty_state([
                    'icon'        => '🔔',
                    'title'       => 'Belum Ada Notifikasi',
                    'description' => 'Pembaruan sesi tutoring, pembayaran, dan moderasi materi akan muncul di sini.',
                    'compact'     => true,
                ]);
                ?>
            <?php endif; ?>
        </div>

        <?php if ($notifItems): ?>
            <div id="notif-pager" class="admin-filter-pills" style="justify-content:center; margin-top:1.25rem;"></div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Detail Notifikasi -->
<div id="notifDetailModal" class="study-confirm-overlay" role="dialog" aria-modal="true" aria-labelledby="nd-title">
    <div class="study-confirm-card">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:0.75rem; margin-bottom:0.5rem;">
            <h2 id="nd-title" class="study-confirm-title" style="margin:0;">Detail Notifikasi</h2>
            <span id="nd-badge" class="badge badge-success" hidden>Baru</span>
        </div>
        <small id="nd-time" class="text-muted" style="display:block; margin-bottom:1rem;"></small>
        <div class="study-confirm-box">
            <p id="nd-pesan" style="margin:0; color:#334155; line-height:1.6; white-space:pre-line;"></p>
        </div>
        <div class="study-confirm-actions">
            <button type="button" class="study-btn-cancel" id="nd-close">Tutup</button>
            <a id="nd-sesi-link" href="#" class="study-btn-submit" hidden style="text-decoration:none;">Lihat Sesi</a>
        </div>
    </div>
</div>

<?php if ($notifItems): ?>
    <script>
        (() => {
            const csrf = <?= json_encode($token) ?>;
            const rows = Array.from(document.querySelectorAll('#notif-list .notif-row'));
            const pills = Array.from(document.querySelectorAll('[data-notif-filter]'));
            const search = document.getElementById('notif-search');
            const count = document.getElementById('notif-count');
            const empty = document.getElementById('notif-empty');
            const pager = document.getElementById('notif-pager');
            const modal = document.getElementById('notifDetailModal');
            const closeBtn = document.getElementById('nd-close');
            const sesiLink = document.getElementById('nd-sesi-link');
            const unreadNumEl = document.getElementById('notif-unread-num');
            const readAllForm = document.getElementById('notif-read-all-form');
            const PER_PAGE = 10;

            let filter = 'all';
            let page = 1;

            function closeDetail() {
                if (modal) modal.classList.remove('is-open');
            }

            function markRowReadUI(row, trigger, detail) {
                if (!row || row.dataset.unread !== '1') return;
                row.dataset.unread = '0';
                row.classList.remove('is-unread');

                const badge = row.querySelector('.js-unread-badge');
                if (badge) badge.remove();

                const readForm = row.querySelector('.js-read-form');
                if (readForm) readForm.remove();

                if (detail) {
                    detail.unread = false;
                    if (trigger) trigger.dataset.notif = JSON.stringify(detail);
                }

                const unreadLeft = rows.filter(r => r.dataset.unread === '1').length;
                if (unreadNumEl) unreadNumEl.textContent = String(unreadLeft);
                if (unreadLeft === 0 && readAllForm) readAllForm.remove();

                if (filter === 'unread') render();
            }

            function sendMarkRead(id) {
                const body = new URLSearchParams();
                body.set('csrf_token', csrf);
                body.set('aksi', 'read');
                body.set('id', String(id));
                body.set('ajax', '1');
                fetch('notifications.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
                    },
                    body: body.toString(),
                    credentials: 'same-origin',
                }).catch(() => {});
            }

            function render() {
                const q = search ? search.value.trim().toLowerCase() : '';
                const matched = rows.filter((r) => {
                    const okF = filter === 'all' || r.dataset.unread === '1';
                    const okQ = !q || r.textContent.toLowerCase().includes(q);
                    return okF && okQ;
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
                if (empty) empty.hidden = matched.length > 0;

                if (count) {
                    count.textContent = matched.length ?
                        `Menampilkan ${slice.length} dari ${matched.length} notifikasi` :
                        'Menampilkan 0 dari 0 notifikasi';
                }

                pills.forEach((p) => {
                    const active = p.dataset.notifFilter === filter;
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
                    filter = p.dataset.notifFilter || 'all';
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

            document.addEventListener('click', (e) => {
                const trigger = e.target.closest('.js-open-notif');
                if (!trigger || !modal) return;
                try {
                    const d = JSON.parse(trigger.dataset.notif || '{}');
                    const row = trigger.closest('.notif-row');

                    document.getElementById('nd-title').textContent = d.judul || 'Detail Notifikasi';
                    document.getElementById('nd-pesan').textContent = d.pesan || '';
                    document.getElementById('nd-time').textContent = d.waktu || '';
                    document.getElementById('nd-badge').hidden = !d.unread;

                    if (sesiLink) {
                        if (d.url) {
                            sesiLink.href = d.url;
                            sesiLink.textContent = d.label || 'Lihat Sesi';
                            sesiLink.hidden = false;
                        } else {
                            sesiLink.hidden = true;
                        }
                    }

                    modal.classList.add('is-open');

                    if (d.unread && d.id) {
                        sendMarkRead(d.id);
                        markRowReadUI(row, trigger, d);
                    }
                } catch (_) {}
            });

            if (closeBtn) closeBtn.addEventListener('click', closeDetail);
            if (sesiLink) sesiLink.addEventListener('click', closeDetail);
            if (modal) {
                modal.addEventListener('click', (e) => {
                    if (e.target === modal) closeDetail();
                });
            }
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') closeDetail();
            });
            window.addEventListener('pageshow', closeDetail);

            render();
        })();
    </script>
<?php endif; ?>
<?php require_once __DIR__ . '/../components/confirm-modal.php'; ?>
<?php require_once __DIR__ . '/../components/footer.php'; ?>