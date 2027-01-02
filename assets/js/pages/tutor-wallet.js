(() => {
    let lastSig = null;
    let refreshing = false;

    document.addEventListener("peers:realtime", async (e) => {
        const sig = e.detail?.withdrawals_sig;
        const bal = e.detail?.balance?.amount;
        const key = (typeof sig === "string" ? sig : "") + "|bal:" + String(bal ?? "");

        if (lastSig === null) {
            lastSig = key;
            return;
        }
        if (key === lastSig || refreshing) return;

        // Jangan timpa saat tutor lagi ngetik di form Ajukan Penarikan
        const active = document.activeElement;
        if (active && active.closest("form") && ["INPUT", "TEXTAREA", "SELECT"].includes(active.tagName)) return;

        refreshing = true;
        try {
            const url = window.location.pathname + window.location.search + (window.location.search ? "&" : "?") + "_rt=" + Date.now();
            const res = await fetch(url, {
                credentials: "same-origin",
                cache: "no-store"
            });
            if (!res.ok) return;
            const doc = new DOMParser().parseFromString(await res.text(), "text/html");
            const newMain = doc.querySelector(".dashboard-main");
            const curMain = document.querySelector(".dashboard-main");
            if (newMain && curMain) {
                curMain.innerHTML = newMain.innerHTML;
                lastSig = key;
                if (typeof initAdminClientFilters === "function") initAdminClientFilters();
                if (typeof initClientPaginatedTables === "function") initClientPaginatedTables();
            }
        } catch (_) {} finally {
            refreshing = false;
        }
    });
})();
