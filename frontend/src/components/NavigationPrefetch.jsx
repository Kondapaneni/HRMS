import { useEffect } from 'react';
import { useLocation } from 'react-router-dom';
import { useAuth } from '../contexts/AuthContext';
import { warmAuthenticatedRoute, getWarmRouteNames } from '../api/routeModules';
import { canWarmNavigation } from '../api/navigationPrefetch.js';
import { currentSessionEpoch, isCurrentSessionEpoch } from '../api/sessionCache.js';

// Warm code on intent, without executing route components or issuing API calls.
export default function NavigationPrefetch() {
  const { profile, user } = useAuth();
  const { pathname } = useLocation();
  useEffect(() => {
    if (!user || !profile || profile.forcePasswordChange) return;
    const epoch = currentSessionEpoch();
    const warmed = new Set();
    const onIntent = event => {
      if (!isCurrentSessionEpoch(epoch) || !canWarmNavigation(navigator.connection, document.visibilityState, navigator.onLine)) return;
      if (event.type === 'pointerdown' && (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey)) return;
      if (event.type === 'pointerover' && event.pointerType === 'touch') return;
      const anchor = event.target?.closest?.('a[href]');
      if (!anchor || anchor.hasAttribute('download') || (anchor.target && anchor.target !== '_self')) return;
      const url = new URL(anchor.href, window.location.href);
      if (url.origin !== window.location.origin || url.pathname === pathname) return;
      const names = getWarmRouteNames(profile, url.pathname);
      if (!names.length) return;
      const key = names.join('|');
      if (warmed.has(key)) return;
      warmed.add(key);
      void warmAuthenticatedRoute(profile, url.pathname).then(results => {
        if (results.some(result => result.status === 'rejected')) warmed.delete(key);
      });
    };
    for (const event of ['pointerover', 'focusin', 'pointerdown']) document.addEventListener(event, onIntent, true);
    return () => {
      for (const event of ['pointerover', 'focusin', 'pointerdown']) document.removeEventListener(event, onIntent, true);
    };
  }, [profile, user, pathname]);
  return null;
}
