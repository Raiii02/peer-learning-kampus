(() => {
    const form = document.getElementById('filter');
    const kartu = Array.from(document.querySelectorAll('.kartu'));
    const nav = document.getElementById('halaman');
    const counter = document.getElementById('tutor-count');
    const kosong = document.getElementById('kosong');
    const perHalaman = 8;
    let halaman = 1;

    function tampilkan() {
        const f = form.elements;
        const nama = f.q.value.trim().toLowerCase();
        const kode = f.module.value.trim().toLowerCase();
        const mk = f.id_mk.selectedIndex > 0 ? f.id_mk.selectedOptions[0].dataset.kode : '';
        const prodi = f.prodi.value;
        const rating = Number(f.rating.value) || 0;

        const cocok = kartu.filter((k) => {
            const d = k.dataset;
            return d.nama.includes(nama) &&
                d.mk.toLowerCase().includes(kode) &&
                (!mk || d.mk === mk) &&
                (!prodi || d.prodi === prodi) &&
                Number(d.rating) >= rating;
        });

        const total = Math.max(1, Math.ceil(cocok.length / perHalaman));
        if (halaman > total) halaman = total;

        const awal = (halaman - 1) * perHalaman;
        const slice = cocok.slice(awal, awal + perHalaman);

        kartu.forEach((k) => {
            k.hidden = true;
        });
        slice.forEach((k) => {
            k.hidden = false;
        });

        kosong.hidden = cocok.length > 0;
        if (counter) {
            counter.textContent = cocok.length ?
                `Menampilkan ${slice.length} dari ${cocok.length} tutor` :
                'Menampilkan 0 dari 0 tutor';
        }

        nav.innerHTML = '';
        if (total > 1) {
            for (let i = 1; i <= total; i++) {
                const tombol = document.createElement('button');
                tombol.type = 'button';
                tombol.textContent = String(i);
                tombol.className = 'btn btn-sm ' + (i === halaman ? 'btn-primary' : 'btn-outline');
                tombol.addEventListener('click', () => {
                    halaman = i;
                    tampilkan();
                    window.scrollTo({
                        top: 0,
                        behavior: 'smooth'
                    });
                });
                nav.appendChild(tombol);
            }
        }
    }

    function saring() {
        halaman = 1;
        tampilkan();
    }

    form.addEventListener('input', saring);
    form.addEventListener('change', saring);
    form.addEventListener('submit', (e) => e.preventDefault());
    form.addEventListener('reset', () => setTimeout(saring, 0));
    tampilkan();
})();
