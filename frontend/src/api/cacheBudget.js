export const RETENTION = Object.freeze({
  short: 5 * 60_000,
  medium: 60 * 60_000,
  session: 24 * 60 * 60_000,
});

export const DEFAULT_INACTIVE_BUDGET = Object.freeze({
  maxEntries: 120,
  maxBytes: 16 * 1024 * 1024,
});

// Conservative serialized UTF-16 estimate, not a measurement of total JS heap.
// Active or in-flight queries are not evicted; only inactive, idle entries count.
export function installInactiveCacheBudget(client, limits = DEFAULT_INACTIVE_BUDGET) {
  const cache = client.getQueryCache();
  const metadata = new WeakMap();
  let clock = 0;
  let pruning = false;
  let scheduled = false;
  let stopped = false;

  function info(query, touch = false) {
    let item = metadata.get(query);
    if (!item) {
      item = { order: ++clock, data: undefined, measured: false, bytes: 0 };
      metadata.set(query, item);
    }
    if (touch) item.order = ++clock;
    const data = query.state.data;
    if (!item.measured || item.data !== data) {
      item.data = data;
      item.measured = true;
      try {
        item.bytes = 2 * (JSON.stringify(query.queryKey).length + (JSON.stringify(data)?.length || 0)) + 512;
      } catch {
        // Unknown/nonserializable payloads must not stay in the inactive cache.
        item.bytes = Infinity;
      }
    }
    return item;
  }

  const prune = () => {
    if (pruning) return;
    pruning = true;
    try {
      const entries = cache.getAll()
        .filter(query => query.getObserversCount() === 0 && query.state.fetchStatus === 'idle')
        .map(query => ({ query, ...info(query) }))
        .sort((a, b) => a.order - b.order);
      // Remove unmeasurable payloads separately to avoid Infinity - Infinity.
      for (const item of entries.filter(item => !Number.isFinite(item.bytes))) {
        cache.remove(item.query);
      }
      const finite = entries.filter(item => Number.isFinite(item.bytes));
      let bytes = finite.reduce((total, item) => total + item.bytes, 0);
      let count = finite.length;
      for (const item of finite) {
        if (count <= limits.maxEntries && bytes <= limits.maxBytes) break;
        cache.remove(item.query);
        count--;
        bytes -= item.bytes;
      }
    } finally {
      pruning = false;
    }
  };

  // Do not remove a query inside its own success/unsubscribe notification.
  // Its fetch or observer teardown may still schedule a garbage-collection
  // timeout after that notification. Prune once the synchronous work settles.
  const schedulePrune = () => {
    if (scheduled || stopped) return;
    scheduled = true;
    queueMicrotask(() => {
      scheduled = false;
      if (!stopped) prune();
    });
  };

  const unsubscribe = cache.subscribe(event => {
    if (pruning || !event.query || event.type === 'removed') return;
    if (event.type === 'observerRemoved' && cache.get(event.query.queryHash) !== event.query) {
      // Retiring a session can detach a query before React unmounts its
      // observers. Dispose its late teardown timer without touching a new query.
      const detached = event.query;
      queueMicrotask(() => {
        if (cache.get(detached.queryHash) !== detached) detached.destroy();
      });
      return;
    }
    if (['observerAdded', 'observerRemoved', 'added'].includes(event.type)) {
      info(event.query, true);
    } else if (event.type === 'updated' && event.action?.type === 'success') {
      info(event.query, true);
    }
    // A new observer is attached synchronously after query creation; never
    // evict an empty, just-created query in the middle of that attachment.
    if (event.type === 'observerRemoved' || event.type === 'updated') schedulePrune();
  });
  return () => {
    stopped = true;
    unsubscribe();
  };
}
