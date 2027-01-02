(() => {
    const PER_PAGE = 10;

    function renderPager(container, page, totalPages, onPick) {
        if (!container) return;
        container.innerHTML = '';
        if (totalPages <= 1) return;
        for (let i = 1; i <= totalPages; i++) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = String(i);
            btn.className = 'btn btn-sm ' + (i === page ? 'btn-primary' : 'btn-outline');
            btn.addEventListener('click', () => onPick(i));
            container.appendChild(btn);
        }
    }

    // Materi Disetujui (0 ms filter MK + search + pagination)
    const appTable = document.getElementById('approved-table');
    if (appTable) {
        const rows = Array.from(appTable.querySelectorAll('tbody tr'));
        const mkSel = document.getElementById('approved-mk-filter');
        const search = document.getElementById('approved-search');
        const count = document.getElementById('approved-count');
        const empty = document.getElementById('approved-empty');
        const pager = document.getElementById('approved-pager');
        let page = 1;

        function renderApproved() {
            const mk = mkSel ? mkSel.value : '';
            const q = search ? search.value.trim().toLowerCase() : '';
            const matched = rows.filter((r) => {
                const okMk = !mk || r.dataset.mk === mk;
                const okQ = !q || r.textContent.toLowerCase().includes(q);
                return okMk && okQ;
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
            appTable.style.display = matched.length ? '' : 'none';
            if (empty) empty.hidden = matched.length > 0;
            if (count) {
                count.textContent = matched.length ?
                    `Menampilkan ${slice.length} dari ${matched.length} materi` :
                    'Menampilkan 0 dari 0 materi';
            }
            renderPager(pager, page, totalPages, (p) => {
                page = p;
                renderApproved();
            });
        }

        if (mkSel) mkSel.addEventListener('change', () => {
            page = 1;
            renderApproved();
        });
        if (search) search.addEventListener('input', () => {
            page = 1;
            renderApproved();
        });
        renderApproved();
    }

    // Riwayat Materi Saya (0 ms filter status + search + pagination)
    const mineTable = document.getElementById('mine-table');
    if (mineTable) {
        const rows = Array.from(mineTable.querySelectorAll('tbody tr'));
        const pills = Array.from(document.querySelectorAll('[data-mine-status]'));
        const search = document.getElementById('mine-search');
        const count = document.getElementById('mine-count');
        const empty = document.getElementById('mine-empty');
        const pager = document.getElementById('mine-pager');
        let status = '';
        let page = 1;

        function renderMine() {
            const q = search ? search.value.trim().toLowerCase() : '';
            const matched = rows.filter((r) => {
                const okS = !status || r.dataset.status === status;
                const okQ = !q || r.textContent.toLowerCase().includes(q);
                return okS && okQ;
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
            mineTable.style.display = matched.length ? '' : 'none';
            if (empty) empty.hidden = matched.length > 0;
            if (count) {
                count.textContent = matched.length ?
                    `Menampilkan ${slice.length} dari ${matched.length} materi` :
                    'Menampilkan 0 dari 0 materi';
            }
            pills.forEach((p) => {
                const active = p.dataset.mineStatus === status;
                p.className = 'btn btn-sm ' + (active ? 'btn-primary' : 'btn-outline');
            });
            renderPager(pager, page, totalPages, (p) => {
                page = p;
                renderMine();
            });
        }

        pills.forEach((p) => {
            p.addEventListener('click', () => {
                status = p.dataset.mineStatus || '';
                page = 1;
                renderMine();
            });
        });
        if (search) search.addEventListener('input', () => {
            page = 1;
            renderMine();
        });
        renderMine();
    }
})();
