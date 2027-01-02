function togglePw(id, btn) {
    var inp = document.getElementById(id);
    var icon = btn.querySelector('i');
    if (!inp) return;
    if (inp.type === 'password') {
        inp.type = 'text';
        if (icon) icon.className = 'bi bi-eye-slash';
    } else {
        inp.type = 'password';
        if (icon) icon.className = 'bi bi-eye';
    }
}
