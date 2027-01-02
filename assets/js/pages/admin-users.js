(() => {
    const table = document.getElementById("tbl-admin-users");
    if (!table) return;
    const tbody = table.querySelector("tbody");
    const rows = Array.from(tbody.querySelectorAll("tr"));
    const pills = Array.from(document.querySelectorAll("#users-filter-bar [data-role-filter]"));
    const searchInput = document.getElementById("users-search");
    const counter = document.getElementById("users-count");
    const pager = document.getElementById("users-pager");
    const perPage = 10;

    const emptyRow = document.createElement("tr");
    emptyRow.style.display = "none";
    emptyRow.innerHTML = `<td colspan="7" style="padding:2.5rem 1rem;text-align:center;">
    <div style="font-size:1.75rem;margin-bottom:0.35rem;">🔍</div>
    <strong style="color:#0f172a;">User tidak ditemukan</strong>
    <div class="rt-empty-msg text-muted" style="font-size:0.85rem;margin-top:0.2rem;"></div>
</td>`;
    tbody.appendChild(emptyRow);

    let activeRole = new URLSearchParams(window.location.search).get("role") || "";
    let page = 1;

    function render() {
        const raw = searchInput.value.trim();
        const q = raw.toLowerCase();

        const matched = rows.filter((r) => {
            const matchRole = !activeRole ||
                (activeRole === "Tutor" ? r.dataset.tutor === "1" : r.dataset.role === activeRole);
            const matchQuery = !q || r.textContent.toLowerCase().includes(q);
            return matchRole && matchQuery;
        });

        const totalPages = Math.max(1, Math.ceil(matched.length / perPage));
        if (page > totalPages) page = totalPages;

        const start = (page - 1) * perPage;
        const end = start + perPage;

        rows.forEach((r) => (r.style.display = "none"));
        matched.slice(start, end).forEach((r, idx) => {
            r.style.display = "";
            const noCell = r.querySelector("[data-no]");
            if (noCell) noCell.textContent = String(start + idx + 1);
        });

        emptyRow.style.display = matched.length === 0 ? "" : "none";
        if (matched.length === 0) {
            emptyRow.querySelector(".rt-empty-msg").textContent = raw ?
                `Tidak ada user yang cocok dengan "${raw}".` :
                `Belum ada user pada kategori "${activeRole}".`;
        }

        const shown = matched.slice(start, end).length;
        counter.textContent = matched.length ?
            `Menampilkan ${shown} dari ${matched.length} data` :
            "Menampilkan 0 dari 0 data";

        pills.forEach((p) => {
            const isAct = p.dataset.roleFilter === activeRole;
            p.classList.toggle("btn-primary", isAct);
            p.classList.toggle("btn-outline", !isAct);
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
                });
                pager.appendChild(btn);
            }
        }
    }

    pills.forEach((p) => {
        p.addEventListener("click", () => {
            activeRole = p.dataset.roleFilter || "";
            page = 1;
            const url = new URL(window.location.href);
            if (activeRole) url.searchParams.set("role", activeRole);
            else url.searchParams.delete("role");
            history.replaceState({}, "", url.toString());
            render();
        });
    });

    searchInput.addEventListener("input", () => {
        page = 1;
        render();
    });

    render();
})();
