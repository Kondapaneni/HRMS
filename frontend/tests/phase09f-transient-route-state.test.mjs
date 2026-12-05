import {test} from 'node:test';
import assert from 'node:assert/strict';
import {createTransientRouteStateStore,installTransientRouteState,resolveRouteState,clearTransientRouteState} from '../src/api/transientRouteState.js';
import {advanceSessionEpoch} from '../src/api/sessionCache.js';

test('private route payloads stay in memory and retired entries never restore data',()=>{
  const store=createTransientRouteStateStore({maxEntries:2});
  const first=store.pack({application:{id:'private-1',name:'private name'}});
  assert.doesNotMatch(JSON.stringify(first),/private/);
  assert.equal(store.resolve(first).application.name,'private name');
  assert.equal(store.resolve({application:{id:'legacy'}}),null);
  store.pack({id:'2'});
  store.pack({id:'3'});
  assert.equal(store.resolve(first),null);
  const last=store.pack({id:'4'});
  store.clear();
  assert.equal(store.resolve(last),null);
});
test('browser history adapter retains router metadata but never writes user payloads',()=>{
  const history={state:{usr:{legacy:'private'},idx:0,key:'legacy'},
    pushState(data){this.state=data;},replaceState(data){this.state=data;}};
  try{
    installTransientRouteState(history);
    assert.equal(history.state.usr,null);
    history.pushState({usr:{customer:'private'},key:'route-a',idx:1},'', '/employee');
    assert.equal(history.state.idx,1);
    assert.equal(history.state.key,'route-a');
    assert.doesNotMatch(JSON.stringify(history.state),/private/);
    assert.deepEqual(resolveRouteState(history.state.usr),{customer:'private'});
    advanceSessionEpoch();
    assert.equal(resolveRouteState(history.state.usr),null);
  }finally{clearTransientRouteState();}
});
