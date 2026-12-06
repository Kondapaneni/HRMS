import { test } from 'node:test';
import assert from 'node:assert/strict';
import { dehydrate } from '@tanstack/react-query';
import { persistQueryClientRestore } from '@tanstack/react-query-persist-client';
import { createQueryClient } from '../src/api/queryClient.js';
import { createScopedPersistence, clearPersistedQueryCache, QUERY_CACHE_KEY, QUERY_CACHE_MAX_AGE } from '../src/api/queryPersistence.js';

const scopeA = 'a'.repeat(64);
const scopeB = 'b'.repeat(64);
function memoryStorage() {
  const values = new Map();
  return {
    getItem: key => values.get(key) ?? null,
    setItem: (key, value) => values.set(key, value),
    removeItem: key => values.delete(key),
  };
}

test('restore original successful query data only after verified scope; reject expired and other-account snapshots', async () => {
  const storage = memoryStorage();
  const source = createQueryClient();
  const next = createQueryClient();
  const other = createQueryClient();
  const key = ['employee', 'profile'];
  const payload = { name: 'isolated fixture' };
  try {
    source.setQueryData(key, payload);
    const options = createScopedPersistence(scopeA, () => true, storage);
    assert.equal(options.maxAge, QUERY_CACHE_MAX_AGE);
    assert.equal(options.dehydrateOptions.shouldDehydrateMutation(), false);
    const snapshot = { timestamp: Date.now(), buster: scopeA, clientState: dehydrate(source, options.dehydrateOptions) };
    storage.setItem(QUERY_CACHE_KEY, JSON.stringify(snapshot));
    assert.equal(createScopedPersistence(undefined, () => true, storage), null);
    const unverified = createScopedPersistence(scopeA, () => false, storage);
    await persistQueryClientRestore({ queryClient: next, ...unverified });
    assert.equal(next.getQueryData(key), undefined);
    await persistQueryClientRestore({ queryClient: next, ...options });
    assert.deepEqual(next.getQueryData(key), payload);
    await persistQueryClientRestore({ queryClient: other, ...createScopedPersistence(scopeB, () => true, storage) });
    assert.equal(other.getQueryData(key), undefined);
    assert.equal(storage.getItem(QUERY_CACHE_KEY), null);
    storage.setItem(QUERY_CACHE_KEY, JSON.stringify({ ...snapshot, timestamp: Date.now() - QUERY_CACHE_MAX_AGE - 1000 }));
    await persistQueryClientRestore({ queryClient: other, ...options });
    assert.equal(other.getQueryData(key), undefined);
    assert.equal(storage.getItem(QUERY_CACHE_KEY), null);
  } finally { source.clear(); next.clear(); other.clear(); }
});

test('sign-out removes persisted cache and blocks a previously scheduled throttled write', async () => {
  const storage = memoryStorage();
  const client = createQueryClient();
  let current = true;
  try {
    client.setQueryData(['employee', 'profile'], { name: 'fixture' });
    const options = createScopedPersistence(scopeA, () => current, storage);
    const snapshot = { timestamp: Date.now(), buster: scopeA, clientState: dehydrate(client, options.dehydrateOptions) };
    options.persister.persistClient(snapshot);
    current = false;
    clearPersistedQueryCache(storage);
    await new Promise(resolve => setTimeout(resolve, 1200));
    assert.equal(storage.getItem(QUERY_CACHE_KEY), null);
    assert.equal(options.persister.restoreClient(), undefined);
  } finally { client.clear(); }
});
