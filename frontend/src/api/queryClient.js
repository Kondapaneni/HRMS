import { QueryClient } from '@tanstack/react-query'
import { installInactiveCacheBudget, RETENTION } from './cacheBudget.js'

export function createQueryClient() {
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
  // Security state and rate-limit responses must not be retained for hours.
  for (const key of [['mfa', 'status'], ['employee', 'mapsRateLimit'], ['employee', 'geofences']]) {
    queryClient.setQueryDefaults(key, { gcTime: RETENTION.short, staleTime: 0, refetchOnMount: 'always' })
  }
  installInactiveCacheBudget(queryClient)
  return queryClient
}
