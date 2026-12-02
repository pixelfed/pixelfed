import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed } from 'vue'
import { logout, sessionQuery } from '@/api/session'

export function useSession() {
  const query = useQuery(sessionQuery)
  const user = computed(() => query.data.value ?? null)
  const isAuthenticated = computed(() => user.value !== null)

  return {
    user,
    isAuthenticated,
    isLoading: query.isLoading,
    refetch: query.refetch,
  }
}

export function useLogout() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: logout,
    onSuccess: () => {
      queryClient.clear()
      window.location.assign('/')
    },
  })
}
