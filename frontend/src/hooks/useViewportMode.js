import { useSyncExternalStore } from 'react';

export const ROTATION_QUERY = '(orientation: landscape) and (max-width: 1024px)';
const STANDALONE_QUERY = '(display-mode: standalone)';

export function isStandaloneMode() {
  return window.matchMedia(STANDALONE_QUERY).matches || navigator.standalone === true;
}

export function isRestrictedLandscape() {
  return window.matchMedia(ROTATION_QUERY).matches;
}

// The layout viewport determines orientation, not the keyboard-reduced
// visual viewport. Listen to lifecycle signals as installed apps can resume
// with different dimensions without emitting the ordinary resize event.
export function subscribeViewport(callback) {
  const queries = [window.matchMedia(ROTATION_QUERY), window.matchMedia(STANDALONE_QUERY)];
  for (const query of queries) query.addEventListener('change', callback);
  const events = ['resize', 'orientationchange', 'pageshow', 'focus'];
  for (const event of events) window.addEventListener(event, callback);
  document.addEventListener('visibilitychange', callback);
  window.screen.orientation?.addEventListener('change', callback);
  window.visualViewport?.addEventListener('resize', callback);
  return () => {
    for (const query of queries) query.removeEventListener('change', callback);
    for (const event of events) window.removeEventListener(event, callback);
    document.removeEventListener('visibilitychange', callback);
    window.screen.orientation?.removeEventListener('change', callback);
    window.visualViewport?.removeEventListener('resize', callback);
  };
}

const serverSnapshot = () => false;

export function useStandaloneMode() {
  return useSyncExternalStore(subscribeViewport, isStandaloneMode, serverSnapshot);
}

export function useRestrictedLandscape() {
  return useSyncExternalStore(subscribeViewport, isRestrictedLandscape, serverSnapshot);
}
