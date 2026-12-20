import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref, toValue, watch, type MaybeRefOrGetter } from 'vue'
import {
  fetchDiscoverHome,
  fetchDiscoverPosts,
  fetchTrending,
  hideFromDiscover,
  lookupHost,
  PLACES_PAGE,
  search,
  searchPlaces,
  unhideFromDiscover,
  updateDiscoverSettings,
  type DiscoverRange,
  type TrendingKind,
} from '@/api/discover'
import { keys } from '@/api/keys'
import { forgetProfilePosts } from '@/composables/useAccount'
import { retryQuery } from '@/lib/queryClient'
import type { DiscoverHideKind, DiscoverHome, DiscoverLayout, DiscoverSettings, Status } from '@/types/pixelfed'

const LAYOUT_KEY = 'pf:discover-layout'

function readLayout(): DiscoverLayout {
  try {
    return localStorage.getItem(LAYOUT_KEY) === 'masonry' ? 'masonry' : 'grid'
  } catch {
    return 'grid'
  }
}

const layout = ref<DiscoverLayout>(readLayout())

watch(layout, (value) => {
  try {
    localStorage.setItem(LAYOUT_KEY, value)
  } catch {}
})

export function useDiscoverLayout() {
  return layout
}

export function useDiscoverHome() {
  return useQuery({
    queryKey: keys.discoverHome(),
    queryFn: fetchDiscoverHome,
    staleTime: 5 * 60_000,
    retry: false,
  })
}

export function useDiscoverFeed(feed: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.discoverFeed(toValue(feed))),
    queryFn: ({ pageParam }) => fetchDiscoverPosts(toValue(feed), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta.next_cursor,
    enabled: computed(() => toValue(enabled)),
    staleTime: 5 * 60_000,
    retry: false,
  })
}

export function useDiscoverSettingsUpdate() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (patch: Partial<DiscoverSettings>) => updateDiscoverSettings(patch),
    onMutate: (patch) => {
      queryClient.setQueryData<DiscoverHome>(keys.discoverHome(), (home) =>
        home?.settings ? { ...home, settings: { ...home.settings, ...patch } } : home,
      )
    },
    onSuccess: (settings, patch) => {
      queryClient.setQueryData(keys.settings('discover'), settings)
      if ('personalized' in patch || 'show_own_posts' in patch) {
        queryClient.invalidateQueries({ queryKey: keys.discoverHome() })
        queryClient.resetQueries({ queryKey: keys.discoverFeeds() })
      }
    },
  })
}

export interface DiscoverDismissal {
  kind: DiscoverHideKind
  feed: string
  accountId: string
}

const dismissals = ref<Record<string, DiscoverDismissal>>({})

export function clearDiscoverDismissals() {
  dismissals.value = {}
}

export function useDiscoverDismissals() {
  const mutation = useMutation({
    mutationFn: ({ statusId, kind, hide }: { statusId: string; kind: DiscoverHideKind; hide: boolean }) =>
      hide ? hideFromDiscover(statusId, kind) : unhideFromDiscover(statusId, kind),
  })

  function dismiss(status: Status, kind: DiscoverHideKind, feed: string): Promise<unknown> {
    dismissals.value = { ...dismissals.value, [status.id]: { kind, feed, accountId: status.account.id } }
    return mutation.mutateAsync({ statusId: status.id, kind, hide: true }).catch((error) => {
      restore(status.id)
      throw error
    })
  }

  function undo(status: Status, kind: DiscoverHideKind): Promise<unknown> {
    const previous = dismissals.value[status.id]
    restore(status.id)
    return mutation.mutateAsync({ statusId: status.id, kind, hide: false }).catch((error) => {
      if (previous) {
        dismissals.value = { ...dismissals.value, [status.id]: previous }
      }
      throw error
    })
  }

  function restore(statusId: string) {
    const next = { ...dismissals.value }
    delete next[statusId]
    dismissals.value = next
  }

  return { dismissals, dismiss, undo }
}

export function useTrending(
  range: MaybeRefOrGetter<DiscoverRange>,
  enabled: MaybeRefOrGetter<boolean> = true,
  kind: MaybeRefOrGetter<TrendingKind> = 'photos',
) {
  return useQuery({
    queryKey: computed(() =>
      toValue(kind) === 'text' ? [...keys.discover(toValue(range)), 'text'] : keys.discover(toValue(range)),
    ),
    queryFn: () => fetchTrending(toValue(range), toValue(kind)),
    staleTime: 5 * 60_000,
    enabled: computed(() => toValue(enabled)),
  })
}

export const openedSearches = new Set<string>()

export function useSearch(query: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()
  const term = computed(() => toValue(query).trim())
  const lookup = computed(() => lookupHost(term.value) !== null)

  return useQuery({
    queryKey: computed(() => keys.search(term.value)),
    queryFn: async ({ signal }) => {
      const results = await search(term.value, signal)
      if (/^https?:\/\//i.test(term.value) && results.statuses.length) {
        forgetProfilePosts(
          queryClient,
          results.statuses.map((status) => (status.reblog ?? status).account.id),
        )
      }
      return results
    },
    enabled: computed(() => term.value.length >= 1),
    placeholderData: <T>(previous: T | undefined) => (lookup.value ? undefined : previous),
    staleTime: 60_000,
    gcTime: computed(() => (lookup.value ? 0 : 5 * 60_000)),
    retry: computed(() => (lookup.value ? false : retryQuery)),
  })
}

export function useSearchPlaces(query: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean>) {
  const term = computed(() => toValue(query).trim())

  return useInfiniteQuery({
    queryKey: computed(() => keys.searchPlaces(term.value)),
    queryFn: ({ pageParam, signal }) => searchPlaces(term.value, pageParam, signal),
    initialPageParam: 0,
    getNextPageParam: (lastPage, pages) => (lastPage.length < PLACES_PAGE ? undefined : pages.length * PLACES_PAGE),
    enabled: computed(() => toValue(enabled) && term.value.length >= 2),
    staleTime: 60_000,
  })
}
