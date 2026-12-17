import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  clearFailedJobs,
  decryptErrorCode,
  fetchDiagnostics,
  fetchQueues,
  retryAllFailedJobs,
  retryFailedJob,
} from '@/api/admin'
import { keys } from '@/api/keys'

export function useQueues(page: MaybeRefOrGetter<number>, queue: MaybeRefOrGetter<string | null>) {
  return useQuery({
    queryKey: computed(() => keys.adminQueuesPage(toValue(page), toValue(queue))),
    queryFn: () => fetchQueues(toValue(page), toValue(queue)),
    staleTime: 10_000,
    refetchInterval: 15_000,
    placeholderData: keepPreviousData,
  })
}

function useQueuesMutation<TVars, TResult>(fn: (vars: TVars) => Promise<TResult>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: fn,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: keys.adminQueues() })
    },
  })
}

export function useRetryFailedJob() {
  return useQueuesMutation((uuid: string) => retryFailedJob(uuid))
}

export function useRetryAllFailedJobs() {
  return useQueuesMutation((queue: string | null) => retryAllFailedJobs(queue))
}

export function useClearFailedJobs() {
  return useQueuesMutation((queue: string | null) => clearFailedJobs(queue))
}

export function useDiagnostics() {
  return useQuery({
    queryKey: keys.adminDiagnostics(),
    queryFn: () => fetchDiagnostics(),
    staleTime: 60_000,
  })
}

export function useRunDiagnostics() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: () => fetchDiagnostics(true),
    onSuccess: (data) => queryClient.setQueryData(keys.adminDiagnostics(), data),
  })
}

export function useDecryptErrorCode() {
  return useMutation({
    mutationFn: (payload: string) => decryptErrorCode(payload),
  })
}
