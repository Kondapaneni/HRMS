import React from 'react'
import { BrowserRouter as Router, Routes, Route, Navigate, useLocation } from 'react-router-dom'
import { QueryClientProvider } from '@tanstack/react-query'
import { createQueryClient } from './api/queryClient'
import { routeLoaders } from './api/routeModules'
import { AuthProvider } from './contexts/AuthContext'
import { ThemeProvider } from './contexts/ThemeContext'
import { ProtectedRoute } from './components/ProtectedRoute'
import Login from './pages/Login'

import { Toaster } from 'react-hot-toast'
import Offline from './pages/Offline'
import UpdateOverlay from './components/UpdateOverlay'
import OrientationPageGate from './components/OrientationPageGate'
import PageLoader from './components/PageLoader'
import SystemNotice from './components/SystemNotice'
import SystemPage from './components/SystemPage'

// Keep the public entry light; load each protected route and its layout only on demand.
const ChangePassword = React.lazy(routeLoaders.ChangePassword)
const ForgotPassword = React.lazy(() => import('./pages/ForgotPassword'))
const ResetPassword = React.lazy(() => import('./pages/ResetPassword'))
const AdminDashboard = React.lazy(routeLoaders.AdminDashboard)
const EmployeeDashboard = React.lazy(routeLoaders.EmployeeDashboard)
const EmployeeLayout = React.lazy(routeLoaders.EmployeeLayout)
const EmployeeAttendance = React.lazy(routeLoaders.EmployeeAttendance)
const EmployeeHolidays = React.lazy(routeLoaders.EmployeeHolidays)
const EmployeeLeaves = React.lazy(routeLoaders.EmployeeLeaves)
const ApplyMobileLeave = React.lazy(routeLoaders.ApplyMobileLeave)
const EmployeePayroll = React.lazy(routeLoaders.EmployeePayroll)
const EmployeeProfile = React.lazy(routeLoaders.EmployeeProfile)
const EmployeePerformance = React.lazy(routeLoaders.EmployeePerformance)
const EmployeeExpenses = React.lazy(routeLoaders.EmployeeExpenses)
const EditProfile = React.lazy(routeLoaders.EditProfile)
const EmployeeMobileMap = React.lazy(() => import('./pages/EmployeeMobileMap'))
const EmployeeMobileCamera = React.lazy(() => import('./pages/EmployeeMobileCamera'))
const EmployeeMobileBirthdays = React.lazy(routeLoaders.EmployeeMobileBirthdays)
const OriginationLoansLayout = React.lazy(() => import('./components/OriginationLoansLayout'))
const OriginationSalesLayout = React.lazy(() => import('./components/OriginationSalesLayout'))
const OriginationSaleDashboard = React.lazy(() => import('./pages/OriginationSaleDashboard'))
const OriginationSaleLeadsList = React.lazy(() => import('./pages/OriginationSaleLeadsList'))
const OriginationMobileSaleAddLead = React.lazy(() => import('./pages/OriginationMobileSaleAddLead'))
const OriginationMobileSaleLeadDetails = React.lazy(() => import('./pages/OriginationMobileSaleLeadDetails'))
const OriginationLoanDashboard = React.lazy(() => import('./pages/OriginationLoanDashboard'))
const OriginationLoanLeadsList = React.lazy(() => import('./pages/OriginationLoanLeadsList'))
const OriginationMobileLoanAddLead = React.lazy(() => import('./pages/OriginationMobileLoanAddLead'))
const OriginationMobileLoanLeadDetails = React.lazy(() => import('./pages/OriginationMobileLoanLeadDetails'))
const OriginationMobileLoanMemberDetails = React.lazy(() => import('./pages/OriginationMobileLoanMemberDetails'))
const OriginationLoanMembersList = React.lazy(() => import('./pages/OriginationLoanMembersList'))
const OriginationSaleMembersList = React.lazy(() => import('./pages/OriginationSaleMembersList'))
const OriginationMobileSaleMemberDetails = React.lazy(() => import('./pages/OriginationMobileSaleMemberDetails'))
const OriginationSaleForms = React.lazy(() => import('./pages/OriginationSaleForms'))
const OriginationLoanApplicationsList = React.lazy(() => import('./pages/OriginationLoanApplicationsList'))
const OriginationLoanForms = React.lazy(() => import('./pages/OriginationLoanForms'))
const OriginationLoanViewApplication = React.lazy(() => import('./pages/OriginationLoanViewApplication'))
const OriginationActivities = React.lazy(() => import('./pages/OriginationActivities'))
const BranchOperationsLayout = React.lazy(() => import('./components/BranchOperationsLayout'))
const BranchOperationsDashboard = React.lazy(() => import('./pages/BranchOperationsDashboard'))
const BranchOperationsLeads = React.lazy(() => import('./pages/BranchOperationsLeads'))
const BranchOperationsLoansApplicationsList = React.lazy(() => import('./pages/BranchOperationsLoansApplicationsList'))
const BranchOperationsLoansViewApplication = React.lazy(() => import('./pages/BranchOperationsLoansViewApplication'))
const BranchOperationsLoansEditApplication = React.lazy(() => import('./pages/BranchOperationsLoansEditApplication'))
const AssessmentManagement = React.lazy(routeLoaders.AssessmentManagement)
const DepartmentQuestionBank = React.lazy(routeLoaders.DepartmentQuestionBank)
const AssessmentCreate = React.lazy(routeLoaders.AssessmentCreate)
const AssessmentResults = React.lazy(routeLoaders.AssessmentResults)
const AdminLayout = React.lazy(routeLoaders.AdminLayout)
const AdminEmployees = React.lazy(routeLoaders.AdminEmployees)
const AdminDirectory = React.lazy(routeLoaders.AdminDirectory)
const AdminEmployeeView = React.lazy(routeLoaders.AdminEmployeeView)
const AdminEmployeeCreate = React.lazy(routeLoaders.AdminEmployeeCreate)
const AdminEmployeeEdit = React.lazy(routeLoaders.AdminEmployeeEdit)
const AdminEmployeeSettings = React.lazy(routeLoaders.AdminEmployeeSettings)
const AdminAttendance = React.lazy(routeLoaders.AdminAttendance)
const AdminAttendanceConfig = React.lazy(routeLoaders.AdminAttendanceConfig)
const AdminAttendanceRegularize = React.lazy(routeLoaders.AdminAttendanceRegularize)
const AdminAttendanceLocation = React.lazy(routeLoaders.AdminAttendanceLocation)
const AdminLeaves = React.lazy(routeLoaders.AdminLeaves)
const AdminPayroll = React.lazy(routeLoaders.AdminPayroll)
const AdminBulkPayroll = React.lazy(routeLoaders.AdminBulkPayroll)
const AdminFeatureAccess = React.lazy(routeLoaders.AdminFeatureAccess)
const AdminAuditLogs = React.lazy(routeLoaders.AdminAuditLogs)
const AdminAssets = React.lazy(routeLoaders.AdminAssets)
const AdminHolidays = React.lazy(routeLoaders.AdminHolidays)
const AdminHolidaysArchive = React.lazy(routeLoaders.AdminHolidaysArchive)
const AdminVerifyDocuments = React.lazy(routeLoaders.AdminVerifyDocuments)
const AdminSettings = React.lazy(routeLoaders.AdminSettings)
const AdminEmailTemplates = React.lazy(routeLoaders.AdminEmailTemplates)
const AdminPerformance = React.lazy(routeLoaders.AdminPerformance)
const AdminExpenses = React.lazy(routeLoaders.AdminExpenses)
const AdminReports = React.lazy(routeLoaders.AdminReports)
const AdminRecruitment = React.lazy(routeLoaders.AdminRecruitment)
const EmployeeAssessments = React.lazy(routeLoaders.EmployeeAssessments)
const EmployeeAssessmentInstructions = React.lazy(routeLoaders.EmployeeAssessmentInstructions)
const EmployeeAssessmentEngine = React.lazy(routeLoaders.EmployeeAssessmentEngine)
const EmployeeAssessmentResult = React.lazy(routeLoaders.EmployeeAssessmentResult)
const AdminTrainingVideos = React.lazy(routeLoaders.AdminTrainingVideos)
const EmployeeTrainingVideos = React.lazy(routeLoaders.EmployeeTrainingVideos)
const CandidateLogin = React.lazy(() => import('./pages/CandidateLogin'))
const CandidateActivate = React.lazy(() => import('./pages/CandidateActivate'))
const CandidateLayout = React.lazy(routeLoaders.CandidateLayout)
const CandidateDashboard = React.lazy(routeLoaders.CandidateDashboard)
const CandidateJobs = React.lazy(routeLoaders.CandidateJobs)
const CandidateApplications = React.lazy(routeLoaders.CandidateApplications)
const CandidateProfile = React.lazy(routeLoaders.CandidateProfile)
const CandidateDocuments = React.lazy(routeLoaders.CandidateDocuments)
const NotFound = React.lazy(() => import('./pages/NotFound'))

