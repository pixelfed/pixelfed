import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  createAdminDiscoverRemoval,
  deleteAdminDiscoverRemoval,
  fetchAdminDiscover,
  fetchAdminDiscoverHidden,
  fetchAdminDiscoverPreview,
  fetchAdminDiscoverRemovals,
  rankAdminDiscover,
  updateAdminDiscoverSettings,
} from '@/api/admin'
import { keys } from '@/api/keys'
import type { AdminDiscoverOverview, AdminDiscoverRemovalKind, AdminDiscoverSettings } from '@/types/admin'

export function useAdminDiscover(poll: MaybeRefOrGetter<boolean> = false) {
  return useQuery({
    queryKey: keys.adminDiscover(),
    queryFn: fetchAdminDiscover,
    staleTime: 15_000,
    refetchInterval: computed(() => (toValue(poll) ? 2_000 : false)),
  })
}

export function useAdminDiscoverHidden(limit: MaybeRefOrGetter<number>, enabled: MaybeRefOrGetter<boolean>) {
  return useQuery({
    queryKey: computed(() => keys.adminDiscoverHidden(toValue(limit))),
    queryFn: () => fetchAdminDiscoverHidden(toValue(limit)),
    enabled: computed(() => toValue(enabled)),
    staleTime: 15_000,
  })
}

export function useAdminDiscoverPreview(feed: MaybeRefOrGetter<string>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.adminDiscoverPreview(toValue(feed))),
    queryFn: ({ pageParam }) => fetchAdminDiscoverPreview(toValue(feed), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (page) => page.meta.next_cursor,
    staleTime: 60_000,
    retry: false,
  })
}

export function useAdminDiscoverRemovals(
  kind: MaybeRefOrGetter<AdminDiscoverRemovalKind>,
  page: MaybeRefOrGetter<number>,
) {
  return useQuery({
    queryKey: computed(() => keys.adminDiscoverRemovals(toValue(kind), toValue(page))),
    queryFn: () => fetchAdminDiscoverRemovals(toValue(kind), toValue(page)),
    staleTime: 15_000,
    placeholderData: keepPreviousData,
  })
}

function useRefreshOutsidePreview() {
  const queryClient = useQueryClient()
  return () =>
    queryClient.invalidateQueries({
      queryKey: keys.adminDiscover(),
      predicate: (query) => !query.queryKey.includes('preview'),
    })
}

export function useRemoveFromDiscover() {
  const refresh = useRefreshOutsidePreview()
  return useMutation({
    mutationFn: createAdminDiscoverRemoval,
    onSuccess: () => void refresh(),
  })
}

export function useRestoreToDiscover() {
  const refresh = useRefreshOutsidePreview()
  return useMutation({
    mutationFn: deleteAdminDiscoverRemoval,
    onSuccess: () => void refresh(),
  })
}

export function useRankDiscover() {
  return useMutation({ mutationFn: rankAdminDiscover })
}

export function useSaveDiscoverSettings() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (patch: Partial<AdminDiscoverSettings>) => updateAdminDiscoverSettings(patch),
    onMutate: async (patch) => {
      await queryClient.cancelQueries({ queryKey: keys.adminDiscover(), exact: true })
      const previous = queryClient.getQueryData<AdminDiscoverOverview>(keys.adminDiscover())
      if (previous) {
        queryClient.setQueryData<AdminDiscoverOverview>(keys.adminDiscover(), {
          ...previous,
          settings: { ...previous.settings, ...patch },
        })
      }
      return { previous }
    },
    onError: (_error, _patch, context) => {
      if (context?.previous) {
        queryClient.setQueryData(keys.adminDiscover(), context.previous)
      }
    },
    onSuccess: (settings) => {
      queryClient.setQueryData<AdminDiscoverOverview>(keys.adminDiscover(), (data) =>
        data ? { ...data, settings } : data,
      )
      void queryClient.invalidateQueries({ queryKey: keys.discoverHome() })
    },
  })
}
