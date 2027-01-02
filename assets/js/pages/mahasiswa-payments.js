(() => {
    const table = document.getElementById('pay-table');
    const modal = document.getElementById('receiptModal');
    const closeBtn = document.getElementById('rc-close');

    // Filter + Search + Pagination 0 ms
    if (table) {
        const rows = Array.from(table.querySelectorAll('tbody tr'));
        const pills = Array.from(document.querySelectorAll('[data-pay-status]'));
        const search = document.getElementById('pay-search');
        const count = document.getElementById('pay-count');
        const empty = document.getElementById('pay-empty');
        const pager = document.getElementById('pay-pager');
        const PER_PAGE = 10;

        let status = new URLSearchParams(window.location.search).get('status') || '';
        let page = 1;

        function render() {
            const raw = search ? search.value.trim() : '';
            const q = raw.toLowerCase();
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
            table.style.display = matched.length ? '' : 'none';
            if (empty) empty.hidden = matched.length > 0;

            if (count) {
                count.textContent = matched.length ?
                    `Menampilkan ${slice.length} dari ${matched.length} transaksi` :
                    'Menampilkan 0 dari 0 transaksi';
            }

            pills.forEach((p) => {
                const active = p.dataset.payStatus === status;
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
                status = p.dataset.payStatus || '';
                page = 1;
                const url = new URL(window.location.href);
                if (status) url.searchParams.set('status', status);
                else url.searchParams.delete('status');
                history.replaceState({}, '', url.toString());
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
    }

    // Modal Struk Pembayaran (event delegation agar tetap jalan di halaman 2+)
    function closeReceipt() {
        if (modal) modal.classList.remove('is-open');
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-open-receipt');
        if (!btn || !modal) return;
        try {
            const d = JSON.parse(btn.dataset.receipt || '{}');
            document.getElementById('rc-order').textContent = d.order_id || '-';
            document.getElementById('rc-mk').textContent = d.mk || '-';
            document.getElementById('rc-topik').textContent = d.topik || '-';
            document.getElementById('rc-tutor').textContent = d.tutor || '-';
            document.getElementById('rc-jadwal').textContent = d.jadwal || '-';
            document.getElementById('rc-metode').textContent = d.metode || '-';
            document.getElementById('rc-waktu').textContent = d.waktu_bayar || '-';
            document.getElementById('rc-jumlah').textContent = d.jumlah || 'Rp0';
            document.getElementById('rc-status').textContent = d.status || 'Lunas';
            modal.classList.add('is-open');
        } catch (_) {}
    });

    if (closeBtn) closeBtn.addEventListener('click', closeReceipt);
    if (modal) {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeReceipt();
        });
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeReceipt();
    });

    // Real-time auto-refresh saat status pembayaran berubah (webhook Midtrans / batal sesi)
    let lastPaySig = null;
    document.addEventListener('peers:realtime', (ev) => {
        const sig = ev.detail?.payments_sig;
        if (typeof sig !== 'string') return;
        if (lastPaySig === null) {
            lastPaySig = sig;
            return;
        }
        if (sig !== lastPaySig) {
            lastPaySig = sig;
            if (modal && modal.classList.contains('is-open')) return;
            location.reload();
        }
    });
})();
