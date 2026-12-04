// Installed-app viewport policy and geometry. Run before React renders.
// Normal browser mode keeps its native viewport and accessible zoom.
(() => {
  const mode = window.matchMedia('(display-mode: standalone)');
  const rotation = window.matchMedia('(orientation: landscape)');
  const meta = document.querySelector('meta[name="viewport"]');
  if (!meta) return;
  const root = document.documentElement;
  const base = 'width=device-width, initial-scale=1.0';
  const appleMobile = /iPhone|iPad|iPod/i.test(navigator.userAgent) ||
    (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  let frame = 0;
  let settle = [];
  const standalone = () => mode.matches || navigator.standalone === true;
  function set(name, value) {
    if (root.style.getPropertyValue(name) !== value) root.style.setProperty(name, value);
  }
  function sync() {
    const installed = standalone();
    // iOS standalone cover mode can expose inconsistent viewport geometry
    // after rotation. Prefer native safe-area containment instead of measuring
    // and translating a full-bleed web view. Keep browser and Android policy.
    const nativeSafeArea = installed && appleMobile;
    const fit = nativeSafeArea ? 'contain' : 'cover';
    const content = base + ', viewport-fit=' + fit + (installed
      ? ', minimum-scale=1.0, maximum-scale=1.0, user-scalable=no'
      : '');
    if (meta.content !== content) meta.content = content;
    root.toggleAttribute('data-standalone-pwa', installed);
    root.toggleAttribute('data-ios-pwa-native-viewport', nativeSafeArea);
    if (!installed || nativeSafeArea) {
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
    // Never translate the document by pageTop/offsetTop: these values can
    // temporarily refer to the previous rotation or keyboard pan. A translated
    // root inside an overflow-hidden body clips the navigation at the bottom.
    // The document origin stays at zero; the viewport can only shrink its height.
    const limits = [window.innerHeight, root.clientHeight];
    if (usable) limits.push(vv.height);
    const heights = limits.filter(value => Number.isFinite(value) && value > 0);
    if (heights.length) set('--pwa-visible-height', Math.floor(Math.min(...heights)) + 'px');
    root.style.removeProperty('--pwa-visible-top');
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
