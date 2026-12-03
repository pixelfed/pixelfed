import { useQuery } from '@tanstack/vue-query'
import { fetchInstance, fetchLanding } from '@/api/instance'
import { keys } from '@/api/keys'

export function useInstance() {
  return useQuery({
    queryKey: keys.instance(),
    queryFn: fetchInstance,
    staleTime: 10 * 60_000,
  })
}

export function useLanding() {
  return useQuery({
    queryKey: keys.landing(),
    queryFn: fetchLanding,
    staleTime: 5 * 60_000,
  })
}
