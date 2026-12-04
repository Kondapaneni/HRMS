import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fetchCompleteList } from '../src/api/pagedLists.js';

test('selection lists fetch all bounded pages and preserve filters',async()=>{
  const rows=Array.from({length:263},(_,i)=>({id:'id-'+i}));
  const seen=[];
  const api={get:async(path,{params,signal})=>{
    assert.equal(path,'/test');assert.equal(params.department,'IT');
    assert.equal(params.limit,100);assert(signal);
    seen.push(params.offset);
    return {data:{total:rows.length,items:rows.slice(params.offset,params.offset+params.limit)}};
  }};
  assert.deepEqual(await fetchCompleteList(api,'/test','items',{params:{department:'IT'},signal:new AbortController().signal}),rows);
  assert.deepEqual(seen,[0,100,200]);
});
test('empty valid collection is supported',async()=>{
  assert.deepEqual(await fetchCompleteList({get:async()=>({data:{total:0,items:[]}})},'/test','items'),[]);
});
test('inconsistent response and duplicate records fail closed',async()=>{
  for(const data of [{total:3,items:[]},{total:2,items:[{id:'x'},{id:'x'}]},{total:1,items:[{name:'x'}]}]){
    await assert.rejects(fetchCompleteList({get:async()=>({data})},'/test','items'));
  }
  let calls=0;
  await assert.rejects(fetchCompleteList({get:async()=>({data:{total:++calls===1?2:3,items:[{id:'id-'+calls}]}})},'/test','items',{limit:1}),/List changed/);
});
