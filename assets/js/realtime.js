(() => {
  "use strict";

  const script = document.currentScript;
  const apiUrl =
    script?.dataset.api ||
    (window.BASE_URL || "/peer_learning/") + "api/api.php";
  const inboxUrl =
    script?.dataset.inbox ||
    (window.BASE_URL || "/peer_learning/") + "mahasiswa/notifications.php";
  const INTERVAL = 5000;

  let timer = null;
  let isFetching = false;
  let lastUnread = null;
  let serverOffsetSec = 0; // selisih waktu server vs jam lokal browser

  const escHtml = (str) => {
    const div = document.createElement("div");
    div.textContent = str ?? "";
    return div.innerHTML;
  };

  function parseTimestampSec(dtOrTs) {
    if (typeof dtOrTs === "number" && !isNaN(dtOrTs)) return dtOrTs;
    if (typeof dtOrTs === "string" && /^\d+$/.test(dtOrTs.trim()))
      return Number(dtOrTs.trim());
    if (!dtOrTs) return null;
    // Perlakukan string YYYY-MM-DD HH:MM:SS sebagai WIB (+07:00)
    const iso = String(dtOrTs).trim().replace(" ", "T");
    const hasTz = /[+-]\d{2}:?\d{2}|Z$/i.test(iso);
    const d = new Date(hasTz ? iso : iso + "+07:00");
    return isNaN(d.getTime()) ? null : Math.floor(d.getTime() / 1000);
  }

  function formatRelativeTime(dtOrTs) {
    const ts = parseTimestampSec(dtOrTs);
    if (!ts) return dtOrTs || "";

    const nowSec = Math.floor(Date.now() / 1000) + serverOffsetSec;
    const diff = Math.max(0, nowSec - ts);

    if (diff < 60) return "Baru saja";
    if (diff < 3600) return `${Math.floor(diff / 60)} menit lalu`;
    if (diff < 86400) return `${Math.floor(diff / 3600)} jam lalu`;
    if (diff < 172800) {
      const d = new Date(ts * 1000);
      return (
        "Kemarin, " +
        d.toLocaleTimeString("id-ID", {
          timeZone: "Asia/Jakarta",
          hour: "2-digit",
          minute: "2-digit",
        })
      );
    }
    const d = new Date(ts * 1000);
    return (
      d.toLocaleDateString("id-ID", {
        timeZone: "Asia/Jakarta",
        day: "2-digit",
        month: "short",
        year: "numeric",
      }) +
      ", " +
      d.toLocaleTimeString("id-ID", {
        timeZone: "Asia/Jakarta",
        hour: "2-digit",
        minute: "2-digit",
      })
    );
  }

  function refreshAllRelativeTimes() {
    document.querySelectorAll("[data-ts], [data-time]").forEach((el) => {
      const raw = el.dataset.ts ? Number(el.dataset.ts) : el.dataset.time;
      if (raw) {
        const text = formatRelativeTime(raw);
        if (text && el.textContent !== text) el.textContent = text;
      }
    });
  }

  function setBadge(selector, count) {
    const n = Number(count) || 0;
    document.querySelectorAll(selector).forEach((el) => {
      el.textContent = n;
      el.style.display = n > 0 ? "inline-flex" : "none";
    });
  }

  function showMiniToast(title, msg, type = "info") {
    const border =
      type === "error" ? "#ef4444" : type === "success" ? "#16a34a" : "#0284c7";
    const toast = document.createElement("div");
    toast.style.cssText = [
      "position:fixed",
      "bottom:20px",
      "right:20px",
      "z-index:9999",
      "background:#0f172a",
      "color:#fff",
      "padding:12px 16px",
      "border-radius:14px",
      "max-width:340px",
      "font-size:0.85rem",
      "box-shadow:0 16px 32px rgba(15,23,42,0.28)",
      `border-left:4px solid ${border}`,
      "opacity:0",
      "transition:opacity .25s ease",
    ].join(";");
    toast.innerHTML = `<strong style="display:block;margin-bottom:2px;">${escHtml(title)}</strong><span style="color:#cbd5e1;">${escHtml(msg)}</span>`;
    document.body.appendChild(toast);
    requestAnimationFrame(() => {
      toast.style.opacity = "1";
    });
    setTimeout(() => {
      toast.style.opacity = "0";
      setTimeout(() => toast.remove(), 300);
    }, 3500);
  }

  function renderDropdownNotifications(items) {
    const list = document.getElementById("notif-dropdown-list");
    if (!list) return;

    if (!Array.isArray(items) || items.length === 0) {
      list.innerHTML =
        '<p class="text-muted" style="font-size:0.85rem;text-align:center;margin:0.75rem 0;">Belum ada notifikasi.</p>';
      return;
    }

    list.innerHTML = items
      .map((rn) => {
        const read = Number(rn.sudah_dibaca) === 1;
        const bg = read ? "transparent" : "#f0fdf4";
        const border = read ? "transparent" : "#dcfce7";
        const tsAttr = rn.created_ts
          ? `data-ts="${escHtml(String(rn.created_ts))}"`
          : `data-time="${escHtml(rn.created_at)}"`;
        const rel = formatRelativeTime(rn.created_ts || rn.created_at);
        return `
        <a href="${escHtml(inboxUrl)}" style="padding:0.6rem 0.7rem;border-radius:12px;background:${bg};border:1px solid ${border};text-decoration:none;display:block;">
          <div style="font-weight:700;font-size:0.84rem;color:#0f172a;">${escHtml(rn.judul)}</div>
          <div style="font-size:0.78rem;color:#5b6b7c;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escHtml(rn.pesan)}</div>
          <div ${tsAttr} style="font-size:0.7rem;color:#94a3b8;margin-top:0.2rem;">${escHtml(rel)}</div>
        </a>
      `;
      })
      .join("");
  }

  function updatePage(data) {
    if (typeof data.server_ts === "number") {
      serverOffsetSec = data.server_ts - Math.floor(Date.now() / 1000);
    }

    const unread = Number(data.notifications?.unread ?? 0);

    if (
      lastUnread !== null &&
      unread > lastUnread &&
      data.notifications?.items?.[0]
    ) {
      const newest = data.notifications.items[0];
      showMiniToast(
        newest.judul || "Notifikasi baru",
        newest.pesan || "",
        "info",
      );
    }
    lastUnread = unread;

    setBadge('[data-realtime="notifications-unread"]', unread);
    renderDropdownNotifications(data.notifications?.items ?? []);
    refreshAllRelativeTimes();

    if (data.role === "Admin") {
      setBadge(
        '[data-realtime="admin-pending-tutors"]',
        data.admin?.pending_tutors ?? 0,
      );
      setBadge(
        '[data-realtime="admin-pending-materials"]',
        data.admin?.pending_materials ?? 0,
      );
      setBadge(
        '[data-realtime="admin-pending-withdrawals"]',
        data.admin?.pending_withdrawals ?? 0,
      );
    } else if (data.role === "Mahasiswa") {
      setBadge(
        '[data-realtime="tutor-incoming"]',
        data.tutoring?.incoming ?? 0,
      );
      setBadge('[data-realtime="tutoring-active"]', data.tutoring?.active ?? 0);
    }

    document.dispatchEvent(new CustomEvent("peers:realtime", { detail: data }));
  }

  async function fetchRealtime() {
    if (isFetching || document.hidden) return;
    isFetching = true;
    try {
      const res = await fetch(apiUrl, {
        method: "GET",
        credentials: "same-origin",
        cache: "no-store",
        headers: { Accept: "application/json" },
      });

      if (res.status === 401) {
        stopRealtime();
        window.location.href =
          (window.BASE_URL || "/peer_learning/") + "index.php?timeout=1";
        return;
      }

      if (!res.ok) return;
      const data = await res.json();
      if (data.ok) updatePage(data);
    } catch (_) {
    } finally {
      isFetching = false;
    }
  }

  function startRealtime() {
    if (timer !== null) return;
    fetchRealtime();
    timer = setInterval(fetchRealtime, INTERVAL);
  }

  function stopRealtime() {
    if (timer !== null) {
      clearInterval(timer);
      timer = null;
    }
  }

  // AJAX: Tandai semua notifikasi dibaca tanpa refresh
  document.addEventListener("click", async (e) => {
    const btn = e.target.closest("#notif-mark-all-btn");
    if (!btn) return;
    btn.disabled = true;
    try {
      const body = new URLSearchParams({ action: "mark_all_read" });
      const res = await fetch(apiUrl, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body,
      });
      if (res.ok) {
        lastUnread = 0;
        setBadge('[data-realtime="notifications-unread"]', 0);
        fetchRealtime();
        showMiniToast(
          "Berhasil",
          "Semua notifikasi ditandai sudah dibaca.",
          "success",
        );
      }
    } finally {
      btn.disabled = false;
    }
  });

  document.addEventListener("submit", async (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (e.defaultPrevented) return;
    if (form.method.toUpperCase() !== "POST") return;
    if (!form.closest(".dashboard-main")) return;
    if (form.enctype === "multipart/form-data") return; // Biarkan upload file/foto normal
    if (form.hasAttribute("data-no-ajax")) return;

    const currentMain = document.querySelector(".dashboard-main");
    if (!currentMain) return;

    e.preventDefault();

    const submitter = e.submitter;
    const formData = new FormData(form);
    if (submitter && submitter.name) {
      formData.append(submitter.name, submitter.value);
    }

    const origText = submitter ? submitter.textContent : "";
    if (submitter) {
      submitter.disabled = true;
      submitter.textContent = "Proses...";
    }

    try {
      const actionUrl = form.getAttribute("action") || window.location.href;
      const res = await fetch(actionUrl, {
        method: "POST",
        credentials: "same-origin",
        body: formData,
      });

      const html = await res.text();
      const doc = new DOMParser().parseFromString(html, "text/html");
      const newMain = doc.querySelector(".dashboard-main");

      if (newMain) {
        currentMain.innerHTML = newMain.innerHTML;
        initInstantTableFilters();
        refreshAllRelativeTimes();

        const okAlert = doc.querySelector(".alert-success");
        const errAlert = doc.querySelector(".alert-danger");
        if (okAlert) {
          showMiniToast("Berhasil", okAlert.textContent.trim(), "success");
        } else if (errAlert) {
          showMiniToast("Gagal", errAlert.textContent.trim(), "error");
        } else {
          showMiniToast("Selesai", "Perubahan berhasil disimpan.", "success");
        }

        fetchRealtime();
      } else {
        window.location.reload();
      }
    } catch (_) {
      showMiniToast("Error", "Gagal memproses aksi. Coba lagi.", "error");
      if (submitter) {
        submitter.disabled = false;
        submitter.textContent = origText;
      }
    }
  });

  // Auto live-search & live-filter untuk SEMUA tabel (.table) tanpa refresh
  function initInstantTableFilters() {
    document
      .querySelectorAll(".dashboard-main table.table")
      .forEach((table) => {
        if (table.hasAttribute("data-no-filter")) return;
        const tbody = table.querySelector("tbody");
        if (!tbody || tbody.rows.length < 2) return;
        if (table.dataset.filterAttached === "1") return;
        table.dataset.filterAttached = "1";

        const bar = document.createElement("div");
        bar.style.cssText =
          "display:flex;justify-content:space-between;align-items:center;gap:0.75rem;flex-wrap:wrap;margin:0.85rem 0 0.85rem;";

        const input = document.createElement("input");
        input.type = "search";
        input.className = "form-control";
        input.placeholder = "Cari cepat di tabel...";
        input.style.cssText =
          "max-width:260px;padding:0.45rem 0.9rem !important;font-size:0.85rem;";
        const counter = document.createElement("small");
        counter.className = "text-muted";
        const total = tbody.rows.length;
        counter.textContent = `Menampilkan ${total} dari ${total} data`;

        input.addEventListener("input", () => {
          const q = input.value.trim().toLowerCase();
          let shown = 0;
          Array.from(tbody.rows).forEach((row) => {
            const match = !q || row.textContent.toLowerCase().includes(q);
            row.style.display = match ? "" : "none";
            if (match) shown++;
          });
          counter.textContent = `Menampilkan ${shown} dari ${total} data`;
        });

        bar.append(input, counter);
        table.parentNode.insertBefore(bar, table);
      });
  }

  document.addEventListener("visibilitychange", () => {
    if (document.hidden) stopRealtime();
    else startRealtime();
  });

  document.addEventListener("DOMContentLoaded", () => {
    initInstantTableFilters();
    refreshAllRelativeTimes();
    setInterval(refreshAllRelativeTimes, 30000);
    startRealtime();
  });
})();
