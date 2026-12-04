import React from 'react'
import { BrowserRouter as Router, Routes, Route, Navigate, useLocation } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { AuthProvider } from './contexts/AuthContext'
import { ThemeProvider } from './contexts/ThemeContext'
import { ProtectedRoute } from './components/ProtectedRoute'
import Login from './pages/Login'



























































































import { Toaster } from 'react-hot-toast'
import Offline from './pages/Offline'
import UpdateOverlay from './components/UpdateOverlay'
import OrientationPageGate from './components/OrientationPageGate'
import PageLoader from './components/PageLoader'


// Keep the public entry light; load each protected route and its layout only on demand.
const ChangePassword = React.lazy(() => import('./pages/ChangePassword'))
const ForgotPassword = React.lazy(() => import('./pages/ForgotPassword'))
const ResetPassword = React.lazy(() => import('./pages/ResetPassword'))
const AdminDashboard = React.lazy(() => import('./pages/AdminDashboard'))
const EmployeeDashboard = React.lazy(() => import('./pages/EmployeeDashboard'))
const EmployeeLayout = React.lazy(() => import('./components/EmployeeLayout'))
const EmployeeAttendance = React.lazy(() => import('./pages/EmployeeAttendance'))
const EmployeeHolidays = React.lazy(() => import('./pages/EmployeeHolidays'))
const EmployeeLeaves = React.lazy(() => import('./pages/EmployeeLeaves'))
const ApplyMobileLeave = React.lazy(() => import('./pages/ApplyMobileLeave'))
const EmployeePayroll = React.lazy(() => import('./pages/EmployeePayroll'))
const EmployeeProfile = React.lazy(() => import('./pages/EmployeeProfile'))
const EmployeePerformance = React.lazy(() => import('./pages/EmployeePerformance'))
const EmployeeExpenses = React.lazy(() => import('./pages/EmployeeExpenses'))
const EditProfile = React.lazy(() => import('./pages/EditProfile'))
const EmployeeMobileMap = React.lazy(() => import('./pages/EmployeeMobileMap'))
const EmployeeMobileCamera = React.lazy(() => import('./pages/EmployeeMobileCamera'))
const EmployeeMobileBirthdays = React.lazy(() => import('./pages/EmployeeMobileBirthdays'))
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
const AssessmentManagement = React.lazy(() => import('./pages/AssessmentManagement'))
const DepartmentQuestionBank = React.lazy(() => import('./pages/DepartmentQuestionBank'))
const AssessmentCreate = React.lazy(() => import('./pages/AssessmentCreate'))
const AssessmentResults = React.lazy(() => import('./pages/AssessmentResults'))
const AdminLayout = React.lazy(() => import('./components/AdminLayout'))
const AdminEmployees = React.lazy(() => import('./pages/AdminEmployees'))
const AdminDirectory = React.lazy(() => import('./pages/AdminDirectory'))
const AdminEmployeeView = React.lazy(() => import('./pages/AdminEmployeeView'))
const AdminEmployeeCreate = React.lazy(() => import('./pages/AdminEmployeeCreate'))
const AdminEmployeeEdit = React.lazy(() => import('./pages/AdminEmployeeEdit'))
const AdminEmployeeSettings = React.lazy(() => import('./pages/AdminEmployeeSettings'))
const AdminAttendance = React.lazy(() => import('./pages/AdminAttendance'))
const AdminAttendanceConfig = React.lazy(() => import('./pages/AdminAttendanceConfig'))
const AdminAttendanceRegularize = React.lazy(() => import('./pages/AdminAttendanceRegularize'))
const AdminAttendanceLocation = React.lazy(() => import('./pages/AdminAttendanceLocation'))
const AdminLeaves = React.lazy(() => import('./pages/AdminLeaves'))
const AdminPayroll = React.lazy(() => import('./pages/AdminPayroll'))
const AdminBulkPayroll = React.lazy(() => import('./pages/AdminBulkPayroll'))
const AdminFeatureAccess = React.lazy(() => import('./pages/AdminFeatureAccess'))
const AdminAuditLogs = React.lazy(() => import('./pages/AdminAuditLogs'))
const AdminAssets = React.lazy(() => import('./pages/AdminAssets'))
const AdminHolidays = React.lazy(() => import('./pages/AdminHolidays'))
const AdminHolidaysArchive = React.lazy(() => import('./pages/AdminHolidaysArchive'))
const AdminVerifyDocuments = React.lazy(() => import('./pages/AdminVerifyDocuments'))
const AdminSettings = React.lazy(() => import('./pages/AdminSettings'))
const AdminEmailTemplates = React.lazy(() => import('./pages/AdminEmailTemplates'))
const AdminPerformance = React.lazy(() => import('./pages/AdminPerformance'))
const AdminExpenses = React.lazy(() => import('./pages/AdminExpenses'))
const AdminReports = React.lazy(() => import('./pages/AdminReports'))
const AdminRecruitment = React.lazy(() => import('./pages/AdminRecruitment'))
const EmployeeAssessments = React.lazy(() => import('./pages/EmployeeAssessments'))
const EmployeeAssessmentInstructions = React.lazy(() => import('./pages/EmployeeAssessmentInstructions'))
const EmployeeAssessmentEngine = React.lazy(() => import('./pages/EmployeeAssessmentEngine'))
const EmployeeAssessmentResult = React.lazy(() => import('./pages/EmployeeAssessmentResult'))
const AdminTrainingVideos = React.lazy(() => import('./pages/AdminTrainingVideos'))
const EmployeeTrainingVideos = React.lazy(() => import('./pages/EmployeeTrainingVideos'))
const CandidateLogin = React.lazy(() => import('./pages/CandidateLogin'))
const CandidateActivate = React.lazy(() => import('./pages/CandidateActivate'))
const CandidateLayout = React.lazy(() => import('./components/CandidateLayout'))
const CandidateDashboard = React.lazy(() => import('./pages/CandidateDashboard'))
const CandidateJobs = React.lazy(() => import('./pages/CandidateJobs'))
const CandidateApplications = React.lazy(() => import('./pages/CandidateApplications'))
const CandidateProfile = React.lazy(() => import('./pages/CandidateProfile'))
const CandidateDocuments = React.lazy(() => import('./pages/CandidateDocuments'))
const NotFound = React.lazy(() => import('./pages/NotFound'))

