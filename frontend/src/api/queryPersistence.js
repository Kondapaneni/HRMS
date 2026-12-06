import { createSyncStoragePersister } from '@tanstack/query-sync-storage-persister';

// Distinct from the pre-audit, unscoped storage key. Never hydrate a snapshot
// until /me has returned the same server-generated session scope.
export const QUERY_CACHE_KEY = 'karyahr:react-query-cache';
export const QUERY_CACHE_MAX_AGE = 24 * 60 * 60 * 1000;

function browserStorage() {
  try { return globalThis.localStorage; } catch { return undefined; }
}

export function clearPersistedQueryCache(storage = browserStorage()) {
  try { storage?.removeItem(QUERY_CACHE_KEY); } catch { /* Storage unavailable. */ }
}

export function createScopedPersistence(scope, isCurrent, storage = browserStorage()) {
  if (typeof scope !== 'string' || !/^[a-f0-9]{64}$/.test(scope)) return null;
  // The sync persister throttles writes. A write queued before sign-out or
  // scope rotation must not recreate a retired cache after it was deleted.
  const guardedStorage = storage && {
    getItem(key) {
      if (!isCurrent()) return null;
      try { return storage.getItem(key); } catch { return null; }
    },
    setItem(key, value) {
      if (isCurrent()) storage.setItem(key, value);
    },
    removeItem(key) {
      if (isCurrent()) {
        try { storage.removeItem(key); } catch { /* Storage unavailable. */ }
      }
    },
  };
  return {
    persister: createSyncStoragePersister({ storage: guardedStorage, key: QUERY_CACHE_KEY }),
    buster: scope,
    maxAge: QUERY_CACHE_MAX_AGE,
    // Query data only: do not persist queued business writes or their variables.
    dehydrateOptions: { shouldDehydrateMutation: () => false },
  };
}
