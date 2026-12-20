import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  acceptPlaceSuggestion,
  approveAdminPlace,
  dismissPlaceSuggestion,
  fetchAdminPlace,
  fetchAdminPlaces,
  hideAdminPlace,
  mergeAdminPlace,
  updateAdminPlace,
} from '@/api/admin'
import { keys } from '@/api/keys'
import type { AdminPlaceChanges, AdminPlaceTab } from '@/types/admin'

function useRefresh() {
  const queryClient = useQueryClient()

  return () =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: keys.adminPlaces() }),
      queryClient.invalidateQueries({ queryKey: keys.adminCounts() }),
      queryClient.invalidateQueries({ queryKey: keys.adminOverview() }),
      queryClient.invalidateQueries({ queryKey: [...keys.all, 'places'] }),
      queryClient.invalidateQueries({ queryKey: [...keys.all, 'place'] }),
    ])
}

export function useAdminPlaces(
  tab: MaybeRefOrGetter<AdminPlaceTab>,
  q: MaybeRefOrGetter<string>,
  page: MaybeRefOrGetter<number>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useQuery({
    queryKey: computed(() => keys.adminPlaceList(toValue(tab), toValue(q), toValue(page))),
    queryFn: () => fetchAdminPlaces(toValue(tab), toValue(q), toValue(page)),
    enabled: computed(() => toValue(enabled)),
    staleTime: 30_000,
    placeholderData: keepPreviousData,
  })
}

export function useAdminPlace(id: MaybeRefOrGetter<string | null>) {
  return useQuery({
    queryKey: computed(() => keys.adminPlace(toValue(id) ?? '')),
    queryFn: () => fetchAdminPlace(toValue(id) ?? ''),
    enabled: computed(() => !!toValue(id)),
    staleTime: 30_000,
  })
}

export function useUpdateAdminPlace() {
  const refresh = useRefresh()

  return useMutation({
    mutationFn: ({ id, changes }: { id: string; changes: AdminPlaceChanges }) => updateAdminPlace(id, changes),
    onSuccess: refresh,
  })
}

export function useApproveAdminPlace() {
  const refresh = useRefresh()

  return useMutation({
    mutationFn: (id: string) => approveAdminPlace(id),
    onSuccess: refresh,
  })
}

export function useHideAdminPlace() {
  const refresh = useRefresh()

  return useMutation({
    mutationFn: (id: string) => hideAdminPlace(id),
    onSuccess: refresh,
  })
}

export function useMergeAdminPlace() {
  const refresh = useRefresh()

  return useMutation({
    mutationFn: ({ id, into }: { id: string; into: string }) => mergeAdminPlace(id, into),
    onSuccess: refresh,
  })
}

export function useAcceptPlaceSuggestion() {
  const refresh = useRefresh()

  return useMutation({
    mutationFn: (id: string) => acceptPlaceSuggestion(id),
    onSuccess: refresh,
  })
}

export function useDismissPlaceSuggestion() {
  const refresh = useRefresh()

  return useMutation({
    mutationFn: (id: string) => dismissPlaceSuggestion(id),
    onSuccess: refresh,
  })
}
