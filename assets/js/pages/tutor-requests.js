(() => {
    const cards = Array.from(document.querySelectorAll('#trList .ts-slot-card'));
    const pills = Array.from(document.querySelectorAll('.tr-pill'));
    const searchEl = document.getElementById('trSearch');
    const countEl = document.getElementById('trCount');
    const emptyEl = document.getElementById('trEmpty');
    const pagerEl = document.getElementById('trPager');
    const pagerInfo = document.getElementById('trPagerInfo');
    const prevBtn = document.getElementById('trPrev');
    const nextBtn = document.getElementById('trNext');

    const PER_PAGE = 5;
    let activeTab = 'aktif';
    let page = 1;

    function render() {
        const q = (searchEl?.value || '').trim().toLowerCase();
        const matched = cards.filter(c => {
            const okTab = c.dataset.tab === activeTab;
            const okSearch = !q || (c.dataset.search || '').includes(q);
            return okTab && okSearch;
        });

        const totalPages = Math.max(1, Math.ceil(matched.length / PER_PAGE));
        if (page > totalPages) page = totalPages;

        cards.forEach(c => c.style.display = 'none');
        const start = (page - 1) * PER_PAGE;
        matched.slice(start, start + PER_PAGE).forEach(c => c.style.display = '');

        if (countEl) countEl.textContent = `${matched.length} permintaan`;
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
            activeTab = btn.dataset.filter || 'aktif';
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
