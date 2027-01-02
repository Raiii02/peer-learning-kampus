(() => {
    const cards = Array.from(document.querySelectorAll('#tsList .ts-slot-card'));
    const pills = Array.from(document.querySelectorAll('.ts-pill'));
    const searchEl = document.getElementById('tsSearch');
    const countEl = document.getElementById('tsCount');
    const emptyEl = document.getElementById('tsEmpty');
    const pagerEl = document.getElementById('tsPager');
    const pagerInfo = document.getElementById('tsPagerInfo');
    const prevBtn = document.getElementById('tsPrev');
    const nextBtn = document.getElementById('tsNext');

    const PER_PAGE = 5;
    let activeFilter = 'all';
    let page = 1;

    function render() {
        const q = (searchEl?.value || '').trim().toLowerCase();
        const matched = cards.filter(c => {
            const okStatus = activeFilter === 'all' || c.dataset.status === activeFilter;
            const okSearch = !q || (c.dataset.search || '').includes(q);
            return okStatus && okSearch;
        });

        const totalPages = Math.max(1, Math.ceil(matched.length / PER_PAGE));
        if (page > totalPages) page = totalPages;

        cards.forEach(c => c.style.display = 'none');
        const start = (page - 1) * PER_PAGE;
        matched.slice(start, start + PER_PAGE).forEach(c => c.style.display = '');

        if (countEl) countEl.textContent = `${matched.length} jadwal`;
        if (emptyEl) emptyEl.style.display = matched.length === 0 ? '' : 'none';

        if (pagerEl) {
            pagerEl.style.display = totalPages > 1 ? 'flex' : 'none';
            pagerInfo.textContent = `Halaman ${page} dari ${totalPages}`;
            prevBtn.disabled = page <= 1;
            nextBtn.disabled = page >= totalPages;
        }
    }

    pills.forEach(btn => {
        btn.addEventListener('click', () => {
            activeFilter = btn.dataset.filter || 'all';
            page = 1;
            pills.forEach(p => {
                p.classList.toggle('btn-primary', p === btn);
                p.classList.toggle('btn-outline', p !== btn);
            });
            render();
        });
    });

    searchEl?.addEventListener('input', () => {
        page = 1;
        render();
    });

    prevBtn?.addEventListener('click', () => {
        if (page > 1) {
            page--;
            render();
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        }
    });

    nextBtn?.addEventListener('click', () => {
        page++;
        render();
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    });

    render();
})();
