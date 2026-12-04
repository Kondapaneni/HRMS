// KaryaHR intentionally does not install a caching service worker. Retire only
// known obsolete root-scope workers; never unregister other apps on the origin.
const LEGACY_WORKER_PATHS = new Set(['/sw.js', '/dev-sw.js', '/service-worker.js']);

export async function retireLegacyWorkers(serviceWorkers, origin) {
  if (!serviceWorkers?.getRegistrations || !origin) return;
  try {
    const root = new URL('/', origin).href;
    const registrations = await serviceWorkers.getRegistrations();
    await Promise.allSettled(registrations.map(async (registration) => {
      if (registration.scope !== root) return;
      const workers = [registration.installing, registration.waiting, registration.active].filter(Boolean);
      if (!workers.length) return;
      const obsolete = workers.every(worker => {
        const script = new URL(worker.scriptURL, root);
        return script.origin === origin && LEGACY_WORKER_PATHS.has(script.pathname);
      });
      if (obsolete) await registration.unregister();
    }));
  } catch {
    // Unavailable browser storage must never block sign-in or rendering.
  }
}

export async function clearLegacyPwaCaches(cacheStorage, origin) {
  if (!cacheStorage?.keys || !origin) return;
  try {
    const root = new URL('/', origin).href;
    // Workbox's default names include the exact registration scope.
    const names = new Set(['workbox-precache-v2-', 'workbox-runtime-'].map(prefix => prefix + root));
    const keys = await cacheStorage.keys();
    await Promise.allSettled(keys.filter(key => names.has(key)).map(key => cacheStorage.delete(key)));
  } catch {
    // CacheStorage may be blocked or unavailable in private/standalone modes.
  }
}
