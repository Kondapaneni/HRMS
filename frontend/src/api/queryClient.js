import { QueryClient } from '@tanstack/react-query'
import { installInactiveCacheBudget, RETENTION } from './cacheBudget.js'
import { deviceCachePolicy } from './deviceCachePolicy.js'

export function createQueryClient(policy = deviceCachePolicy()) {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: {
        staleTime: 5 * 60 * 1000,
        gcTime: RETENTION.short,
        refetchOnWindowFocus: true,
        refetchOnReconnect: true,
        refetchOnMount: 'always',
        retry: (failureCount, error) => failureCount < 1 &&
          error?.code !== 'ERR_CANCELED' && ![401, 403].includes(error?.response?.status),
      },
    },
  })
  // Retention and freshness are independent. Only reviewed resources are
  // eligible for longer retention; private responses are never persisted.
  for (const [key, staleTime] of [
    [['employee', 'profile'], 60_000],
    [['employee', 'trainingVideos'], 60_000],
    [['employee', 'leaves'], 30_000],
    [['employee', 'attendance'], 30_000],
    [['employee', 'performance'], 60_000],
    [['employee', 'expenses'], 30_000],
    [['employee', 'holidays'], 60_000],
    [['employee', 'birthdays'], 60_000],
    [['candidate', 'profile'], 60_000],
  ]) {
    queryClient.setQueryDefaults(key, {
      gcTime: RETENTION.session, staleTime, refetchOnMount: true, refetchOnWindowFocus: 'always',
    })
  }
  queryClient.setQueryDefaults(['employee', 'payroll'], {
    gcTime: RETENTION.medium, staleTime: 60_000, refetchOnMount: true, refetchOnWindowFocus: 'always',
  })
  queryClient.setQueryDefaults(['employeeAssessments'], { staleTime: 30_000, refetchOnMount: true, refetchOnWindowFocus: 'always' })
  for (const [key, staleTime] of [
    [['candidate', 'dashboard'], 30_000],
    [['candidate', 'jobs_page'], 60_000],
    [['candidate', 'applications'], 30_000],
  ]) {
    queryClient.setQueryDefaults(key, { gcTime: RETENTION.medium, staleTime, refetchOnMount: true })
  }
  // Admin lists can render immediately on return, but other staff may have
  // changed records: retain data separately from mandatory mount revalidation.
  for (const [key, staleTime] of [
    [['admin', 'dashboard'], 30_000],
    [['admin', 'employees'], 30_000],
    [['admin', 'employees-dropdown'], 60_000],
    [['admin', 'employees-dropdown-regularize'], 60_000],
    [['admin', 'employeesList'], 60_000],
    [['admin', 'assets'], 30_000],
    [['admin', 'attendance'], 30_000],
    [['admin', 'attendance-regularize'], 30_000],
    [['admin', 'leaves'], 30_000],
    [['admin', 'expenses'], 30_000],
    [['admin', 'holidays'], 60_000],
    [['admin', 'holidays-archive'], 60_000],
    [['admin', 'jobs'], 30_000],
    [['admin', 'trainingVideos'], 30_000],
    [['adminAssessments'], 30_000],
    [['adminQuestions'], 30_000],
    [['adminEmployeesForAssignment'], 60_000],
  ]) {
    queryClient.setQueryDefaults(key, {
      gcTime: RETENTION.medium, staleTime, refetchOnMount: 'always', refetchOnWindowFocus: 'always',
    })
  }
  for (const key of [['admin', 'branches'], ['admin', 'shifttimes']]) {
    queryClient.setQueryDefaults(key, {
      gcTime: RETENTION.medium, staleTime: 60_000, refetchOnMount: true, refetchOnWindowFocus: 'always',
    })
  }
  // Security, individual employee/payroll records, reports, documents,
  // assessment attempts and geolocation remain at short default retention.
  for (const key of [
    ['admin', 'employee'], ['admin', 'employee-settings'], ['admin', 'feature-access'],
    ['adminSettings'], ['admin', 'payroll'], ['admin', 'applications'],
    ['admin', 'attendance-location'], ['admin', 'geolocations'], ['admin', 'audit-logs'],
    ['admin_documents'], ['application'], ['adminAssessment'], ['adminAssessmentAttempts'],
  ]) {
    queryClient.setQueryDefaults(key, {
      gcTime: RETENTION.short, staleTime: 0, refetchOnMount: 'always', refetchOnWindowFocus: 'always',
    })
  }
  // Branch-scoped directory and summary reads reuse the current session only.
  // Full application records, documents and draft sources remain short-lived.
  for (const key of [
    ['leadsDashboard'], ['salesDashboard'], ['branchOperationsDashboard'],
    ['origination', 'leads', 'list'], ['origination', 'leads', 'members'],
    ['sales', 'leads', 'list'], ['branchOperationsLeads'],
    ['origination', 'activities'],
  ]) {
    queryClient.setQueryDefaults(key, {
      gcTime: RETENTION.medium, staleTime: 30_000, refetchOnMount: 'always', refetchOnWindowFocus: 'always',
    })
  }
  for (const key of [
    ['origination', 'leads', 'all'], ['sales', 'leads', 'all'],
    ['origination', 'applications'], ['branchOperations', 'applications'],
  ]) {
    queryClient.setQueryDefaults(key, {
      gcTime: RETENTION.short, staleTime: 0, refetchOnMount: 'always', refetchOnWindowFocus: 'always',
    })
  }
  queryClient.setQueryDefaults(['origination', 'applications', 'draft-source'], {
    gcTime: 0, staleTime: 0, refetchOnMount: 'always', refetchOnWindowFocus: false, refetchOnReconnect: false,
  })
  queryClient.setQueryDefaults(['branches', 'list'], {
    gcTime: RETENTION.medium, staleTime: 60_000, refetchOnMount: true, refetchOnWindowFocus: 'always',
  })
  // Security state and rate-limit responses must not be retained for hours.
  for (const key of [['mfa', 'status'], ['employee', 'mapsRateLimit'], ['employee', 'geofences']]) {
    queryClient.setQueryDefaults(key, { gcTime: RETENTION.short, staleTime: 0, refetchOnMount: 'always' })
  }
  // A completed assessment result and its instructions contain sensitive attempt data.
  for (const key of [['assessmentResult'], ['employeeAssessment']]) {
    queryClient.setQueryDefaults(key, { gcTime: 0, staleTime: 0, refetchOnWindowFocus: false })
  }
  installInactiveCacheBudget(queryClient, policy)
  return queryClient
}
