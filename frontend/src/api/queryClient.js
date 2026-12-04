import { QueryClient } from '@tanstack/react-query'

export function createQueryClient() {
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
  queryClient.setQueryDefaults(['employee', 'trainingVideos'], { staleTime: 60_000, refetchOnMount: true, refetchOnWindowFocus: 'always' })
  queryClient.setQueryDefaults(['employeeAssessments'], { staleTime: 30_000, refetchOnMount: true, refetchOnWindowFocus: 'always' })
  return queryClient
}
