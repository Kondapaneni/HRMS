import { useLayoutEffect, useRef, useSyncExternalStore } from 'react';

// Same breakpoints as LandscapeOverlay and the desktop-only AdminLayout.
const LANDSCAPE = '(orientation: landscape) and (max-width: 1024px)';
const ADMIN_RESTRICTED = '(max-width: 768px)';
function subscribeMedia(listener) {
  const queries = [window.matchMedia(LANDSCAPE), window.matchMedia(ADMIN_RESTRICTED)];
  queries.forEach(query => query.addEventListener('change', listener));
  window.addEventListener('resize', listener);
  window.addEventListener('orientationchange', listener);
  return () => {
    queries.forEach(query => query.removeEventListener('change', listener));
    window.removeEventListener('resize', listener);
    window.removeEventListener('orientationchange', listener);
  };
}
const employeeBlocked = () => window.matchMedia(LANDSCAPE).matches;
const adminBlocked = () => employeeBlocked() || window.matchMedia(ADMIN_RESTRICTED).matches;
const serverSnapshot = () => false;

export function useChatbotViewport(role, inputRef) {
  const viewportRef = useRef(null);
  const blocked = useSyncExternalStore(subscribeMedia, role === 'admin' ? adminBlocked : employeeBlocked, serverSnapshot);

  useLayoutEffect(() => {
    const node = viewportRef.current;
    const viewport = window.visualViewport;
    const orientation = window.screen?.orientation;
    let frame = 0;

    const measure = () => {
      frame = 0;
      if (!node) return;
      const width = viewport?.width || window.innerWidth;
      const height = viewport?.height || window.innerHeight;
      const left = viewport?.offsetLeft || 0;
      const top = viewport?.offsetTop || 0;
      node.style.setProperty('--chat-viewport-width', width + 'px');
      node.style.setProperty('--chat-viewport-height', height + 'px');
      node.style.setProperty('--chat-viewport-left', left + 'px');
      node.style.setProperty('--chat-viewport-top', top + 'px');
      const keyboard = window.innerHeight - height - top > 100 ||
        (document.activeElement === inputRef.current && height < 450);
      node.toggleAttribute('data-keyboard', keyboard);
    };
    const schedule = () => {
      if (!frame) frame = window.requestAnimationFrame(measure);
    };
    const rotate = () => {
      // Blur only this assistant's composer; drafts and pending requests live above the panel.
      inputRef.current?.blur();
      schedule();
    };
    const warning = window.matchMedia(LANDSCAPE);
    const adminRestriction = window.matchMedia(ADMIN_RESTRICTED);
    const onRestriction = () => {
      if (warning.matches || (role === 'admin' && adminRestriction.matches)) inputRef.current?.blur();
      schedule();
    };

    measure();
    window.addEventListener('resize', schedule);
    window.addEventListener('orientationchange', rotate);
    window.addEventListener('pageshow', schedule);
    orientation?.addEventListener('change', rotate);
    viewport?.addEventListener('resize', schedule);
    viewport?.addEventListener('scroll', schedule);
    warning.addEventListener('change', onRestriction);
    adminRestriction.addEventListener('change', onRestriction);
    node?.addEventListener('focusin', schedule);
    node?.addEventListener('focusout', schedule);
    return () => {
      window.cancelAnimationFrame(frame);
      window.removeEventListener('resize', schedule);
      window.removeEventListener('orientationchange', rotate);
      window.removeEventListener('pageshow', schedule);
      orientation?.removeEventListener('change', rotate);
      viewport?.removeEventListener('resize', schedule);
      viewport?.removeEventListener('scroll', schedule);
      warning.removeEventListener('change', onRestriction);
      adminRestriction.removeEventListener('change', onRestriction);
      node?.removeEventListener('focusin', schedule);
      node?.removeEventListener('focusout', schedule);
    };
  }, [role, inputRef]);

  return { viewportRef, blocked };
}