class RouteLoadBoundary extends React.Component {
  state = { failed: false }
  static getDerivedStateFromError() { return { failed: true } }
  componentDidUpdate(prevProps) {
    if (this.state.failed && prevProps.resetKey !== this.props.resetKey) this.setState({ failed: false })
  }
  render() {
    if (this.state.failed) return (
      <div role="alert" className="min-h-[50vh] flex flex-col items-center justify-center gap-4 p-6 text-center text-[var(--text)]">
        <p>This page could not be loaded. Please try again. Reloading may discard unsaved changes.</p>
        <button type="button" className="rounded-xl bg-[var(--text)] px-4 py-2 text-[var(--surface)]" onClick={() => window.location.reload()}>Reload page</button>
      </div>
    )
    return this.props.children
  }
}
function RouteContent({ children }) {
  const { pathname } = useLocation()
  return <RouteLoadBoundary resetKey={pathname}><React.Suspense fallback={<PageLoader />}>{children}</React.Suspense></RouteLoadBoundary>
}

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 5 * 60 * 1000,       // 5 minutes — data is "fresh" for this long
      gcTime: 5 * 60 * 1000,       // In-memory only; no private data persisted
      refetchOnWindowFocus: true,       // silently refresh when user returns to tab
      refetchOnReconnect: true,         // silently refresh after network reconnect
      refetchOnMount: 'always',         // silently refresh on every navigation mount
      retry: 1,                         // retry failed requests once
    },
  },
})
// Opt in only reviewed query families; retain immediate remount fetching for
// all other workflows until their mutation/invalidation contracts are audited.
queryClient.setQueryDefaults(['employee', 'profile'], { staleTime: 60_000, refetchOnMount: true, refetchOnWindowFocus: 'always' })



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
