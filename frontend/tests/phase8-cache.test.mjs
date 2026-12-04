import { test } from 'node:test';
import assert from 'node:assert/strict';
import { QueryObserver } from '@tanstack/react-query';
import { createQueryClient } from '../src/api/queryClient.js';

test('reviewed profile cache reuses fresh data, invalidates on mutation, refreshes stale data and clears between sessions',async()=>{
  const client=createQueryClient();
  const key=['employee','profile'];
  let calls=0;
  const queryFn=async()=>({name:'Test session',version:++calls});
  const mount=()=>{
    const observer=new QueryObserver(client,{queryKey:key,queryFn});
    const stop=observer.subscribe(()=>{});
    return {observer,stop};
  };
  let current;
  try{
    current=mount();
    await current.observer.refetch({cancelRefetch:false});
    assert.equal(calls,1);
    current.stop();
    current=mount();
    await new Promise(r=>setTimeout(r,0));
    assert.equal(calls,1,'fresh remount must not refetch');
    await client.invalidateQueries({queryKey:key});
    assert.equal(calls,2,'successful mutation invalidates active profile');
    current.stop();
    client.setQueryData(key,{name:'Test session',version:2},{updatedAt:Date.now()-61000});
    current=mount();
    await current.observer.refetch({cancelRefetch:false});
    assert.equal(calls,3,'stale data must refresh');
    current.stop();
    current=null;
    await client.cancelQueries();
    client.clear();
    assert.equal(client.getQueryData(key),undefined,'signout cache clear removes previous session data');
    assert.equal(client.getQueryDefaults(key).refetchOnWindowFocus,'always');
    assert.equal(client.getDefaultOptions().queries.refetchOnMount,'always','unreviewed query families retain previous behaviour');
  }finally{current?.stop();client.clear();}
});
