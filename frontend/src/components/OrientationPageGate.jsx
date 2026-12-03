import { useLayoutEffect, useRef } from 'react';
import { useLocation } from 'react-router-dom';
import RotateDevice from '../pages/RotateDevice';
import { useRestrictedLandscape, useStandaloneMode } from '../hooks/useViewportMode';

const AUTH_ROUTES = new Set(['/', '/login', '/forgot-password', '/reset-password', '/change-password', '/candidate/login', '/candidate/activate']);

export default function OrientationPageGate({ children }) {
  const { pathname } = useLocation();
  const applies = !AUTH_ROUTES.has(pathname.replace(/\/+$/, '') || '/');
  const standalone = useStandaloneMode();
  const landscape = useRestrictedLandscape();
  const blocked = applies && landscape;
  const previouslyBlocked = useRef(false);

  useLayoutEffect(() => {
    const root = document.documentElement;
    root.toggleAttribute('data-standalone-pwa', standalone);
    return () => root.removeAttribute('data-standalone-pwa');
  }, [standalone]);

  useLayoutEffect(() => {
    const root = document.documentElement;
    root.toggleAttribute('data-rotation-blocked', blocked);
    if (blocked && document.activeElement instanceof HTMLElement) {
      document.activeElement.blur();
    }
    // Restore document coordinates after the installed app returns from
    // landscape. The workspace's own scroll container and form state stay put.
    let frame = 0;
    if (standalone && previouslyBlocked.current && !blocked) {
      frame = requestAnimationFrame(() => {
        if (window.scrollX !== 0 || window.scrollY !== 0) window.scrollTo(0, 0);
      });
    }
    previouslyBlocked.current = blocked;
    return () => {
      cancelAnimationFrame(frame);
      root.removeAttribute('data-rotation-blocked');
    };
  }, [blocked, standalone]);

  return (
    <div className="orientation-page-gate" data-rotation-guard={applies ? 'enabled' : 'disabled'}>
      {blocked && <RotateDevice />}
      <div className="orientation-workspace" hidden={blocked} inert={blocked}>{children}</div>
    </div>
  );
}
