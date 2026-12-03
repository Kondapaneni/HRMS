// Apply the installed-app viewport before the first React render, including
// public authentication routes. Normal browser mode retains accessible zoom.
(() => {
  const mode = window.matchMedia('(display-mode: standalone)');
  const viewport = document.querySelector('meta[name="viewport"]');
  const base = 'width=device-width, initial-scale=1.0, viewport-fit=cover';
  if (!viewport) return;
  function sync() {
    const standalone = mode.matches || navigator.standalone === true;
    const content = standalone
      ? base + ', minimum-scale=1.0, maximum-scale=1.0, user-scalable=no'
      : base;
    if (viewport.content !== content) viewport.content = content;
    document.documentElement.toggleAttribute('data-standalone-pwa', standalone);
  }
  sync();
  mode.addEventListener('change', sync);
  window.addEventListener('pageshow', sync);
  document.addEventListener('visibilitychange', sync);
})();
