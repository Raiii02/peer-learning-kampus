(() => {
    const items = Array.from(document.querySelectorAll('#tp-ulasan-list .tp-ulasan-item'));
    const pager = document.getElementById('tp-ulasan-pager');
    const PER_PAGE = 5;
    let page = 1;

    function render() {
        const totalPages = Math.max(1, Math.ceil(items.length / PER_PAGE));
        if (page > totalPages) page = totalPages;
        const start = (page - 1) * PER_PAGE;
        items.forEach((el, i) => {
            el.style.display = (i >= start && i < start + PER_PAGE) ? '' : 'none';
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
                });
                pager.appendChild(btn);
            }
        }
    }

    render();
})();
