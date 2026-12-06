import {test} from 'node:test';
import assert from 'node:assert/strict';
import {QueryClient, QueryObserver} from '@tanstack/react-query';
import {deviceCachePolicy, priorityFamily} from '../src/api/deviceCachePolicy.js';
import {createQueryClient} from '../src/api/queryClient.js';
import {installInactiveCacheBudget, RETENTION} from '../src/api/cacheBudget.js';
import {canWarmIntent, canPrefetchIntent} from '../src/api/navigationPrefetch.js';
import {retireSessionClient} from '../src/api/sessionCache.js';

test('optional rounded memory hint selects a bounded budget with conservative fallback',()=>{
  for (const [memory,entries,mib,idle] of [[0.5,30,4,0],[2,30,4,0],[4,60,8,1],[8,120,16,2],[16,120,16,2],[null,60,8,1],[NaN,60,8,1],[-1,60,8,1],['8',60,8,1]]) {
    const p=deviceCachePolicy(memory);
    assert.equal(p.maxEntries,entries);
    assert.equal(p.maxBytes,mib*1024*1024);
    assert.equal(p.idleRoutes,idle);
  }
});

test('the session-wide client applies each tier to unrelated page queries',async()=>{
  for (const memory of [2,4,8,null]) {
    const policy=deviceCachePolicy(memory);
    const client=createQueryClient(policy);
    try {
      for(let n=0;n<policy.maxEntries+5;n++) client.setQueryData(['other-page',n],n);
      await Promise.resolve();
      assert.equal(client.getQueryCache().getAll().length,policy.maxEntries);
      assert.equal(client.getQueryData(['other-page',0]),undefined);
      assert.equal(client.getQueryData(['other-page',policy.maxEntries+4]),policy.maxEntries+4);
      assert.equal(client.getQueryDefaults(['employee','profile']).gcTime,RETENTION.session);
      assert.equal(client.getQueryDefaults(['mfa','status']).staleTime,0);
      assert.equal(client.getQueryDefaults(['employeeAssessment']).gcTime,0);
      assert.equal(client.getQueryDefaults(['origination','applications','draft-source']).gcTime,0);
    } finally {client.clear();}
  }
});

test('priority preserves a recent core page under pressure but not every old month',async()=>{
  const client=new QueryClient({defaultOptions:{queries:{gcTime:RETENTION.medium}}});
  const stop=installInactiveCacheBudget(client,{maxEntries:4,maxBytes:100000});
  try {
    client.setQueryData(['employee','attendance','old'],1);
    client.setQueryData(['employee','attendance','new'],2);
    for(let n=0;n<4;n++) client.setQueryData(['other',n],n);
    await Promise.resolve();
    assert.equal(client.getQueryData(['employee','attendance','old']),undefined);
    assert.equal(client.getQueryData(['employee','attendance','new']),2);
    assert.equal(client.getQueryCache().getAll().length,4);
    assert.equal(priorityFamily(['admin','payroll']),null);
    assert.equal(priorityFamily(['employee','geofences']),null);
    assert.equal(priorityFamily(['assessmentResult']),null);
    assert.equal(priorityFamily(['origination','applications','draft-source']),null);
  } finally {stop();client.clear();}
});

test('invalidated or oversized priority data cannot claim the protected reserve',async()=>{
  const client=new QueryClient({defaultOptions:{queries:{gcTime:RETENTION.medium}}});
  const stop=installInactiveCacheBudget(client,{maxEntries:2,maxBytes:4000});
  try {
    client.setQueryData(['employee','profile'],'x'.repeat(3000));
    client.setQueryData(['candidate','profile'],1);
    await client.invalidateQueries({queryKey:['candidate','profile']});
    client.setQueryData(['other',1],1);
    client.setQueryData(['other',2],2);
    await Promise.resolve();
    assert.equal(client.getQueryData(['employee','profile']),undefined);
    assert.equal(client.getQueryData(['candidate','profile']),undefined);
    assert.equal(client.getQueryData(['other',2]),2);
  } finally {stop();client.clear();}
});

test('active page survives pressure, cached data is visible during refetch, retirement clears it',async()=>{
  const client=createQueryClient(deviceCachePolicy(2));
  const key=['employee','profile'];
  client.setQueryData(key,{name:'current'});
  let release;
  const observer=new QueryObserver(client,{queryKey:key,queryFn:()=>new Promise(resolve=>{release=resolve;}),staleTime:0});
  const unsubscribe=observer.subscribe(()=>{});
  try {
    assert.deepEqual(observer.getCurrentResult().data,{name:'current'});
    assert.equal(observer.getCurrentResult().isLoading,false);
    assert.equal(observer.getCurrentResult().isFetching,true);
    for(let n=0;n<35;n++)client.setQueryData(['other',n],n);
    await Promise.resolve();
    assert.deepEqual(client.getQueryData(key),{name:'current'});
    release({name:'updated'});
    await observer.refetch({cancelRefetch:false});
    assert.deepEqual(observer.getCurrentResult().data,{name:'updated'});
  } finally {
    unsubscribe();
    retireSessionClient(client);
  }
  assert.equal(client.getQueryCache().getAll().length,0);
});

test('low-memory hint reduces speculative work, not actual route fetching',()=>{
  const low=deviceCachePolicy(2);
  assert.equal(canWarmIntent('pointerover',low),false);
  assert.equal(canWarmIntent('focusin',low),false);
  assert.equal(canWarmIntent('pointerdown',low),true);
  assert.equal(canPrefetchIntent(low),false);
  assert.equal(canPrefetchIntent(deviceCachePolicy(4)),true);
});


test('abandoned reads cancel their signal without evicting unrelated cached workspace data', async()=>{
  const client=createQueryClient(deviceCachePolicy(2));
  const key=['admin','employees','old-search',1];
  client.setQueryData(['employee','profile'],{name:'retained'});
  let markStarted;
  const started=new Promise(resolve=>{markStarted=resolve;});
  let observedSignal;
  const observer=new QueryObserver(client,{queryKey:key,queryFn:({signal})=>{
    observedSignal=signal;
    markStarted();
    return new Promise((resolve,reject)=>{
      signal.addEventListener('abort',()=>reject(new Error('abandoned read')),{once:true});
    });
  }});
  const unsubscribe=observer.subscribe(()=>{});
  try{
    await started;
    unsubscribe();
    assert.equal(observedSignal.aborted,true);
    assert.deepEqual(client.getQueryData(['employee','profile']),{name:'retained'});
  }finally{unsubscribe();retireSessionClient(client);}
});
