import { matchRoutes } from 'react-router-dom'

// Code-only imports. Never start a private API request or bypass ProtectedRoute.
const imports = {
  AdminDashboard: () => import('../pages/AdminDashboard'),
  AdminEmployees: () => import('../pages/AdminEmployees'),
  AdminDirectory: () => import('../pages/AdminDirectory'),
  AdminEmployeeCreate: () => import('../pages/AdminEmployeeCreate'),
  AdminEmployeeView: () => import('../pages/AdminEmployeeView'),
  AdminEmployeeEdit: () => import('../pages/AdminEmployeeEdit'),
  AdminEmployeeSettings: () => import('../pages/AdminEmployeeSettings'),
  AdminAttendance: () => import('../pages/AdminAttendance'),
  AdminAttendanceConfig: () => import('../pages/AdminAttendanceConfig'),
  AdminAttendanceRegularize: () => import('../pages/AdminAttendanceRegularize'),
  AdminAttendanceLocation: () => import('../pages/AdminAttendanceLocation'),
  AdminLeaves: () => import('../pages/AdminLeaves'),
  AdminPayroll: () => import('../pages/AdminPayroll'),
  AdminBulkPayroll: () => import('../pages/AdminBulkPayroll'),
  AdminFeatureAccess: () => import('../pages/AdminFeatureAccess'),
  AdminAuditLogs: () => import('../pages/AdminAuditLogs'),
  AdminAssets: () => import('../pages/AdminAssets'),
  AdminExpenses: () => import('../pages/AdminExpenses'),
  AdminReports: () => import('../pages/AdminReports'),
  AdminHolidays: () => import('../pages/AdminHolidays'),
  AdminHolidaysArchive: () => import('../pages/AdminHolidaysArchive'),
  AdminEmailTemplates: () => import('../pages/AdminEmailTemplates'),
  AdminSettings: () => import('../pages/AdminSettings'),
  AdminPerformance: () => import('../pages/AdminPerformance'),
  AdminRecruitment: () => import('../pages/AdminRecruitment'),
  AdminVerifyDocuments: () => import('../pages/AdminVerifyDocuments'),
  DepartmentQuestionBank: () => import('../pages/DepartmentQuestionBank'),
  AssessmentManagement: () => import('../pages/AssessmentManagement'),
  AssessmentCreate: () => import('../pages/AssessmentCreate'),
  AssessmentResults: () => import('../pages/AssessmentResults'),
  AdminTrainingVideos: () => import('../pages/AdminTrainingVideos'),
  EmployeeDashboard: () => import('../pages/EmployeeDashboard'),
  EmployeeAttendance: () => import('../pages/EmployeeAttendance'),
  EmployeeHolidays: () => import('../pages/EmployeeHolidays'),
  EmployeeLeaves: () => import('../pages/EmployeeLeaves'),
  ApplyMobileLeave: () => import('../pages/ApplyMobileLeave'),
  EmployeeExpenses: () => import('../pages/EmployeeExpenses'),
  EmployeePayroll: () => import('../pages/EmployeePayroll'),
  EmployeePerformance: () => import('../pages/EmployeePerformance'),
  EmployeeAssessments: () => import('../pages/EmployeeAssessments'),
  EmployeeAssessmentInstructions: () => import('../pages/EmployeeAssessmentInstructions'),
  EmployeeAssessmentEngine: () => import('../pages/EmployeeAssessmentEngine'),
  EmployeeAssessmentResult: () => import('../pages/EmployeeAssessmentResult'),
  EmployeeTrainingVideos: () => import('../pages/EmployeeTrainingVideos'),
  EmployeeMobileBirthdays: () => import('../pages/EmployeeMobileBirthdays'),
  EmployeeProfile: () => import('../pages/EmployeeProfile'),
  EditProfile: () => import('../pages/EditProfile'),
  CandidateDashboard: () => import('../pages/CandidateDashboard'),
  CandidateJobs: () => import('../pages/CandidateJobs'),
  CandidateApplications: () => import('../pages/CandidateApplications'),
  CandidateProfile: () => import('../pages/CandidateProfile'),
  CandidateDocuments: () => import('../pages/CandidateDocuments'),
  AdminLayout: () => import('../components/AdminLayout'),
  EmployeeLayout: () => import('../components/EmployeeLayout'),
  CandidateLayout: () => import('../components/CandidateLayout'),
  ChangePassword: () => import('../pages/ChangePassword')
}
/**
 * React.lazy accepts a promise or thenable. A completed warm-up must be
 * available synchronously to its first render, otherwise even an already
 * fulfilled native import promise briefly suspends and may add a fallback frame.
 * Share a single in-flight import and allow retry if optional warming fails.
 */
