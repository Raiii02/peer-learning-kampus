(() => {
    const table = document.getElementById('rev-table');
    if (!table) return;
    const rows = Array.from(table.querySelectorAll('tbody tr'));
    const pills = Array.from(document.querySelectorAll('[data-rev-rating]'));
    const search = document.getElementById('rev-search');
    const count = document.getElementById('rev-count');
    const empty = document.getElementById('rev-empty');
    const pager = document.getElementById('rev-pager');
    const PER_PAGE = 10;

    let rating = '';
    let page = 1;

    function render() {
        const q = search ? search.value.trim().toLowerCase() : '';
        const matched = rows.filter((r) => {
            const okR = !rating || r.dataset.rating === rating;
            const okQ = !q || r.textContent.toLowerCase().includes(q);
            return okR && okQ;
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
        table.style.display = matched.length ? '' : 'none';
        if (empty) empty.hidden = matched.length > 0;

        if (count) {
            count.textContent = matched.length ?
                `Menampilkan ${slice.length} dari ${matched.length} ulasan` :
                'Menampilkan 0 dari 0 ulasan';
        }

        pills.forEach((p) => {
            const active = p.dataset.revRating === rating;
            p.className = 'btn btn-sm ' + (active ? 'btn-primary' : 'btn-outline');
        });

        pager.innerHTML = '';
        if (totalPages > 1) {
            for (let i = 1; i <= totalPages; i++) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.textContent = String(i);
                btn.className = 'btn btn-sm ' + (i === page ? 'btn-primary' : 'btn-outline');
                btn.addEventListener('click', () => {
                    page = i;
                    render();
                    window.scrollTo({
                        top: 0,
                        behavior: 'smooth'
                    });
                });
                pager.appendChild(btn);
            }
        }
    }

    pills.forEach((p) => {
        p.addEventListener('click', () => {
            rating = p.dataset.revRating || '';
            page = 1;
            render();
        });
    });
    if (search) {
        search.addEventListener('input', () => {
            page = 1;
            render();
        });
    }

    render();
})();
