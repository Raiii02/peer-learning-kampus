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
