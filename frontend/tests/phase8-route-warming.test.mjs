import {test} from 'node:test';
import assert from 'node:assert/strict';
// Source module contains extensionless dynamic JSX imports; only test pure route selection.
import { getWarmRouteNames, routeLoaders } from '../src/api/routeModules.js';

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
