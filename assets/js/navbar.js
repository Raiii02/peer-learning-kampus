document.addEventListener('click', function(e) {
    document.querySelectorAll('.navbar details[open]').forEach(function(d) {
        if (!d.contains(e.target)) d.removeAttribute('open');
    });
    const bell = document.getElementById('notif-bell-btn');
    const notif = document.getElementById('notif-dropdown-menu');
    if (bell && notif && !bell.contains(e.target) && !notif.contains(e.target)) {
        notif.style.display = 'none';
    }
}, true);

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.navbar details[open]').forEach(function(d) {
            d.removeAttribute('open');
        });
    }
});
