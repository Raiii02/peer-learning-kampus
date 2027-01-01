<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../components/notification_service.php';
require_role('admin');

$uid   = (int) $_SESSION['user_id'];
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'read' && isset($_POST['id'])) {
        markNotificationAsRead((int) $_POST['id'], $uid);
    } elseif ($aksi === 'read_all') {
        markAllNotificationsAsRead($uid);
        $_SESSION['flash']['success'] = 'Semua notifikasi ditandai dibaca.';
    } elseif ($aksi === 'delete' && isset($_POST['id'])) {
        deleteNotification((int) $_POST['id'], $uid);
    }
    header('Location: notifications.php');
    exit;
}

$data = getUserNotifications($uid, 1, 200);

$pageTitle = 'Notifikasi Admin - PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1rem;">
            <div>
                <h2 style="margin-bottom:0.15rem;">Notifikasi Admin</h2>
            </div>
            <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                <?php $hasUnread = count(array_filter($data['items'], fn($n) => !$n['sudah_dibaca'])) > 0; ?>
                <form method="POST" id="form-read-all-instant" data-no-ajax style="<?= $hasUnread ? '' : 'display:none;' ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                    <input type="hidden" name="aksi" value="read_all">
                    <button type="submit" class="btn btn-outline btn-sm"><i class="bi bi-check2-all"></i> Tandai Semua Dibaca</button>
                </form>
                <button type="button" id="btn-delete-all-notif" class="btn btn-danger btn-sm" style="<?= $data['items'] ? '' : 'display:none;' ?>">Hapus Semua</button>
            </div>
        </div>

        <div class="card admin-filter-bar" id="notif-filter-bar">
            <div class="admin-filter-pills">
                <button type="button" class="btn btn-sm btn-primary" data-notif-filter="all">Semua</button>
                <button type="button" class="btn btn-sm btn-outline" data-notif-filter="unread">Belum Dibaca</button>
            </div>
            <small id="notif-count" class="text-muted"></small>
        </div>

        <div class="card" id="notif-list" style="padding:0.75rem !important;">
            <?php if ($data['items']): ?>
                <?php foreach ($data['items'] as $n): ?>
                    <div class="notif-item <?= $n['sudah_dibaca'] ? '' : 'unread' ?>"
                        data-id="<?= (int) $n['id_notifikasi'] ?>"
                        data-read="<?= $n['sudah_dibaca'] ? '1' : '0' ?>"
                        data-title="<?= htmlspecialchars($n['judul'], ENT_QUOTES, 'UTF-8') ?>"
                        data-msg="<?= htmlspecialchars($n['pesan'], ENT_QUOTES, 'UTF-8') ?>"
                        data-date="<?= date('d M Y, H:i', strtotime($n['created_at'])) ?> WIB">
                        <div class="notif-item-body">
                            <div style="display:flex; align-items:center; gap:0.5rem; flex-wrap:wrap;">
                                <strong style="color:#0f172a;"><?= htmlspecialchars($n['judul']) ?></strong>
                                <?php if (!$n['sudah_dibaca']): ?>
                                    <span class="badge badge-success notif-new-badge">Baru</span>
                                <?php endif; ?>
                            </div>
                            <p class="notif-item-msg"><?= htmlspecialchars($n['pesan']) ?></p>
                            <small class="text-muted" data-ts="<?= (int) strtotime($n['created_at']) ?>" data-time="<?= htmlspecialchars($n['created_at']) ?>" title="<?= date('d M Y H:i:s', strtotime($n['created_at'])) ?> WIB">
                                <?= date('d M Y H:i', strtotime($n['created_at'])) ?> WIB
                            </small>
                        </div>
                        <div style="display:flex; gap:0.4rem; flex-shrink:0;" data-notif-actions>
                            <?php if (!$n['sudah_dibaca']): ?>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                    <input type="hidden" name="aksi" value="read">
                                    <input type="hidden" name="id" value="<?= (int) $n['id_notifikasi'] ?>">
                                    <button class="btn btn-outline btn-sm">Dibaca</button>
                                </form>
                            <?php endif; ?>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                <input type="hidden" name="aksi" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $n['id_notifikasi'] ?>">
                                <button class="btn btn-danger btn-sm">Hapus</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="text-muted" style="text-align:center; padding:2rem 0; margin:0;">Belum ada notifikasi.</p>
            <?php endif; ?>
            <p id="notif-empty" class="text-muted" style="display:none; text-align:center; padding:2rem 0; margin:0;">Tidak ada notifikasi pada filter ini.</p>
        </div>

        <div id="notif-pager" class="admin-filter-pills" style="justify-content:center; margin-top:1.1rem;"></div>
    </div>
