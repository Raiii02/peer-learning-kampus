(function() {
    var preloader = document.getElementById('preloader');
    if (!preloader) return;

    function hide() {
        preloader.classList.add('hide');
    }

    function show() {
        preloader.classList.remove('hide');
    }

    if (document.readyState !== 'loading') {
        hide();
    } else {
        document.addEventListener('DOMContentLoaded', hide);
    }
    setTimeout(hide, 700);
    window.addEventListener('pageshow', function(e) {
        if (e.persisted) hide();
    });

    document.addEventListener('click', function(e) {
        if (e.defaultPrevented) return;
        var a = e.target.closest('a[href]');
        if (!a || a.closest('.admin-filter-pills')) return;
        var href = a.getAttribute('href') || '';
        if (a.target === '_blank' || a.hasAttribute('download') ||
            href.startsWith('#') || href.startsWith('javascript:') ||
            e.ctrlKey || e.metaKey || e.shiftKey) return;
        try {
            var url = new URL(a.href, window.location.href);
            if (url.origin === window.location.origin && url.href !== window.location.href) {
                show();
            }
        } catch (_) {}
    });

    document.addEventListener('submit', function(e) {
        if (!e.defaultPrevented) show();
    });
})();
