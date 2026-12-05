import {test} from 'node:test';
import assert from 'node:assert/strict';
// Source module contains extensionless dynamic JSX imports; only test pure route selection.
import { getWarmRouteNames, routeLoaders, createWarmLoader } from '../src/api/routeModules.js';

test('warm only code for authenticated destination and its layout',()=>{
  assert.deepEqual(getWarmRouteNames(null,'/admin/audit-logs'),[]);
  assert.deepEqual(getWarmRouteNames({role:'employee'},'/admin/audit-logs'),[]);
  assert.deepEqual(getWarmRouteNames({role:'admin'},'/admin/audit-logs'),['AdminLayout','AdminAuditLogs']);
  assert.deepEqual(getWarmRouteNames({role:'employee'},'/employee/profile'),['EmployeeLayout','EmployeeProfile']);
  assert.deepEqual(getWarmRouteNames({role:'admin'},'/admin/employees/new'),['AdminLayout','AdminEmployeeCreate']);
  assert.deepEqual(getWarmRouteNames({role:'admin'},'/admin/employees/abc/edit'),['AdminLayout','AdminEmployeeEdit']);
  assert.deepEqual(getWarmRouteNames({role:'employee'},'/login'),['EmployeeLayout','EmployeeDashboard']);
  assert.deepEqual(getWarmRouteNames({role:'candidate'},'/login'),['CandidateLayout','CandidateDashboard']);
  assert.deepEqual(getWarmRouteNames({role:'employee',forcePasswordChange:true},'/employee/profile'),['ChangePassword']);
  assert.deepEqual(getWarmRouteNames({role:'employee'},'/employee/assessments/session'),['EmployeeAssessmentEngine']);
  assert.deepEqual(getWarmRouteNames({role:'employee'},'/employee/loans/origination'),[]);
  assert.equal(typeof routeLoaders.EmployeeProfile,'function');
});

import React, { Suspense, lazy } from 'react';
import { renderToString } from 'react-dom/server';

test('prewarmed lazy route renders synchronously without displaying fallback',async()=>{
  let calls=0;
  const module={default:()=>React.createElement('p',null,'Route content')};
  const loader=createWarmLoader(async()=>{calls++;return module;});
  const pending=loader();
  assert.equal(loader(),pending,'parallel callers share in-flight import');
  await pending;
  const Page=lazy(loader);
  const html=renderToString(React.createElement(Suspense,{fallback:React.createElement('p',null,'Loading route')},React.createElement(Page)));
  assert.match(html,/Route content/);
  assert.doesNotMatch(html,/Loading route/);
  assert.equal(calls,1);
});

test('failed optional warming can retry before first lazy render',async()=>{
  let calls=0;
  const loader=createWarmLoader(async()=>{
    if(++calls===1)throw new Error('temporary import failure');
    return {default:()=>null};
  });
  await assert.rejects(loader(),/temporary import failure/);
  const module=await loader();
  assert.equal(typeof module.default,'function');
  assert.equal(calls,2);
});


test('specialized and delegated routes warm only permitted code', () => {
  assert.deepEqual(getWarmRouteNames({role:'employee',featureAccess:{canLoanOrigination:true}},'/employee/loans/origination/leads'),['OriginationLoansLayout','OriginationLoanLeadsList']);
  assert.deepEqual(getWarmRouteNames({role:'employee',featureAccess:{canLoanOrigination:true}},'/employee/sales/origination'),[]);
  assert.deepEqual(getWarmRouteNames({role:'manager',featureAccess:{canBranchOperations:true}},'/employee/branch-operations/loans-applications'),['BranchOperationsLayout','BranchOperationsLoansApplicationsList']);
  assert.deepEqual(getWarmRouteNames({role:'employee',featureAccess:{canLeave:true}},'/admin/leaves'),['AdminLayout','AdminLeaves']);
  assert.deepEqual(getWarmRouteNames({role:'employee',featureAccess:{canLeave:true}},'/admin/payroll'),[]);
  assert.deepEqual(getWarmRouteNames({role:'candidate',featureAccess:{canLoanOrigination:true}},'/employee/loans/origination'),[]);
});
