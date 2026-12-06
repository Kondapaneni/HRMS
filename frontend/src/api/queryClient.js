import { QueryClient } from '@tanstack/react-query'

// Restore the global query policy from audit baseline 8136ba4. Local storage
// persistence is attached only after the server has verified the session.
export function createQueryClient() {
  return new QueryClient({
    defaultOptions: {
      queries: {
        staleTime: 5 * 60 * 1000,
        gcTime: 24 * 60 * 60 * 1000,
        refetchOnWindowFocus: true,
        refetchOnReconnect: true,
        refetchOnMount: 'always',
        retry: 1,
      },
    },
  })
}
