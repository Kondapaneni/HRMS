import {test} from 'node:test';
import assert from 'node:assert/strict';
import {canWarmNavigation,employeeIntentResource} from '../src/api/navigationPrefetch.js';
import {employeeResourceOptions} from '../src/api/employeeResources.js';
test('prefetch honors reduced data, poor connection, hidden tab and offline status',()=>{
  assert.equal(canWarmNavigation({saveData:true},'visible',true),false);
  assert.equal(canWarmNavigation({effectiveType:'2g'},'visible',true),false);
  assert.equal(canWarmNavigation({},'hidden',true),false);
  assert.equal(canWarmNavigation({},'visible',false),false);
  assert.equal(canWarmNavigation(undefined,'visible',true),true);
});


test('only approved read-only employee navigation intent can prefetch data',()=>{
  const employee={role:'employee'};
  assert.deepEqual(employeeIntentResource(employee,'/employee/attendance','2026-12'),['attendance','2026-12']);
  for(const path of ['/employee/payroll','/employee/attendance/map','/employee/attendance/camera','/employee/assessments/session','/employee/loans/view-application','/admin/employees'])assert.equal(employeeIntentResource(employee,path,'2026-12'),null);
  assert.equal(employeeIntentResource({role:'candidate'},'/employee/profile','2026-12'),null);
  assert.equal(employeeIntentResource({...employee,forcePasswordChange:true},'/employee/profile','2026-12'),null);
});
test('shared employee resource shapes match page contracts',async()=>{
  const api={get:async url=>({data:url.endsWith('expenses')?{expenses:[1]}:url.endsWith('training/videos')?[2]:[]})};
  assert.deepEqual(await employeeResourceOptions(api,'expenses').queryFn({}),[1]);
  assert.deepEqual(await employeeResourceOptions(api,'trainingVideos').queryFn({}),[2]);
  assert.deepEqual(employeeResourceOptions(api,'assessments').queryKey,['employeeAssessments']);
  assert.deepEqual(employeeResourceOptions(api,'holidays','2026-12').queryKey,['employee','holidays','2026-12']);
});
