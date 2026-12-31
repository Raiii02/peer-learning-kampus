document.addEventListener('DOMContentLoaded', function () {
    /* ---------- AOS INIT ---------- */
    if (typeof AOS !== 'undefined') {
        AOS.init({
            duration: 800,
            easing: 'ease-out-cubic',
            once: true,
            offset: 80
        });
    }

    /* ---------- PRELOADER ---------- */
    var preloader = document.getElementById('preloader');
    function hidePreloader() {
        if (preloader) preloader.classList.add('hide');
    }
    if (preloader) {
        window.addEventListener('load', function () {
            setTimeout(hidePreloader, 400);
        });
        setTimeout(hidePreloader, 2500);
    }

    /* ---------- SCROLL TO TOP + PROGRESS RING ---------- */
    var scrollTopBtn = document.getElementById('scrollTop');
    var progressCircle = scrollTopBtn ? scrollTopBtn.querySelector('.progress') : null;
    var radius = 23;
    var circumference = 2 * Math.PI * radius;

    if (scrollTopBtn && progressCircle) {
        progressCircle.style.strokeDasharray = circumference;
        progressCircle.style.strokeDashoffset = circumference;

        function scrollToTopHandler() {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        scrollTopBtn.addEventListener('click', scrollToTopHandler);
        scrollTopBtn.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                scrollToTopHandler();
            }
        });
    }

    function updateScrollProgress() {
        if (!scrollTopBtn || !progressCircle) return;
        var scrollTop = window.scrollY;
        var docHeight = document.documentElement.scrollHeight - window.innerHeight;
        var pct = docHeight > 0 ? scrollTop / docHeight : 0;
        progressCircle.style.strokeDashoffset = circumference - pct * circumference;
        if (scrollTop > 400) scrollTopBtn.classList.add('show');
        else scrollTopBtn.classList.remove('show');
    }

    /* ---------- NAVBAR SCROLL STATE ---------- */
    var nav = document.getElementById('mainNav');
    function onScroll() {
        if (nav) {
            if (window.scrollY > 40) nav.classList.add('scrolled');
            else nav.classList.remove('scrolled');
        }
        updateScrollProgress();
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    /* Collapse mobile menu after clicking a link */
    document.querySelectorAll('#navMenu .nav-link').forEach(function (link) {
        link.addEventListener('click', function () {
            var collapseEl = document.getElementById('navMenu');
            if (!collapseEl || typeof bootstrap === 'undefined') return;
            var bsCollapse = bootstrap.Collapse.getInstance(collapseEl);
            if (bsCollapse) bsCollapse.hide();
        });
    });
});