class RouteLoadBoundary extends React.Component {
  state = { failed: false }
  static getDerivedStateFromError() { return { failed: true } }
  componentDidUpdate(prevProps) {
    if (this.state.failed && prevProps.resetKey !== this.props.resetKey) this.setState({ failed: false })
  }
  render() {
    if (this.state.failed) return (
      <div role="alert" className="system-inline-error">
        <SystemNotice status="500" hint="Reloading may discard unsaved changes. If the issue continues, contact HR Admin." />
      </div>
    )
    return this.props.children
  }
}
function RouteContent({ children }) {
  const { pathname } = useLocation()
  return <RouteLoadBoundary resetKey={pathname}><React.Suspense fallback={<PageLoader />}>{children}</React.Suspense></RouteLoadBoundary>
}

const queryClient = createQueryClient()

/**
 * Route role definitions — must mirror the backend require_role() calls.
 * Role is always sourced from the database via /auth/me; these arrays are
 * UX guards only. The backend is the authoritative enforcement point.
 */
const ADMIN_DASHBOARD_ROLES = ['admin']
const EMPLOYEE_DASHBOARD_ROLES = ['employee', 'hr', 'manager']
const CANDIDATE_DASHBOARD_ROLES = ['candidate']

function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <Router>

        <AuthProvider>
          <ThemeProvider>

            <OrientationPageGate>
            <UpdateOverlay />
            <Offline />
            <Toaster
            position="top-right"
            containerStyle={{ zIndex: 9999999 }}
            toastOptions={{
              className: 'bg-[var(--surface)] text-[var(--text)] border border-[var(--line)] shadow-[var(--shadow-modal)] rounded-[14px] text-[13px] font-medium',
              duration: 4000,
              success: {
                iconTheme: {
                  primary: '#1F9D55',
                  secondary: '#FFFFFF',
                },
              },
              error: {
                iconTheme: {
                  primary: '#D64550',
                  secondary: '#FFFFFF',
                },
              },
            }}
          />
          <Routes>
            <Route path="/" element={<Login />} />
            <Route path="/login" element={<Login />} />
            <Route path="/candidate/login" element={<RouteContent><CandidateLogin /></RouteContent>} />
            <Route path="/candidate/activate" element={<RouteContent><CandidateActivate /></RouteContent>} />
            <Route path="/forgot-password" element={<RouteContent><ForgotPassword /></RouteContent>} />
            <Route path="/reset-password" element={<RouteContent><ResetPassword /></RouteContent>} />
            <Route
              path="/change-password"
              element={
                <ProtectedRoute allowedRoles={['admin', 'employee', 'hr', 'manager']}>
                  <RouteContent><ChangePassword /></RouteContent>
                </ProtectedRoute>
              }
            />
            <Route
              path="/admin"
              element={
                <ProtectedRoute allowedRoles={[...ADMIN_DASHBOARD_ROLES, ...EMPLOYEE_DASHBOARD_ROLES]}>
                  <RouteContent><AdminLayout /></RouteContent>
                </ProtectedRoute>
              }
            >
              <Route index element={<RouteContent><AdminDashboard /></RouteContent>} />
              <Route path="employees" element={<RouteContent><AdminEmployees /></RouteContent>} />
              <Route path="directory" element={<RouteContent><AdminDirectory /></RouteContent>} />
              <Route path="employees/new" element={<RouteContent><AdminEmployeeCreate /></RouteContent>} />
              <Route path="employees/:id" element={<RouteContent><AdminEmployeeView /></RouteContent>} />
              <Route path="employees/:id/edit" element={<RouteContent><AdminEmployeeEdit /></RouteContent>} />
              <Route path="employees/:id/settings" element={<RouteContent><AdminEmployeeSettings /></RouteContent>} />
              <Route path="attendance" element={<RouteContent><AdminAttendance /></RouteContent>} />
              <Route path="attendance/config" element={<RouteContent><AdminAttendanceConfig /></RouteContent>} />
              <Route path="attendance/regularize" element={<RouteContent><AdminAttendanceRegularize /></RouteContent>} />
              <Route path="attendance/location" element={<RouteContent><AdminAttendanceLocation /></RouteContent>} />
              <Route path="leaves" element={<RouteContent><AdminLeaves /></RouteContent>} />
              <Route path="payroll" element={<RouteContent><AdminPayroll /></RouteContent>} />
              <Route path="payroll/bulk" element={<RouteContent><AdminBulkPayroll /></RouteContent>} />
              <Route path="feature-access" element={<RouteContent><AdminFeatureAccess /></RouteContent>} />
              <Route path="audit-logs" element={<RouteContent><AdminAuditLogs /></RouteContent>} />
              <Route path="assets" element={<RouteContent><AdminAssets /></RouteContent>} />
              <Route path="expenses" element={<RouteContent><AdminExpenses /></RouteContent>} />
              <Route path="reports" element={<RouteContent><AdminReports /></RouteContent>} />
              <Route path="holidays" element={<RouteContent><AdminHolidays /></RouteContent>} />
              <Route path="holidays/archive" element={<RouteContent><AdminHolidaysArchive /></RouteContent>} />
              <Route path="email-templates" element={<RouteContent><AdminEmailTemplates /></RouteContent>} />
              <Route path="settings" element={<RouteContent><AdminSettings /></RouteContent>} />
              <Route path="performance" element={<RouteContent><AdminPerformance /></RouteContent>} />
              <Route path="recruitment" element={<RouteContent><AdminRecruitment /></RouteContent>} />
              <Route path="recruitment/verify-documents/:id" element={<RouteContent><AdminVerifyDocuments /></RouteContent>} />

              {/* Assessment Hub Routes */}
              <Route path="assessments" element={<Navigate to="/admin/assessments/questions" replace />} />
              <Route path="assessments/questions" element={<RouteContent><DepartmentQuestionBank /></RouteContent>} />
              <Route path="assessments/management" element={<RouteContent><AssessmentManagement /></RouteContent>} />
              <Route path="assessments/rules" element={<Navigate to="/admin/assessments/management" replace />} />
              <Route path="assessments/create" element={<RouteContent><AssessmentCreate /></RouteContent>} />
              <Route path="assessments/edit/:id" element={<RouteContent><AssessmentCreate /></RouteContent>} />
              <Route path="assessments/results" element={<RouteContent><AssessmentResults /></RouteContent>} />
              <Route path="assessments/training" element={<RouteContent><AdminTrainingVideos /></RouteContent>} />
            </Route>
            <Route
              path="/employee"
              element={
                <ProtectedRoute allowedRoles={EMPLOYEE_DASHBOARD_ROLES}>
                  <RouteContent><EmployeeLayout /></RouteContent>
                </ProtectedRoute>
              }
            >
              <Route index element={<RouteContent><EmployeeDashboard /></RouteContent>} />
              <Route path="attendance" element={<RouteContent><EmployeeAttendance /></RouteContent>} />
              <Route path="holidays" element={<RouteContent><EmployeeHolidays /></RouteContent>} />
              <Route path="leaves" element={<RouteContent><EmployeeLeaves /></RouteContent>} />
              <Route path="leaves/apply" element={<RouteContent><ApplyMobileLeave /></RouteContent>} />
              <Route path="expenses" element={<RouteContent><EmployeeExpenses /></RouteContent>} />
              <Route path="payroll" element={<RouteContent><EmployeePayroll /></RouteContent>} />
              <Route path="performance" element={<RouteContent><EmployeePerformance /></RouteContent>} />
              <Route path="assessments" element={<RouteContent><EmployeeAssessments /></RouteContent>} />
              <Route path="assessments/instructions" element={<RouteContent><EmployeeAssessmentInstructions /></RouteContent>} />
              <Route path="training" element={<RouteContent><EmployeeTrainingVideos /></RouteContent>} />
              <Route path="birthdays" element={<RouteContent><EmployeeMobileBirthdays /></RouteContent>} />
              <Route path="profile" element={<RouteContent><EmployeeProfile /></RouteContent>} />
              <Route path="profile/edit" element={<RouteContent><EditProfile /></RouteContent>} />
            </Route>

            {/* Fullscreen Exam Routes (no sidebar/header) */}
            <Route
              path="/employee/assessments/session"
              element={
                <ProtectedRoute allowedRoles={EMPLOYEE_DASHBOARD_ROLES}>
                  <RouteContent><EmployeeAssessmentEngine /></RouteContent>
                </ProtectedRoute>
              }
            />
            <Route
              path="/employee/assessments/result"
              element={
                <ProtectedRoute allowedRoles={EMPLOYEE_DASHBOARD_ROLES}>
                  <RouteContent><EmployeeAssessmentResult /></RouteContent>
                </ProtectedRoute>
              }
            />

            {/* Origination Loans Workspace (Employee Only) */}
            <Route
              path="/employee/loans"
              element={
                <ProtectedRoute allowedRoles={EMPLOYEE_DASHBOARD_ROLES}>
                  <RouteContent><OriginationLoansLayout /></RouteContent>
                </ProtectedRoute>
              }
            >
              <Route path="origination" element={<RouteContent><OriginationLoanDashboard /></RouteContent>} />
              <Route path="origination/leads" element={<RouteContent><OriginationLoanLeadsList /></RouteContent>} />
              <Route path="origination/leads/add" element={<RouteContent><OriginationMobileLoanAddLead /></RouteContent>} />
              <Route path="origination/leads/details" element={<RouteContent><OriginationMobileLoanLeadDetails /></RouteContent>} />
              <Route path="origination/members" element={<RouteContent><OriginationLoanMembersList /></RouteContent>} />
              <Route path="origination/members/details" element={<RouteContent><OriginationMobileLoanMemberDetails /></RouteContent>} />
              <Route path="origination/applications" element={<RouteContent><OriginationLoanApplicationsList /></RouteContent>} />
              <Route path="origination/activities" element={<RouteContent><OriginationActivities /></RouteContent>} />
              <Route path="form" element={<RouteContent><OriginationLoanForms /></RouteContent>} />
              <Route path="view-application" element={<RouteContent><OriginationLoanViewApplication /></RouteContent>} />
            </Route>

            {/* Origination Sales Workspace (Employee Only) */}
            <Route
              path="/employee/sales"
              element={
                <ProtectedRoute allowedRoles={EMPLOYEE_DASHBOARD_ROLES}>
                  <RouteContent><OriginationSalesLayout /></RouteContent>
                </ProtectedRoute>
              }
            >
              <Route path="origination" element={<RouteContent><OriginationSaleDashboard /></RouteContent>} />
              <Route path="origination/leads" element={<RouteContent><OriginationSaleLeadsList /></RouteContent>} />
              <Route path="origination/leads/add" element={<RouteContent><OriginationMobileSaleAddLead /></RouteContent>} />
              <Route path="origination/leads/details" element={<RouteContent><OriginationMobileSaleLeadDetails /></RouteContent>} />
              <Route path="origination/members" element={<RouteContent><OriginationSaleMembersList /></RouteContent>} />
              <Route path="origination/members/details" element={<RouteContent><OriginationMobileSaleMemberDetails /></RouteContent>} />
              <Route path="origination/activities" element={<RouteContent><OriginationActivities /></RouteContent>} />
              <Route path="form" element={<RouteContent><OriginationSaleForms /></RouteContent>} />
            </Route>

            {/* Branch Operations Workspace (Employee Only) */}
            <Route
              path="/employee/branch-operations"
              element={
                <ProtectedRoute allowedRoles={EMPLOYEE_DASHBOARD_ROLES}>
                  <RouteContent><BranchOperationsLayout /></RouteContent>
                </ProtectedRoute>
              }
            >
              <Route index element={<RouteContent><BranchOperationsDashboard /></RouteContent>} />
              <Route path="dashboard" element={<RouteContent><BranchOperationsDashboard /></RouteContent>} />
              <Route path="leads" element={<RouteContent><BranchOperationsLeads /></RouteContent>} />
              <Route path="activities" element={<RouteContent><OriginationActivities /></RouteContent>} />
              <Route path="loans-applications" element={<RouteContent><BranchOperationsLoansApplicationsList /></RouteContent>} />
              <Route path="loans-view-applications" element={<RouteContent><BranchOperationsLoansViewApplication /></RouteContent>} />
              <Route path="loans-edit-application" element={<RouteContent><BranchOperationsLoansEditApplication /></RouteContent>} />
            </Route>

            <Route
              path="/employee/attendance/map"
              element={
                <ProtectedRoute allowedRoles={EMPLOYEE_DASHBOARD_ROLES}>
                  <RouteContent><EmployeeMobileMap /></RouteContent>
                </ProtectedRoute>
              }
            />
            <Route
              path="/employee/attendance/camera"
              element={
                <ProtectedRoute allowedRoles={EMPLOYEE_DASHBOARD_ROLES}>
                  <RouteContent><EmployeeMobileCamera /></RouteContent>
                </ProtectedRoute>
              }
            />
            <Route
              path="/employee/mobile/holidays"
              element={<Navigate to="/employee/holidays" replace />}
            />
            <Route
              path="/employee/mobile/birthdays"
              element={<Navigate to="/employee/birthdays" replace />}
            />
            <Route
              path="/employee/mobile/applyleave"
              element={<Navigate to="/employee/leaves/apply" replace />}
            />
            {/* Candidate Portal Routes */}
            <Route
              path="/candidate"
              element={
                <ProtectedRoute allowedRoles={CANDIDATE_DASHBOARD_ROLES}>
                  <RouteContent><CandidateLayout /></RouteContent>
                </ProtectedRoute>
              }
            >
              <Route path="dashboard" element={<RouteContent><CandidateDashboard /></RouteContent>} />
              <Route path="jobs" element={<RouteContent><CandidateJobs /></RouteContent>} />
              <Route path="applications" element={<RouteContent><CandidateApplications /></RouteContent>} />
              <Route path="profile" element={<RouteContent><CandidateProfile /></RouteContent>} />
            </Route>

            {/* Dedicated Full Page Candidate Documents Route */}
            <Route
              path="/candidate/documents"
              element={
                <ProtectedRoute allowedRoles={CANDIDATE_DASHBOARD_ROLES}>
                  <RouteContent><CandidateDocuments /></RouteContent>
                </ProtectedRoute>
              }
            />

            {/* Status views do not replace existing authentication/API guards. */}
            <Route path="/401" element={<SystemPage status="401" />} />
            <Route path="/403" element={<SystemPage status="403" />} />
            <Route path="/404" element={<SystemPage status="404" />} />
            <Route path="/500" element={<SystemPage status="500" />} />
            <Route path="/503" element={<SystemPage status="503" />} />
            {/* Catch-all 404 Route */}
            <Route path="*" element={<RouteContent><NotFound /></RouteContent>} />
          </Routes>
            </OrientationPageGate>
          </ThemeProvider>
        </AuthProvider>
      </Router>
    </QueryClientProvider>
  )
}

export default App
