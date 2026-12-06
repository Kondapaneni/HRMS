import { test } from 'node:test';
import assert from 'node:assert/strict';
import { QueryObserver } from '@tanstack/react-query';
import { createQueryClient } from '../src/api/queryClient.js';

test('audit-era mount renders cached profile immediately and revalidates even when fresh',async()=>{
  const client=createQueryClient();
  const key=['employee','profile'];
  let calls=0, release;
  const queryFn=()=>new Promise(resolve=>{calls++;release=()=>resolve({name:'Test session',version:calls});});
  const mount=()=>{
    const observer=new QueryObserver(client,{queryKey:key,queryFn});
    const stop=observer.subscribe(()=>{});
    return {observer,stop};
  };
  let current;
  try{
    current=mount();
    const initial=current.observer.refetch({cancelRefetch:false});
    release();
    await initial;
    assert.equal(calls,1);
    current.stop();
    current=mount();
    assert.equal(current.observer.getCurrentResult().data.version,1);
    assert.equal(current.observer.getCurrentResult().isLoading,false);
    assert.equal(current.observer.getCurrentResult().isFetching,true);
    const refreshing=current.observer.refetch({cancelRefetch:false});
    release();
    await refreshing;
    assert.equal(calls,2);
    const invalidating=client.invalidateQueries({queryKey:key});
    release();
    await invalidating;
    assert.equal(calls,3);
    current.stop();
    current=null;
    await client.cancelQueries();
    client.clear();
    assert.equal(client.getQueryData(key),undefined);
  }finally{current?.stop();release?.();await client.cancelQueries();client.clear();}
});

for (const key of [['employee','trainingVideos'],['employeeAssessments']]) {
  test('shared fresh query and explicit invalidation: '+key.join('/'),async()=>{
    const client=createQueryClient();
    let calls=0;
    const queryFn=async()=>[{id:1,version:++calls}];
    const observer1=new QueryObserver(client,{queryKey:key,queryFn});
    const observer2=new QueryObserver(client,{queryKey:key,queryFn});
    const stop1=observer1.subscribe(()=>{});
    let stop2;
    try {
      await observer1.refetch({cancelRefetch:false});
      stop2=observer2.subscribe(()=>{});
      await new Promise(r=>setTimeout(r,0));
      assert.equal(calls,2,'new observer revalidates on mount');
      assert.equal(client.getDefaultOptions().queries.staleTime,5 * 60_000);
      await client.invalidateQueries({queryKey:key});
      assert.equal(calls,3,'mutation refetches shared query once');
      assert.equal(observer1.getCurrentResult().data[0].version,3);
      assert.equal(observer2.getCurrentResult().data[0].version,3);
    }finally{stop1();stop2?.();client.clear();}
  });
}