export function createWarmLoader(importModule) {
  let pending;
  let loaded;
  return function load() {
    if (loaded) return { then(resolve) { resolve(loaded); } };
    if (!pending) {
      pending = Promise.resolve().then(importModule).then(
        module => { loaded = module; return module; },
        error => { pending = undefined; throw error; }
      );
    }
    return pending;
  };
}

export const routeLoaders = Object.fromEntries(
  Object.entries(imports).map(([name, importer]) => [name, createWarmLoader(importer)])
);
const routes = {
  "admin": {
    "": "AdminDashboard",
    "employees": "AdminEmployees",
    "directory": "AdminDirectory",
    "employees/new": "AdminEmployeeCreate",
    "employees/:id": "AdminEmployeeView",
    "employees/:id/edit": "AdminEmployeeEdit",
    "employees/:id/settings": "AdminEmployeeSettings",
    "attendance": "AdminAttendance",
    "attendance/config": "AdminAttendanceConfig",
    "attendance/regularize": "AdminAttendanceRegularize",
    "attendance/location": "AdminAttendanceLocation",
    "leaves": "AdminLeaves",
    "payroll": "AdminPayroll",
    "payroll/bulk": "AdminBulkPayroll",
    "feature-access": "AdminFeatureAccess",
    "audit-logs": "AdminAuditLogs",
    "assets": "AdminAssets",
    "expenses": "AdminExpenses",
    "reports": "AdminReports",
    "holidays": "AdminHolidays",
    "holidays/archive": "AdminHolidaysArchive",
    "email-templates": "AdminEmailTemplates",
    "settings": "AdminSettings",
    "performance": "AdminPerformance",
    "recruitment": "AdminRecruitment",
    "recruitment/verify-documents/:id": "AdminVerifyDocuments",
    "assessments/questions": "DepartmentQuestionBank",
    "assessments/management": "AssessmentManagement",
    "assessments/create": "AssessmentCreate",
    "assessments/edit/:id": "AssessmentCreate",
    "assessments/results": "AssessmentResults",
    "assessments/training": "AdminTrainingVideos"
  },
  "employee": {
    "": "EmployeeDashboard",
    "attendance": "EmployeeAttendance",
    "holidays": "EmployeeHolidays",
    "leaves": "EmployeeLeaves",
    "leaves/apply": "ApplyMobileLeave",
    "expenses": "EmployeeExpenses",
    "payroll": "EmployeePayroll",
    "performance": "EmployeePerformance",
    "assessments": "EmployeeAssessments",
    "assessments/instructions": "EmployeeAssessmentInstructions",
    "assessments/session": "EmployeeAssessmentEngine",
    "assessments/result": "EmployeeAssessmentResult",
    "training": "EmployeeTrainingVideos",
    "birthdays": "EmployeeMobileBirthdays",
    "profile": "EmployeeProfile",
    "profile/edit": "EditProfile"
  },
  "candidate": {
    "": "CandidateDashboard",
    "dashboard": "CandidateDashboard",
    "jobs": "CandidateJobs",
    "applications": "CandidateApplications",
    "profile": "CandidateProfile",
    "documents": "CandidateDocuments"
  }
}
const layouts = { admin: 'AdminLayout', employee: 'EmployeeLayout', candidate: 'CandidateLayout' }
const publicPaths = new Set(['/', '/login', '/candidate/login'])

export function getWarmRouteNames(profile, pathname) {
  if (!profile || typeof pathname !== 'string') return []
  const group = profile.role === 'admin' ? 'admin' : profile.role === 'candidate' ? 'candidate' : ['employee','hr','manager'].includes(profile.role) ? 'employee' : null
  if (!group) return []
  if (profile.forcePasswordChange && group !== 'candidate') return ['ChangePassword']
  const target = publicPaths.has(pathname) ? '/' + group + (group === 'candidate' ? '/dashboard' : '') : pathname
  if (target === '/change-password' && group !== 'candidate') return ['ChangePassword']
  const config = Object.entries(routes[group]).map(([path,name]) => ({ path: '/' + group + (path ? '/' + path : ''), name }))
  const match = matchRoutes(config,target)?.[0]?.route
  if (!match) return []
  if (match.name === 'EmployeeAssessmentEngine' || match.name === 'EmployeeAssessmentResult') return [match.name]
  return [layouts[group], match.name]
}

export function warmAuthenticatedRoute(profile, pathname) {
  // Start both imports immediately while the existing auth splash is visible.
  // A failed optional warm-up is handled by the actual route error boundary.
  return Promise.allSettled(getWarmRouteNames(profile, pathname).map(name => routeLoaders[name]()))
}