</div>

<div id="notifDetailModal" class="notif-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="ndmTitle">
    <div class="notif-modal">
        <h3 id="ndmTitle" style="margin:0 0 0.25rem; font-size:1.1rem;"></h3>
        <small id="ndmDate" class="text-muted"></small>
        <div id="ndmMsg" class="notif-modal-msg"></div>
        <div class="notif-modal-actions">
            <a id="ndmLink" href="#" class="btn btn-primary btn-sm" style="display:none;">Buka Sesi</a>
            <button type="button" id="ndmClose" class="btn btn-outline btn-sm">Tutup</button>
        </div>
    </div>
</div>

<script>
    (() => {
        const list = document.getElementById("notif-list");
        const items = Array.from(document.querySelectorAll("#notif-list .notif-item"));
        const pills = Array.from(document.querySelectorAll("#notif-filter-bar [data-notif-filter]"));
        const counter = document.getElementById("notif-count");
        const pager = document.getElementById("notif-pager");
        const emptyMsg = document.getElementById("notif-empty");
        const perPage = 10;

        const modal = document.getElementById("notifDetailModal");
        const mTitle = document.getElementById("ndmTitle");
        const mDate = document.getElementById("ndmDate");
        const mMsg = document.getElementById("ndmMsg");
        const mLink = document.getElementById("ndmLink");
        const mClose = document.getElementById("ndmClose");

        let mode = "all";
        let page = 1;

        function render() {
            const matched = items.filter((el) => mode === "all" || el.dataset.read === "0");
            const totalPages = Math.max(1, Math.ceil(matched.length / perPage));
            if (page > totalPages) page = totalPages;

            const start = (page - 1) * perPage;
            const end = start + perPage;

            items.forEach((el) => (el.style.display = "none"));
            matched.slice(start, end).forEach((el) => (el.style.display = "flex"));

            if (emptyMsg && items.length > 0) {
                emptyMsg.style.display = matched.length === 0 ? "block" : "none";
            }
            if (counter) {
                const shown = matched.slice(start, end).length;
                counter.textContent = matched.length ?
                    `Menampilkan ${shown} dari ${matched.length} notifikasi` :
                    "0 notifikasi";
            }

            pills.forEach((p) => {
                const act = p.dataset.notifFilter === mode;
                p.classList.toggle("btn-primary", act);
                p.classList.toggle("btn-outline", !act);
            });

            pager.innerHTML = "";
            if (totalPages > 1) {
                for (let i = 1; i <= totalPages; i++) {
                    const btn = document.createElement("button");
                    btn.type = "button";
                    btn.textContent = String(i);
                    btn.className = "btn btn-sm " + (i === page ? "btn-primary" : "btn-outline");
                    btn.addEventListener("click", () => {
                        page = i;
                        render();
                        window.scrollTo({
                            top: 0,
                            behavior: "smooth"
                        });
                    });
                    pager.appendChild(btn);
                }
            }
        }

        function markReadUI(el) {
            el.dataset.read = "1";
            el.classList.remove("unread");
            const badge = el.querySelector(".notif-new-badge");
            if (badge) badge.remove();
            const readForm = el.querySelector('input[name="aksi"][value="read"]')?.closest("form");
            if (readForm) readForm.remove();
        }

        function toggleReadAllBtn() {
            const anyUnread = items.some((el) => el.dataset.read === "0");
            const f = document.getElementById("form-read-all-instant");
            if (f) f.style.display = anyUnread ? "" : "none";
        }

        if (list) {
            list.addEventListener("click", async (e) => {
                if (e.target.closest("[data-notif-actions], form, button, a")) return;
                const item = e.target.closest(".notif-item");
                if (!item) return;

                mTitle.textContent = item.dataset.title || "Notifikasi";
                mDate.textContent = item.dataset.date || "";
                mMsg.textContent = item.dataset.msg || "";
                if (item.dataset.url) {
                    mLink.href = item.dataset.url;
                    mLink.style.display = "inline-flex";
                } else {
                    mLink.style.display = "none";
                }
                modal.classList.add("open");

                if (item.dataset.read === "0") {
                    markReadUI(item);
                    render();
                    try {
                        const body = new URLSearchParams({
                            action: "mark_read",
                            id_notifikasi: item.dataset.id
                        });
                        const res = await fetch("../api/api.php", {
                            method: "POST",
                            credentials: "same-origin",
                            headers: {
                                "Content-Type": "application/x-www-form-urlencoded"
                            },
                            body
                        });
                        if (res.ok) {
                            const d = await res.json();
                            if (typeof d.unread === "number") {
                                document.querySelectorAll('[data-realtime="notifications-unread"]').forEach((el) => {
                                    el.textContent = d.unread;
                                    el.style.display = d.unread > 0 ? "inline-flex" : "none";
                                });
                            }
                        }
                    } catch (_) {}
                }
            });
        }

        pills.forEach((p) => {
            p.addEventListener("click", () => {
                mode = p.dataset.notifFilter || "all";
                page = 1;
                render();
            });
        });

        const closeModal = () => modal.classList.remove("open");
        mClose.addEventListener("click", closeModal);
        modal.addEventListener("click", (e) => {
            if (e.target === modal) closeModal();
        });
        document.addEventListener("keydown", (e) => {
            if (e.key === "Escape") closeModal();
        });

        render();

        const formReadAll = document.getElementById("form-read-all-instant");
        if (formReadAll) {
            formReadAll.addEventListener("submit", async (e) => {
                e.preventDefault();
                // Langsung update UI 0 ms (optimistic)
                items.forEach((el) => markReadUI(el));
                document.querySelectorAll('[data-realtime="notifications-unread"]').forEach((el) => {
                    el.textContent = "0";
                    el.style.display = "none";
                });
                render();
                // Kirim 1 query ringan di background (tanpa reload 200 notif)
                try {
                    await fetch("../api/api.php", {
                        method: "POST",
                        credentials: "same-origin",
                        headers: {
                            "Content-Type": "application/x-www-form-urlencoded"
                        },
                        body: new URLSearchParams({
                            action: "mark_all_read"
                        })
                    });
                } catch (_) {}
            });
        }

        const btnDelAll = document.getElementById("btn-delete-all-notif");
        if (btnDelAll) {
            btnDelAll.addEventListener("click", async () => {
                if (!items.length) return;
                if (!confirm("Hapus semua notifikasi? Tindakan ini tidak bisa dibatalkan.")) return;
                items.forEach((el) => el.remove());
                items.length = 0;
                btnDelAll.style.display = "none";
                if (formReadAll) formReadAll.style.display = "none";
                document.querySelectorAll('[data-realtime="notifications-unread"]').forEach((el) => {
                    el.textContent = "0";
                    el.style.display = "none";
                });
                const markAllDd = document.getElementById("notif-mark-all-btn");
                if (markAllDd) markAllDd.style.display = "none";
                list.innerHTML = '<p class="text-muted" style="text-align:center; padding:2rem 0; margin:0;">Belum ada notifikasi.</p>';
                render();
                try {
                    await fetch("../api/api.php", {
                        method: "POST",
                        credentials: "same-origin",
                        headers: {
                            "Content-Type": "application/x-www-form-urlencoded"
                        },
                        body: new URLSearchParams({
                            action: "delete_all"
                        })
                    });
                } catch (_) {}
            });
        }
    })();
</script>
<?php require_once __DIR__ . '/../components/footer.php'; ?>