(() => {
    const kartu = Array.from(document.querySelectorAll('.booking-card'));
    const tombol = Array.from(document.querySelectorAll('[data-status]'));
    const cari = document.getElementById('cari');
    const counter = document.getElementById('sesi-count');
    const nav = document.getElementById('halaman');
    const kosong = document.getElementById('kosong');
    const kosongDesc = kosong ? kosong.querySelector('.dash-empty-desc') : null;
    const perHalaman = 6;

    let status = new URLSearchParams(window.location.search).get('status') || '';
    let hal = 1;

    function tampil() {
        const raw = cari.value.trim();
        const kata = raw.toLowerCase();
        const cocok = kartu.filter((k) => {
            const matchStatus = !status || k.dataset.s === status;
            const matchCari = !kata || (k.dataset.cari || '').toLowerCase().includes(kata);
            return matchStatus && matchCari;
        });

        const totalHal = Math.max(1, Math.ceil(cocok.length / perHalaman));
        if (hal > totalHal) hal = totalHal;

        const awal = (hal - 1) * perHalaman;
        const slice = cocok.slice(awal, awal + perHalaman);

        kartu.forEach((k) => {
            k.hidden = true;
        });
        slice.forEach((k) => {
            k.hidden = false;
        });

        kosong.hidden = cocok.length > 0;
        if (cocok.length === 0 && kosongDesc) {
            if (kata) {
                kosongDesc.textContent = 'Tidak ada sesi yang cocok dengan pencarian "' + raw + '". Coba kata kunci lain.';
            } else if (status) {
                kosongDesc.textContent = 'Belum ada sesi dengan status "' + status + '".';
            } else {
                kosongDesc.textContent = 'Kamu belum memiliki sesi tutoring. Yuk cari tutor sesuai mata kuliah yang ingin kamu pelajari.';
            }
        }

        if (counter) {
            counter.textContent = cocok.length ?
                `Menampilkan ${slice.length} dari ${cocok.length} sesi` :
                'Menampilkan 0 dari 0 sesi';
        }

        tombol.forEach((x) => {
            const aktif = x.dataset.status === status;
            x.className = 'btn btn-sm ' + (aktif ? 'btn-primary' : 'btn-outline');
        });

        nav.innerHTML = '';
        if (totalHal > 1) {
            for (let i = 1; i <= totalHal; i++) {
                const b = document.createElement('button');
                b.type = 'button';
                b.textContent = String(i);
                b.className = 'btn btn-sm ' + (i === hal ? 'btn-primary' : 'btn-outline');
                b.addEventListener('click', () => {
                    hal = i;
                    tampil();
                    window.scrollTo({
                        top: 0,
                        behavior: 'smooth'
                    });
                });
                nav.appendChild(b);
            }
        }
    }

    tombol.forEach((t) => {
        t.addEventListener('click', () => {
            status = t.dataset.status || '';
            hal = 1;
            const url = new URL(window.location.href);
            if (status) url.searchParams.set('status', status);
            else url.searchParams.delete('status');
            history.replaceState({}, '', url.toString());
            tampil();
        });
    });

    cari.addEventListener('input', () => {
        hal = 1;
        tampil();
    });

    tampil();
})();
