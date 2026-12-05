import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createQueryClient } from '../src/api/queryClient.js';
import { RETENTION } from '../src/api/cacheBudget.js';
import {
  invalidateAdminEmployee, invalidateAdminAttendance, invalidateAdminHolidays,
  invalidateAdminPayroll, adminShiftOptions, mergeAdminEmployeeDraft,
  reconcileAdminDraft, matchingPagePlaceholder,
} from '../src/api/adminCache.js';

test('admin list retention stays separate from security and payroll retention', () => {
  const client = createQueryClient();
  try {
    assert.equal(client.getQueryDefaults(['admin','employees','',1]).gcTime,RETENTION.medium);
    assert.equal(client.getQueryDefaults(['admin','employees','',1]).refetchOnMount,'always');
    assert.equal(client.getQueryDefaults(['admin','employee','a']).gcTime,RETENTION.short);
    assert.equal(client.getQueryDefaults(['admin','payroll','pending-employees']).staleTime,0);
    assert.equal(client.getQueryDefaults(['admin','employee-settings','a']).staleTime,0);
  } finally { client.clear(); }
});

test('employee changes invalidate related lists, manager options and only the changed employee', async () => {
  const client=createQueryClient();
  const keys=[['admin','employees','',1],['admin','employee','a'],['admin','employee','b'],['admin','manager-options','','a'],['admin_report_employees'],['admin','assets']];
  try {
    for(const key of keys) client.setQueryData(key,{id:'test'});
    await invalidateAdminEmployee(client,'a');
    for(const index of [0,1,3,4]) assert.equal(client.getQueryState(keys[index]).isInvalidated,true);
    for(const index of [2,5]) assert.equal(client.getQueryState(keys[index]).isInvalidated,false);
  } finally { client.clear(); }
});

test('attendance, payroll and holiday updates invalidate their derived views', async () => {
  const client=createQueryClient();
  const keys=[['admin_report_attendance','2026-12'],['admin_report_payroll','2026-12'],['admin','holidays-archive'],['employee','attendance','2026-12'],['admin','payroll','pending-employees',12,2026],['admin','assets']];
  try {
    for(const key of keys) client.setQueryData(key,[]);
    await invalidateAdminAttendance(client);
    assert.equal(client.getQueryState(keys[0]).isInvalidated,true);
    assert.equal(client.getQueryState(keys[1]).isInvalidated,false);
    await invalidateAdminPayroll(client);
    assert.equal(client.getQueryState(keys[1]).isInvalidated,true);
    await invalidateAdminHolidays(client);
    for(const index of [2,3,4]) assert.equal(client.getQueryState(keys[index]).isInvalidated,true);
    assert.equal(client.getQueryState(keys[5]).isInvalidated,false);
  } finally { client.clear(); }
});

test('shift consumers use one shared cancellable resource', async () => {
  const client=createQueryClient();
  let calls=0;
  const api={get:async(endpoint,{signal})=>{assert.equal(endpoint,'/admin/shifttimes');assert.ok(signal);calls++;return {data:[{id:'shift'}]};}};
  try {
    await client.fetchQuery(adminShiftOptions(api));
    await client.fetchQuery(adminShiftOptions(api));
    assert.equal(calls,1);
  } finally { client.clear(); }
});

test('employee form refresh preserves edits but drops salary on lost access and never carries edits to another employee', () => {
  const previous={id:'a',firstName:'Old',phone:'111',salary:10};
  const draft={...previous,firstName:'Edited',salary:20};
  const next={id:'a',firstName:'New',phone:'222',salary:30};
  assert.deepEqual(mergeAdminEmployeeDraft(draft,previous,next,false),{id:'a',firstName:'Edited',phone:'222'});
  assert.deepEqual(mergeAdminEmployeeDraft(draft,previous,{...next,id:'b'},true),{...next,id:'b'});
});


test('settings refresh preserves dirty scalar and array fields but updates untouched values', () => {
  assert.deepEqual(reconcileAdminDraft(
    {timeout:'60',headlines:['edited'],roles:['unchanged']},
    {timeout:'30',headlines:['old'],roles:['unchanged']},
    {timeout:'90',headlines:['new'],roles:['updated']},
  ),{timeout:'60',headlines:['edited'],roles:['updated']});
});

test('placeholder reuse is limited to another page in the exact same filter scope', () => {
  const data={rows:[1]};
  const previous={queryKey:['admin','attendance','2026-12-05','',1]};
  assert.equal(matchingPagePlaceholder(data,previous,['admin','attendance','2026-12-05','',2],4),data);
  assert.equal(matchingPagePlaceholder(data,previous,['admin','attendance','2026-12-06','',2],4),undefined);
  assert.equal(matchingPagePlaceholder(data,previous,['admin','attendance','2026-12-05','other',2],4),undefined);
  assert.equal(matchingPagePlaceholder(data,undefined,['admin','attendance','2026-12-05','',2],4),undefined);
});
