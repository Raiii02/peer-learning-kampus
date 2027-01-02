(() => {
    const msgBox = document.getElementById('pay-msg');

    function showMsg(text, type) {
        if (!msgBox) return;
        msgBox.hidden = false;
        msgBox.className = 'alert alert-' + type;
        msgBox.textContent = text;
        msgBox.scrollIntoView({
            behavior: 'smooth',
            block: 'nearest'
        });
    }

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.js-midtrans-pay');
        if (!btn) return;

        btn.disabled = true;
        const oldText = btn.textContent;
        btn.textContent = '...';
        if (msgBox) msgBox.hidden = true;

        try {
            const res = await fetch('../api/midtrans_token.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    id_sesi: Number(btn.dataset.sesi),
                    csrf_token: btn.dataset.csrf
                })
            });
            const data = await res.json();
            if (!res.ok || !data.ok || !data.snap_token) {
                showMsg(data.error || 'Gagal membuat transaksi Midtrans.', 'danger');
                btn.disabled = false;
                btn.textContent = oldText;
                return;
            }
            if (typeof window.snap === 'undefined') {
                showMsg('Modul pembayaran Midtrans belum siap. Coba refresh halaman.', 'danger');
                btn.disabled = false;
                btn.textContent = oldText;
                return;
            }
            window.snap.pay(data.snap_token, {
                onSuccess: () => {
                    showMsg('Pembayaran berhasil! Memuat ulang status...', 'success');
                    setTimeout(() => location.reload(), 900);
                },
                onPending: () => {
                    showMsg('Menunggu pembayaran diselesaikan.', 'info');
                    setTimeout(() => location.reload(), 900);
                },
                onError: () => {
                    showMsg('Pembayaran gagal diproses. Silakan coba lagi.', 'danger');
                    btn.disabled = false;
                    btn.textContent = oldText;
                },
                onClose: () => {
                    btn.disabled = false;
                    btn.textContent = oldText;
                }
            });
        } catch (_) {
            showMsg('Koneksi ke server gagal. Coba beberapa saat lagi.', 'danger');
            btn.disabled = false;
            btn.textContent = oldText;
        }
    });
})();
