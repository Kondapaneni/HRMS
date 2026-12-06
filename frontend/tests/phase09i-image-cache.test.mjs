import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createPrivateImageCache, privateMediaPolicy } from '../src/api/privateImageCache.js';

const scopeA='a'.repeat(64), scopeB='b'.repeat(64);
const id='11111111-1111-4111-8111-111111111111', version='c'.repeat(48);
const avatar='/media/avatars/employee/'+id+'/'+version;
const holiday='/holiday-files/'+id;
const attendance='/attendance-files/'+id+'/check-in';
const receipt='/expense-files/'+id;
const loan='/media/loan-applications/'+id+'/documents/applicant_photo/'+version;
const signature='/media/loan-applications/'+id+'/signature/'+version;
const image=() => new Blob(['image'],{type:'image/webp'});
function memoryDisk() {
  const entries=new Map();
  return { entries, read:async key=>entries.get(key),
    write:async (entry,current)=>{if(current())entries.set(entry.key,entry);},
    purge:async keep=>{for(const [key,entry] of entries)if(!keep(entry))entries.delete(key);} };
}

test('deduplicate simultaneous consumers and reuse an image across page mounts',async()=>{
  let time=1000,calls=0;
  const cache=createPrivateImageCache({now:()=>time});
  const load=async()=>{calls++;return image();};
  await assert.rejects(cache.get(avatar,load));
  cache.activate(scopeA);
  const [a,b]=await Promise.all([cache.get(avatar,load),cache.get(avatar,load)]);
  assert.equal(a,b);
  assert.equal(await cache.get(avatar,load),a);
  assert.equal(calls,1);
  time+=privateMediaPolicy(avatar).ttl+1;
  await cache.get(avatar,load);
  assert.equal(calls,2);
  await cache.clear();
});

test('verified reload restores avatar and versioned holiday; replacement account and expiry cannot reuse them',async()=>{
  let time=1000,calls=0;
  const disk=memoryDisk();
  const make=()=>createPrivateImageCache({disk,now:()=>time});
  const load=async()=>{calls++;return image();};
  const first=make();first.activate(scopeA);
  await first.get(avatar,load);
  await first.get(holiday,load,'revision-1');
  await first.settleDisk();
  assert.equal(disk.entries.size,2);
  const reload=make();
  await assert.rejects(reload.get(avatar,load));
  reload.activate(scopeA);
  await reload.get(avatar,load);
  await reload.get(holiday,load,'revision-1');
  assert.equal(calls,2);
  await reload.get(holiday,load,'revision-2');
  assert.equal(calls,3);
  await reload.invalidate('/holiday-files/');
  await reload.get(holiday,load,'revision-2');
  assert.equal(calls,4);
  await reload.settleDisk();
  time+=300001;
  const expired=make();expired.activate(scopeA);
  await expired.get(avatar,load);
  assert.equal(calls,5);
  await expired.settleDisk();
  const replacement=make();replacement.activate(scopeB);
  await replacement.get(avatar,load);
  assert.equal(calls,6);
  await replacement.settleDisk();
  assert.ok([...disk.entries.values()].every(entry=>entry.scope===scopeB));
  await replacement.clear();
  assert.equal(disk.entries.size,0);
});

test('attendance, loan and receipt images stay in RAM; PDFs, signatures and invalid images are not retained',async()=>{
  const disk=memoryDisk(),cache=createPrivateImageCache({disk});
  cache.activate(scopeA);
  let calls=0;
  const load=async()=>{calls++;return image();};
  for(const path of [attendance,loan,receipt]){
    await cache.get(path,load);
    await cache.get(path,load);
  }
  assert.equal(calls,3);
  await cache.invalidate('/expense-files/');
  const pdf=async()=>{calls++;return new Blob(['pdf'],{type:'application/pdf'});};
  await cache.get(receipt,pdf);
  await cache.get(receipt,pdf);
  await cache.get(signature,load);
  await cache.get(signature,load);
  assert.equal(calls,7);
  await assert.rejects(cache.get(avatar,async()=>new Blob(['html'],{type:'text/html'})));
  await assert.rejects(cache.get('/unknown-file',load));
  await cache.settleDisk();
  assert.equal(disk.entries.size,0);
  await cache.clear();
});

test('logout and invalidation abort pending reads and reject late image completions',async()=>{
  const disk=memoryDisk(),cache=createPrivateImageCache({disk});
  cache.activate(scopeA);
  let finish,started;
  const ready=new Promise(resolve=>{started=resolve;});
  const old=cache.get(avatar,signal=>new Promise(resolve=>{finish=resolve;started(signal);}));
  const signal=await ready;
  const clearing=cache.clear();
  assert.equal(signal.aborted,true);
  cache.activate(scopeB);
  finish(image());
  await assert.rejects(old);
  await clearing;
  const next=await cache.get(avatar,async()=>image());
  assert.ok(next instanceof Blob);
  await cache.settleDisk();
  assert.ok([...disk.entries.values()].every(entry=>entry.scope===scopeB));
  await cache.clear();
});

test('bounded memory evicts old images and broken storage falls back to network',async()=>{
  let time=1000,calls=0;
  const disk={read:async()=>{throw Error('blocked');},write:async()=>{throw Error('quota');},purge:async()=>{}};
  const cache=createPrivateImageCache({disk,now:()=>time,limits:{maxBytes:10,maxEntries:2}});
  cache.activate(scopeA);
  const load=async()=>{calls++;return image();};
  for(let n=0;n<3;n++){time++;await cache.get(avatar,load,String(n));}
  await cache.get(avatar,load,'0');
  assert.equal(calls,4);
  await cache.settleDisk();
  await cache.clear();
});
