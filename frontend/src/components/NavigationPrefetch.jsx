import { useEffect } from 'react';
import { useLocation } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { useAuth } from '../contexts/AuthContext';
import { warmAuthenticatedRoute, getWarmRouteNames } from '../api/routeModules';
import { canWarmNavigation, canWarmIntent, canPrefetchIntent, employeeIntentResource } from '../api/navigationPrefetch.js';
import { employeeResourceOptions } from '../api/employeeResources.js';
import { businessMonthKey } from '../utils/calendarDates.js';
import api from '../api/axios';
import { currentSessionEpoch, isCurrentSessionEpoch } from '../api/sessionCache.js';

// Hover/focus warms code only; a primary pointer press can prefetch one approved read.
export default function NavigationPrefetch() {
  const { profile, user } = useAuth();
  const client = useQueryClient();
  const { pathname } = useLocation();
  useEffect(() => {
    if (!user || !profile || profile.forcePasswordChange) return;
    const epoch = currentSessionEpoch();
    const warmed = new Set();
    let lastDataIntent = 0;
    const onIntent = event => {
      if (!isCurrentSessionEpoch(epoch) || !canWarmNavigation(navigator.connection, document.visibilityState, navigator.onLine)) return;
      if (!canWarmIntent(event.type)) return;
      if (event.type === 'pointerdown' && (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey)) return;
      if (event.type === 'pointerover' && event.pointerType === 'touch') return;
      const anchor = event.target?.closest?.('a[href]');
      if (!anchor || anchor.hasAttribute('download') || (anchor.target && anchor.target !== '_self')) return;
      const url = new URL(anchor.href, window.location.href);
      if (url.origin !== window.location.origin || url.pathname === pathname) return;
      const names = getWarmRouteNames(profile, url.pathname);
      if (!names.length) return;
      const key = names.join('|');
      if (!warmed.has(key)) {
        warmed.add(key);
        void warmAuthenticatedRoute(profile, url.pathname).then(results => {
          if (results.some(result => result.status === 'rejected')) warmed.delete(key);
        });
      }
      if (event.type !== 'pointerdown' || !canPrefetchIntent() || Date.now() - lastDataIntent < 500) return;
      const resource = employeeIntentResource(profile, url.pathname, businessMonthKey());
      if (!resource) return;
      lastDataIntent = Date.now();
      void client.prefetchQuery({ ...employeeResourceOptions(api, ...resource), retry: false });
    };
    for (const event of ['pointerover', 'focusin', 'pointerdown']) document.addEventListener(event, onIntent, true);
    return () => {
      for (const event of ['pointerover', 'focusin', 'pointerdown']) document.removeEventListener(event, onIntent, true);
    };
  }, [client, profile, user, pathname]);
  return null;
}
