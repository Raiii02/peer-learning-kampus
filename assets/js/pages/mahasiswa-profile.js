(() => {
    const input = document.getElementById('fotoProfilInput');
    const img = document.getElementById('avatarPreviewImg');
    const init = document.getElementById('avatarPreviewInit');
    const errEl = document.getElementById('fotoProfilErr');
    if (!input || !img) return;

    input.addEventListener('change', function() {
        const file = this.files && this.files[0];
        if (errEl) {
            errEl.hidden = true;
            errEl.textContent = '';
        }
        if (!file) return;

        if (file.size > 2 * 1024 * 1024) {
            this.value = '';
            if (errEl) {
                errEl.textContent = 'Ukuran foto maksimal 2 MB. Pilih file yang lebih kecil.';
                errEl.hidden = false;
            }
            return;
        }

        const reader = new FileReader();
        reader.onload = function(ev) {
            img.src = ev.target.result;
            img.style.display = 'block';
            if (init) init.style.display = 'none';
        };
        reader.readAsDataURL(file);
    });
})();
