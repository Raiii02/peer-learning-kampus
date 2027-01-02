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
    const markAllDd = document.getElementById("notif-mark-all-btn");
    if (markAllDd)
      markAllDd.style.display = unread > 0 ? "inline-block" : "none";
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

  // AJAX: Semua form POST di dalam .dashboard-main tanpa refresh
  document.addEventListener("submit", async (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (e.defaultPrevented) return;
    if (form.method.toUpperCase() !== "POST") return;
    if (!form.closest(".dashboard-main")) return;
    if (form.enctype === "multipart/form-data") return;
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

      if (res.redirected && res.url) {
        const target = new URL(res.url, window.location.href);
        if (
          target.pathname !== window.location.pathname ||
          target.searchParams.has("pay")
        ) {
          window.location.href = target.toString();
          return;
        }
      }

      const html = await res.text();
      const doc = new DOMParser().parseFromString(html, "text/html");
      const newMain = doc.querySelector(".dashboard-main");

      if (newMain) {
        currentMain.innerHTML = newMain.innerHTML;
        initInstantTableFilters();
        initAdminClientFilters();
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

  function initInstantTableFilters() {
    document
      .querySelectorAll(".dashboard-main table.table")
      .forEach((table) => {
        if (table.hasAttribute("data-no-filter")) return;
        const tbody = table.querySelector("tbody");
        if (!tbody || tbody.rows.length < 2) return;
        if (table.dataset.filterAttached === "1") return;
        table.dataset.filterAttached = "1";

        const perPage = Number(table.dataset.perPage) || 10;
        const bar = document.createElement("div");
        bar.style.cssText =
          "display:flex;justify-content:space-between;align-items:center;gap:0.75rem;flex-wrap:wrap;margin:0.85rem 0;";

        const input = document.createElement("input");
        input.type = "search";
        input.className = "form-control";
        input.placeholder = "Cari ...";
        input.style.cssText =
          "max-width:260px;padding:0.45rem 0.9rem !important;font-size:0.85rem;";

        const counter = document.createElement("small");
        counter.className = "text-muted";
        const dataRows = Array.from(tbody.rows);
        const colCount =
          table.querySelectorAll("thead th").length ||
          (dataRows[0]?.cells.length ?? 1);

        const emptyRow = document.createElement("tr");
        emptyRow.className = "rt-empty-row";
        emptyRow.style.display = "none";
        emptyRow.innerHTML = `<td colspan="${colCount}" style="padding:2.5rem 1rem;text-align:center;">
          <div style="font-size:1.75rem;margin-bottom:0.35rem;">🔍</div>
          <strong style="color:#0f172a;">Data tidak ditemukan</strong>
          <div class="rt-empty-msg text-muted" style="font-size:0.85rem;margin-top:0.2rem;"></div>
        </td>`;
        tbody.appendChild(emptyRow);

        const pager = document.createElement("div");
        pager.className = "admin-filter-pills";
        pager.style.cssText = "justify-content:center;margin-top:1rem;";
        const cardParent = table.closest(".card") || table.parentNode;
        cardParent.insertAdjacentElement("afterend", pager);

        let page = 1;

        function render() {
          const raw = input.value.trim();
          const q = raw.toLowerCase();
          const matched = dataRows.filter(
            (row) => !q || row.textContent.toLowerCase().includes(q),
          );
          const totalPages = Math.max(1, Math.ceil(matched.length / perPage));
          if (page > totalPages) page = totalPages;

          const start = (page - 1) * perPage;
          const end = start + perPage;

          dataRows.forEach((row) => (row.style.display = "none"));
          matched.slice(start, end).forEach((row) => (row.style.display = ""));

          emptyRow.style.display = matched.length === 0 ? "" : "none";
          if (matched.length === 0) {
            emptyRow.querySelector(".rt-empty-msg").textContent =
              `Tidak ada data yang cocok dengan "${raw}". Coba kata kunci lain.`;
          }

          const shown = matched.slice(start, end).length;
          counter.textContent = matched.length
            ? `Menampilkan ${shown} dari ${matched.length} data`
            : "Menampilkan 0 dari 0 data";

          pager.innerHTML = "";
          if (totalPages > 1) {
            for (let i = 1; i <= totalPages; i++) {
              const btn = document.createElement("button");
              btn.type = "button";
              btn.textContent = String(i);
              btn.className =
                "btn btn-sm " + (i === page ? "btn-primary" : "btn-outline");
              btn.addEventListener("click", () => {
                page = i;
                render();
              });
              pager.appendChild(btn);
            }
          }
        }

        input.addEventListener("input", () => {
          page = 1;
          render();
        });

        bar.append(input, counter);
        table.parentNode.insertBefore(bar, table);
        render();
      });
  }

  // Client-side filter + pagination 0ms untuk tabel admin dengan data-client-filter
  function initAdminClientFilters() {
    document.querySelectorAll("[data-client-filter]").forEach((bar) => {
      if (bar.dataset.cfAttached === "1") return;
      const targetSel = bar.dataset.clientFilter;
      const table = document.querySelector(targetSel);
      if (!table) return;
      const tbody = table.querySelector("tbody");
      if (!tbody) return;
      bar.dataset.cfAttached = "1";

      const perPage = Number(table.dataset.perPage) || 10;
      const pills = Array.from(bar.querySelectorAll("[data-status]"));
      const searchInput = bar.querySelector("[data-cf-search]");
      const counter = bar.querySelector("[data-cf-count]");
      const dataRows = Array.from(tbody.querySelectorAll("tr[data-s]"));
      const colCount = table.querySelectorAll("thead th").length || 1;

      let emptyRow = tbody.querySelector(".rt-empty-row");
      if (!emptyRow) {
        emptyRow = document.createElement("tr");
        emptyRow.className = "rt-empty-row";
        emptyRow.style.display = "none";
        emptyRow.innerHTML = `<td colspan="${colCount}" style="padding:2.5rem 1rem;text-align:center;">
          <div style="font-size:1.75rem;margin-bottom:0.35rem;">🔍</div>
          <strong style="color:#0f172a;">Data tidak ditemukan</strong>
          <div class="rt-empty-msg text-muted" style="font-size:0.85rem;margin-top:0.2rem;"></div>
        </td>`;
        tbody.appendChild(emptyRow);
      }

      const cardParent = table.closest(".card") || table.parentNode;
      let pager = cardParent.nextElementSibling;
      if (!pager || !pager.classList.contains("cf-auto-pager")) {
        pager = document.createElement("div");
        pager.className = "admin-filter-pills cf-auto-pager";
        pager.style.cssText = "justify-content:center;margin-top:1rem;";
        cardParent.insertAdjacentElement("afterend", pager);
      }

      let activeStatus =
        new URLSearchParams(window.location.search).get("status") || "";
      let page = 1;

      function apply() {
        const raw = searchInput ? searchInput.value.trim() : "";
        const q = raw.toLowerCase();

        const matched = dataRows.filter((row) => {
          const matchStatus = !activeStatus || row.dataset.s === activeStatus;
          const matchQuery = !q || row.textContent.toLowerCase().includes(q);
          return matchStatus && matchQuery;
        });

        const totalPages = Math.max(1, Math.ceil(matched.length / perPage));
        if (page > totalPages) page = totalPages;

        const start = (page - 1) * perPage;
        const end = start + perPage;

        dataRows.forEach((row) => (row.style.display = "none"));
        matched.slice(start, end).forEach((row, idx) => {
          row.style.display = "";
          const noCell = row.querySelector("[data-cf-no]");
          if (noCell) noCell.textContent = String(start + idx + 1);
        });

        emptyRow.style.display = matched.length === 0 ? "" : "none";
        if (matched.length === 0) {
          const msg = emptyRow.querySelector(".rt-empty-msg");
          if (raw) {
            msg.textContent = `Tidak ada data yang cocok dengan "${raw}".`;
          } else if (activeStatus) {
            msg.textContent = `Belum ada data dengan status "${activeStatus}".`;
          } else {
            msg.textContent = "Belum ada data saat ini.";
          }
        }

        if (counter) {
          const shown = matched.slice(start, end).length;
          counter.textContent = matched.length
            ? `Menampilkan ${shown} dari ${matched.length} data`
            : "Menampilkan 0 dari 0 data";
        }

        pills.forEach((p) => {
          const isAct = p.dataset.status === activeStatus;
          p.classList.toggle("btn-primary", isAct);
          p.classList.toggle("btn-outline", !isAct);
        });

        pager.innerHTML = "";
        if (totalPages > 1) {
          for (let i = 1; i <= totalPages; i++) {
            const btn = document.createElement("button");
            btn.type = "button";
            btn.textContent = String(i);
            btn.className =
              "btn btn-sm " + (i === page ? "btn-primary" : "btn-outline");
            btn.addEventListener("click", () => {
              page = i;
              apply();
            });
            pager.appendChild(btn);
          }
        }
      }

      pills.forEach((p) => {
        p.addEventListener("click", () => {
          activeStatus = p.dataset.status || "";
          page = 1;
          const url = new URL(window.location.href);
          if (activeStatus) url.searchParams.set("status", activeStatus);
          else url.searchParams.delete("status");
          history.replaceState({}, "", url.toString());
          apply();
        });
      });

      if (searchInput) {
        searchInput.addEventListener("input", () => {
          page = 1;
          apply();
        });
      }

      apply();
    });
  }

  // Client-side pagination + live search 0ms (tanpa hit server)
  function initClientPaginatedTables() {
    document.querySelectorAll("[data-client-paginate]").forEach((table) => {
      if (table.dataset.cpAttached === "1") return;
      const tbody = table.querySelector("tbody");
      if (!tbody) return;
      table.dataset.cpAttached = "1";

      const perPage = Number(table.dataset.perPage) || 10;
      const searchInput = document.querySelector(table.dataset.cpSearch || "");
      const counter = document.querySelector(table.dataset.cpCount || "");
      const pager = document.querySelector(table.dataset.cpPager || "");
      const allRows = Array.from(tbody.querySelectorAll("tr"));
      const colCount = table.querySelectorAll("thead th").length || 1;

      const emptyRow = document.createElement("tr");
      emptyRow.className = "rt-empty-row";
      emptyRow.style.display = "none";
      emptyRow.innerHTML = `<td colspan="${colCount}" style="padding:2.5rem 1rem;text-align:center;">
        <div style="font-size:1.75rem;margin-bottom:0.35rem;">🔍</div>
        <strong style="color:#0f172a;">Data tidak ditemukan</strong>
        <div class="rt-empty-msg text-muted" style="font-size:0.85rem;margin-top:0.2rem;"></div>
      </td>`;
      tbody.appendChild(emptyRow);

      let page = 1;

      function render() {
        const raw = searchInput ? searchInput.value.trim() : "";
        const q = raw.toLowerCase();
        const matched = allRows.filter(
          (r) => !q || r.textContent.toLowerCase().includes(q),
        );
        const totalPages = Math.max(1, Math.ceil(matched.length / perPage));
        if (page > totalPages) page = totalPages;

        const start = (page - 1) * perPage;
        const end = start + perPage;

        allRows.forEach((r) => (r.style.display = "none"));
        matched.slice(start, end).forEach((r, idx) => {
          r.style.display = "";
          const noCell = r.querySelector("[data-cp-no]");
          if (noCell) noCell.textContent = String(start + idx + 1);
        });

        emptyRow.style.display = matched.length === 0 ? "" : "none";
        if (matched.length === 0) {
          emptyRow.querySelector(".rt-empty-msg").textContent = raw
            ? `Tidak ada hasil untuk "${raw}".`
            : "Belum ada data.";
        }

        if (counter) {
          const shown = matched.slice(start, end).length;
          counter.textContent = matched.length
            ? `Menampilkan ${shown} dari ${matched.length} data (Halaman ${page} / ${totalPages})`
            : "Menampilkan 0 dari 0 data";
        }

        if (pager) {
          pager.innerHTML = "";
          if (totalPages > 1) {
            for (let i = 1; i <= totalPages; i++) {
              const btn = document.createElement("button");
              btn.type = "button";
              btn.textContent = String(i);
              btn.className =
                "btn btn-sm " + (i === page ? "btn-primary" : "btn-outline");
              btn.addEventListener("click", () => {
                page = i;
                render();
              });
              pager.appendChild(btn);
            }
          }
        }
      }

      if (searchInput) {
        searchInput.addEventListener("input", () => {
          page = 1;
          render();
        });
      }

      render();
    });
  }

  // Fallback tanpa refresh untuk link filter admin yang masih pakai <a href> (mis. admin/users.php)
  document.addEventListener("click", async (e) => {
    const link = e.target.closest(".admin-filter-pills a[href]");
    if (!link) return;
    if (e.metaKey || e.ctrlKey || e.shiftKey) return;
    const currentMain = document.querySelector(".dashboard-main");
    if (!currentMain) return;

    e.preventDefault();
    const pillBar = link.closest(".admin-filter-pills");
    if (pillBar) {
      pillBar.querySelectorAll("a").forEach((a) => {
        a.classList.remove("btn-primary");
        a.classList.add("btn-outline");
      });
      link.classList.remove("btn-outline");
      link.classList.add("btn-primary");
    }
    currentMain.style.opacity = "0.55";
    currentMain.style.pointerEvents = "none";

    try {
      const res = await fetch(link.href, {
        credentials: "same-origin",
        cache: "no-store",
      });
      if (!res.ok) {
        window.location.href = link.href;
        return;
      }
      const doc = new DOMParser().parseFromString(
        await res.text(),
        "text/html",
      );
      const newMain = doc.querySelector(".dashboard-main");
      if (!newMain) {
        window.location.href = link.href;
        return;
      }
      currentMain.innerHTML = newMain.innerHTML;
      history.pushState({}, "", link.href);
      initInstantTableFilters();
      initAdminClientFilters();
      initClientPaginatedTables();
      refreshAllRelativeTimes();
    } catch (_) {
      window.location.href = link.href;
    } finally {
      currentMain.style.opacity = "";
      currentMain.style.pointerEvents = "";
    }
  });

  document.addEventListener("visibilitychange", () => {
    if (document.hidden) stopRealtime();
    else startRealtime();
  });

  document.addEventListener("DOMContentLoaded", () => {
    initInstantTableFilters();
    initAdminClientFilters();
    initClientPaginatedTables();
    refreshAllRelativeTimes();
    setInterval(refreshAllRelativeTimes, 30000);
    startRealtime();
  });
})();
