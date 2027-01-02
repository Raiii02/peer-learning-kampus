(() => {
    const modal = document.getElementById("wdRejectModal");
    const desc = document.getElementById("wdRejectDesc");
    const btnCancel = document.getElementById("wdRejectCancel");
    const btnConfirm = document.getElementById("wdRejectConfirm");
    let pendingForm = null;
    let pendingSubmitter = null;

    const closeModal = () => {
        modal.classList.remove("open");
        pendingForm = null;
        pendingSubmitter = null;
    };

    // Tangkap submit di capture phase supaya jalan sebelum handler AJAX realtime.js
    document.addEventListener("submit", (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.classList.contains("js-wd-reject-form")) return;
        if (form.dataset.confirmed === "1") {
            delete form.dataset.confirmed;
            return;
        }
        e.preventDefault();
        e.stopPropagation();

        pendingForm = form;
        pendingSubmitter = e.submitter || form.querySelector('button[name="aksi"][value="tolak"]');
        const tutor = form.dataset.tutor || "tutor";
        const jumlah = form.dataset.jumlah || "";
        desc.innerHTML = `Penarikan sebesar <strong>${jumlah}</strong> untuk <strong>${tutor}</strong> akan ditolak dan saldo otomatis dikembalikan ke wallet tutor.`;
        modal.classList.add("open");
        btnConfirm.focus();
    }, true);

    btnCancel.addEventListener("click", closeModal);
    modal.addEventListener("click", (e) => {
        if (e.target === modal) closeModal();
    });
    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && modal.classList.contains("open")) closeModal();
    });

    btnConfirm.addEventListener("click", () => {
        if (!pendingForm) return;
        const form = pendingForm;
        const submitter = pendingSubmitter;
        closeModal();
        form.dataset.confirmed = "1";
        if (submitter && typeof form.requestSubmit === "function") {
            form.requestSubmit(submitter);
        } else {
            form.submit();
        }
    });
})();

(() => {
    let lastSig = null;
    let refreshing = false;

    document.addEventListener("peers:realtime", async (e) => {
        const admin = e.detail?.admin;
        if (!admin) return;

        // Pakai withdrawals_sig kalau ada, fallback ke jumlah pending_withdrawals
        const sig = (typeof admin.withdrawals_sig === "string" && admin.withdrawals_sig !== "") ?
            admin.withdrawals_sig :
            "pending:" + String(admin.pending_withdrawals ?? 0);

        if (lastSig === null) {
            lastSig = sig;
            return;
        }
        if (sig === lastSig || refreshing) return;

        // Jangan timpa saat admin lagi ngetik di form aksi / buka Tolak pengajuan
        const active = document.activeElement;
        if (active && active.closest("form") && ["INPUT", "TEXTAREA", "SELECT"].includes(active.tagName)) return;
        if (document.querySelector("details.wd-reject[open]")) return;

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
                lastSig = sig; // Baru update sig SETELAH tabel sukses berubah
            }
        } catch (_) {} finally {
            refreshing = false;
        }
    });
})();
