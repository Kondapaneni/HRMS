import { test } from 'node:test';
import assert from 'node:assert/strict';
import { QueryClient, QueryObserver } from '@tanstack/react-query';
import { installInactiveCacheBudget, RETENTION } from '../src/api/cacheBudget.js';
import { createQueryClient } from '../src/api/queryClient.js';
import { employeeResourceOptions, mergeProfileDraft } from '../src/api/employeeResources.js';

test('audit-era global query policy is restored', () => {
  const client = createQueryClient();
  try {
    assert.deepEqual(client.getDefaultOptions().queries, {
      staleTime: 5 * 60_000, gcTime: RETENTION.session,
      refetchOnWindowFocus: true, refetchOnReconnect: true,
      refetchOnMount: 'always', retry: 1,
    });
    assert.deepEqual(client.getQueryDefaults(['employee','profile']), {});
    assert.deepEqual(client.getQueryDefaults(['admin','payroll']), {});
  } finally { client.clear(); }
});

test('inactive budget evicts least recently used entries without removing observed queries', async () => {
  const client = new QueryClient({defaultOptions:{queries:{gcTime:RETENTION.session}}});
  const stopBudget = installInactiveCacheBudget(client,{maxEntries:2,maxBytes:100000});
  const observer = new QueryObserver(client,{queryKey:['active'],queryFn:async()=>1,enabled:false});
  const stop = observer.subscribe(()=>{});
  try {
    client.setQueryData(['active'],1);
    client.setQueryData(['old'],1);
    client.setQueryData(['recent'],2);
    client.setQueryData(['new'],3);
    await Promise.resolve();
    assert.equal(client.getQueryData(['old']),undefined);
    assert.equal(client.getQueryData(['active']),1);
    assert.equal(client.getQueryData(['recent']),2);
    assert.equal(client.getQueryData(['new']),3);
    stop();
    await Promise.resolve();
    assert.ok(client.getQueryCache().getAll().length<=2);
  } finally { stop(); stopBudget(); client.clear(); }
});

test('inactive byte budget evicts oversized payloads', async () => {
  const client = new QueryClient();
  const stop = installInactiveCacheBudget(client,{maxEntries:100,maxBytes:2048});
  try {
    client.setQueryData(['oversized'],'x'.repeat(5000));
    await Promise.resolve();
    assert.equal(client.getQueryData(['oversized']),undefined);
  } finally { stop(); client.clear(); }
});

test('employee dashboard and attendance page share the exact month query and cancellable request', async () => {
  const client=createQueryClient();
  let calls=0;
  const api={get:async(endpoint,config)=>{calls++;assert.equal(endpoint,'/employee/attendance');assert.deepEqual(config.params,{month:'2026-12'});assert.ok(config.signal);return {data:[{id:'attendance'}]};}};
  const opts=employeeResourceOptions(api,'attendance','2026-12');
  try {
    await client.fetchQuery(opts);
    await client.fetchQuery(employeeResourceOptions(api,'attendance','2026-12'));
    assert.equal(calls,1);
    assert.equal(client.getQueryData(['employee','attendance','2026-11']),undefined);
  } finally { client.clear(); }
});

test('profile refresh updates untouched fields without erasing local edits',()=>{
  assert.deepEqual(mergeProfileDraft({phone:'edited',address:'old'},{phone:'old',address:'old'},{phone:'new',address:'new'}),{phone:'edited',address:'new'});
});


test('budget eviction after a fetch does not interrupt delivery of its successful result', async () => {
  const client = new QueryClient({defaultOptions:{queries:{gcTime:RETENTION.session}}});
  const stop = installInactiveCacheBudget(client,{maxEntries:100,maxBytes:2048});
  try {
    const value = 'x'.repeat(5000);
    assert.equal(await client.fetchQuery({queryKey:['large-fetch'],queryFn:async()=>value}),value);
    await Promise.resolve();
    assert.equal(client.getQueryData(['large-fetch']),undefined);
  } finally { stop(); await client.cancelQueries(); client.clear(); }
});
