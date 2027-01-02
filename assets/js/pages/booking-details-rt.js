(() => {
    let lastSig = null;
    document.addEventListener('peers:realtime', (ev) => {
        if (window.__snapOpen) return;
        const sig = ev.detail?.payments_sig;
        if (typeof sig !== 'string') return;
        if (lastSig === null) {
            lastSig = sig;
            return;
        }
        if (sig !== lastSig) {
            lastSig = sig;
            location.reload();
        }
    });
})();
