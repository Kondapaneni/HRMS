import {test} from 'node:test';
import assert from 'node:assert/strict';
import {canWarmNavigation} from '../src/api/navigationPrefetch.js';
test('prefetch honors reduced data, poor connection, hidden tab and offline status',()=>{
  assert.equal(canWarmNavigation({saveData:true},'visible',true),false);
  assert.equal(canWarmNavigation({effectiveType:'2g'},'visible',true),false);
  assert.equal(canWarmNavigation({},'hidden',true),false);
  assert.equal(canWarmNavigation({},'visible',false),false);
  assert.equal(canWarmNavigation(undefined,'visible',true),true);
});
