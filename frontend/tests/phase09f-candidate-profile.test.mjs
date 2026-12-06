import { test } from 'node:test';
import assert from 'node:assert/strict';
import { QueryObserver } from '@tanstack/react-query';
import { createQueryClient } from '../src/api/queryClient.js';
import { candidateProfileKey, candidateProfileOptions, reconcileCandidateDraft } from '../src/api/candidateProfile.js';

test('candidate profile: shared initial request, fresh remount revalidates, cached data remains visible', async () => {
  const client = createQueryClient();
  let calls = 0;
  const api = { get: async (url, { signal }) => {
    assert.equal(url, '/candidate/profile');
    assert.ok(signal);
    return { data: { profile: { phone: String(++calls) } } };
  } };
  const options = candidateProfileOptions(api, 'candidate-a');
  const observers = Array.from({ length: 4 }, () => new QueryObserver(client, options));
  const stops = observers.map(observer => observer.subscribe(() => {}));
  try {
    await observers[0].refetch({ cancelRefetch: false });
    assert.equal(calls, 1);
    stops[3]();
    stops[3] = observers[3].subscribe(() => {});
    assert.equal(observers[3].getCurrentResult().data.phone, '1');
    await observers[3].refetch({ cancelRefetch: false });
    assert.equal(calls, 2);
    await client.invalidateQueries({ queryKey: candidateProfileKey('candidate-a'), exact: true });
    assert.equal(calls, 3);
    stops[3]();
    client.setQueryData(options.queryKey, { phone: '3' }, { updatedAt: Date.now() - 301_000 });
    stops[3] = observers[3].subscribe(() => {});
    assert.equal(observers[3].getCurrentResult().data.phone, '3');
    await observers[3].refetch({ cancelRefetch: false });
    assert.equal(calls, 4);
    assert.equal(client.getQueryData(candidateProfileKey('candidate-b')), undefined);
    assert.equal(candidateProfileOptions(api, undefined).enabled, false);
    // Unsubscribe before clearing so a detached observer cannot schedule a long GC timer.
    stops.splice(0).forEach(stop => stop());
    await client.cancelQueries();
    client.clear();
    assert.equal(client.getQueryData(options.queryKey), undefined);
  } finally {
    stops.splice(0).forEach(stop => stop());
    await client.cancelQueries();
    client.clear();
  }
});

test('candidate profile refresh preserves edited fields and updates unedited fields and resume metadata', () => {
  const prior = { phone: '123', address: 'old', current_title: 'old', experience: '1' };
  const draft = { phone: 'unsaved', address: 'old', currentTitle: 'old', experience: '1', resumes: [], avatarUrl: '' };
  const next = { phone: '456', address: 'new', current_title: 'new', experience: '2', resume_url: [{ id: 'new' }], avatar_url: '/avatar' };
  assert.deepEqual(reconcileCandidateDraft(draft, prior, next), { phone: 'unsaved', address: 'new', currentTitle: 'new', experience: '2', resumes: [{ id: 'new' }], avatarUrl: '/avatar' });
});
