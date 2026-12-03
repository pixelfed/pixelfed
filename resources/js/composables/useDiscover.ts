import { useQuery } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { fetchTrending, lookupHost, search, type DiscoverRange, type TrendingKind } from '@/api/discover'
import { keys } from '@/api/keys'
import { retryQuery } from '@/lib/queryClient'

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

export function useSearch(query: MaybeRefOrGetter<string>) {
  const term = computed(() => toValue(query).trim())
  const lookup = computed(() => lookupHost(term.value) !== null)

  return useQuery({
    queryKey: computed(() => keys.search(term.value)),
    queryFn: ({ signal }) => search(term.value, signal),
    enabled: computed(() => term.value.length >= 1),
    placeholderData: <T>(previous: T | undefined) => (lookup.value ? undefined : previous),
    staleTime: 60_000,
    gcTime: computed(() => (lookup.value ? 0 : 5 * 60_000)),
    retry: computed(() => (lookup.value ? false : retryQuery)),
  })
}
