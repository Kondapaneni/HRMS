import test from 'node:test';
import assert from 'node:assert/strict';
import { retireLegacyWorkers, clearLegacyPwaCaches } from '../src/utils/pwaLifecycle.js';

const origin = 'https://karya.example.invalid';
const root = origin + '/';

test('only known root-scope obsolete registrations are retired', async () => {
  const removed = [];
  const make = (scope, ...scripts) => ({
    scope,
    active: { scriptURL: scripts[0] },
    waiting: scripts[1] ? { scriptURL: scripts[1] } : null,
    unregister: async () => { removed.push(scripts[0]); return true; },
  });
  await retireLegacyWorkers({ getRegistrations: async () => [
    make(root, origin + '/sw.js'),
    make(root, origin + '/dev-sw.js?dev-sw'),
    make(root, origin + '/service-worker.js'),
    make(root + 'other/', origin + '/other/sw.js'),
    make(root, origin + '/unknown-worker.js'),
    make(root, origin + '/sw.js', origin + '/unknown-worker.js'),
  ] }, origin);
  assert.deepEqual(removed, [origin + '/sw.js', origin + '/dev-sw.js?dev-sw', origin + '/service-worker.js']);
});

test('cache deletion is restricted to exact Workbox names for the root app', async () => {
  const removed = [];
  const own = ['workbox-precache-v2-' + root, 'workbox-runtime-' + root];
  await clearLegacyPwaCaches({
    keys: async () => [...own, 'workbox-precache-v2-' + root + 'other/', 'other-app', 'workbox-runtime-https://other.example.invalid/'],
    delete: async key => { removed.push(key); return true; },
  }, origin);
  assert.deepEqual(removed, own);
});

test('unavailable storage and rejected requests cannot block startup or update', async () => {
  await retireLegacyWorkers(undefined, origin);
  await clearLegacyPwaCaches(undefined, origin);
  await retireLegacyWorkers({ getRegistrations: async () => { throw Error('blocked'); } }, origin);
  await clearLegacyPwaCaches({ keys: async () => { throw Error('blocked'); } }, origin);
  await retireLegacyWorkers({ getRegistrations: async () => [{
    scope: root, active: { scriptURL: origin + '/sw.js' },
    unregister: async () => { throw Error('blocked'); },
  }] }, origin);
  await clearLegacyPwaCaches({
    keys: async () => ['workbox-runtime-' + root],
    delete: async () => { throw Error('blocked'); },
  }, origin);
});
