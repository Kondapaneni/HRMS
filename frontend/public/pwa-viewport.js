// Installed-app viewport policy and geometry. Run before React renders.
// Normal browser mode keeps its native viewport and accessible zoom.
(() => {
  const mode = window.matchMedia('(display-mode: standalone)');
  const rotation = window.matchMedia('(orientation: landscape)');
  const meta = document.querySelector('meta[name="viewport"]');
  if (!meta) return;
  const root = document.documentElement;
  const base = 'width=device-width, initial-scale=1.0, viewport-fit=cover';
  let frame = 0;
  let settle = [];
  const standalone = () => mode.matches || navigator.standalone === true;
  function set(name, value) {
    if (root.style.getPropertyValue(name) !== value) root.style.setProperty(name, value);
  }
  function sync() {
    const installed = standalone();
    const content = installed
      ? base + ', minimum-scale=1.0, maximum-scale=1.0, user-scalable=no'
      : base;
    if (meta.content !== content) meta.content = content;
    root.toggleAttribute('data-standalone-pwa', installed);
    if (!installed) {
      root.style.removeProperty('--pwa-visible-height');
      root.style.removeProperty('--pwa-visible-top');
      return;
    }
    const vv = window.visualViewport;
    const width = window.innerWidth;
    // A previous-orientation visual viewport can be reported during rotation.
    // Accept it only when its width agrees with the current layout viewport.
    const usable = vv && Number.isFinite(vv.height) && vv.height > 0
      && Math.abs(vv.scale - 1) < 0.01
      && Math.abs(vv.width - width) <= 2;
    const height = usable ? vv.height : window.innerHeight;
    if (Number.isFinite(height) && height > 0) set('--pwa-visible-height', Math.floor(height) + 'px');
    const active = document.activeElement;
    const editing = active?.matches('input, textarea, select, [contenteditable="true"]');
    // Align the normal-flow root with the visible document origin. Do not
    // chase keyboard-induced panning while the user is editing a field.
    const top = usable && !editing
      ? Math.max(0, Number.isFinite(vv.pageTop) ? vv.pageTop : (window.scrollY + vv.offsetTop))
      : 0;
    set('--pwa-visible-top', Math.floor(top) + 'px');
  }
  function schedule() {
    if (!standalone()) return;
    if (frame) return;
    frame = requestAnimationFrame(() => {
      frame = 0;
      sync();
    });
  }
  function recover() {
    sync();
    settle.forEach(clearTimeout);
    settle = [];
    if (!standalone()) return;
    schedule();
    // iOS may settle its viewport and safe areas after orientationchange,
    // without a corresponding window resize. Recheck a bounded number of times.
    settle = [80, 200, 400, 750].map(delay => setTimeout(schedule, delay));
  }
  sync();
  mode.addEventListener('change', recover);
  rotation.addEventListener('change', recover);
  window.addEventListener('resize', schedule);
  window.addEventListener('orientationchange', recover);
  window.screen.orientation?.addEventListener('change', recover);
  window.addEventListener('pageshow', recover);
  window.addEventListener('focus', recover);
  document.addEventListener('visibilitychange', recover);
  document.addEventListener('focusin', schedule);
  document.addEventListener('focusout', schedule);
  window.visualViewport?.addEventListener('resize', schedule);
  window.visualViewport?.addEventListener('scroll', schedule);
})();
