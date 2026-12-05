import {test} from 'node:test';
import assert from 'node:assert/strict';
import { createQueryClient } from '../src/api/queryClient.js';
import {
  currentSessionEpoch, advanceSessionEpoch, isCurrentSessionEpoch, reportSessionStatus,
  subscribeSessionStatus, sessionScope, sessionDeadline, retireSessionClient,
} from '../src/api/sessionCache.js';

test('scope recognizes server session, account, role and permission changes', () => {
  const profile = {id:'a',email:'a@example.invalid',role:'employee',featureAccess:{canLeave:true,canPayroll:false}};
  assert.equal(sessionScope(profile),sessionScope({...profile,featureAccess:{canPayroll:false,canLeave:true}}));
  assert.notEqual(sessionScope(profile),sessionScope({...profile,id:'b'}));
  assert.notEqual(sessionScope(profile),sessionScope({...profile,role:'admin'}));
  assert.notEqual(sessionScope(profile),sessionScope({...profile,featureAccess:{canLeave:false}}));
  assert.notEqual(sessionScope({...profile,sessionCacheScope:'a'.repeat(64)}),sessionScope({...profile,sessionCacheScope:'b'.repeat(64)}));
});

test('server remaining seconds are anchored to the start of the request', () => {
  assert.equal(sessionDeadline({sessionRemainingSeconds:60},1000),61000);
  assert.equal(sessionDeadline({sessionRemainingSeconds:0},1000),1000);
  assert.equal(sessionDeadline({sessionRemainingSeconds:86400},1000),86401000);
  assert.equal(sessionDeadline({},1000),121000);
});

test('stale request errors cannot invalidate a replacement session', () => {
  const previous=currentSessionEpoch();
  const calls=[];
  const stop=subscribeSessionStatus(kind=>calls.push(kind));
  try {
    reportSessionStatus(previous,'access');
    const next=advanceSessionEpoch();
    assert.equal(isCurrentSessionEpoch(previous),false);
    reportSessionStatus(previous,'invalid');
    reportSessionStatus(next,'invalid');
    assert.deepEqual(calls,['access','invalid']);
  } finally { stop(); }
});

test('retired client cannot repopulate the next account through an old mutation callback', async () => {
  const old=createQueryClient(), next=createQueryClient();
  const key=['private-record'];
  let resolve;
  let pending;
  try {
    old.setQueryData(key,{name:'old'});
    pending=old.fetchQuery({queryKey:['pending'],queryFn:()=>new Promise(r=>{resolve=r;})}).catch(()=>{});
    retireSessionClient(old);
    resolve({name:'late response'});
    await pending;
    assert.equal(old.getQueryData(key),undefined);
    assert.equal(old.getQueryData(['pending']),undefined);
    old.setQueryData(key,{name:'late mutation'});
    assert.equal(next.getQueryData(key),undefined);
  } finally {
    resolve?.(null);
    await pending;
    await Promise.all([old.cancelQueries(),next.cancelQueries()]);
    old.clear();next.clear();
  }
});
