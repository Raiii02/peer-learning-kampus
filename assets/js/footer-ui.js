(function () {
  var preloader = document.getElementById("preloader");
  if (!preloader) return;

  var showTimer = null;

  function hide() {
    clearTimeout(showTimer);
    preloader.classList.add("hide");
  }

  function showDelayed() {
    clearTimeout(showTimer);
    // Cuma muncul kalau pindah halaman lebih dari 200ms
    showTimer = setTimeout(function () {
      preloader.classList.remove("hide");
    }, 200);
  }

  if (document.readyState !== "loading") {
    hide();
  } else {
    document.addEventListener("DOMContentLoaded", hide);
  }
  setTimeout(hide, 500);

  window.addEventListener("pageshow", hide);
  window.addEventListener("pagehide", function () {
    clearTimeout(showTimer);
  });

  document.addEventListener("click", function (e) {
    if (e.defaultPrevented) return;
    var a = e.target.closest("a[href]");
    if (!a || a.closest(".admin-filter-pills")) return;
    var href = a.getAttribute("href") || "";
    if (
      a.target === "_blank" ||
      a.hasAttribute("download") ||
      href.startsWith("#") ||
      href.startsWith("javascript:") ||
      e.ctrlKey ||
      e.metaKey ||
      e.shiftKey
    )
      return;
    try {
      var url = new URL(a.href, window.location.href);
      if (
        url.origin === window.location.origin &&
        url.href !== window.location.href
      ) {
        showDelayed();
      }
    } catch (_) {}
  });

  document.addEventListener("submit", function (e) {
    if (!e.defaultPrevented) showDelayed();
  });
})();
