import { keepPreviousData, useInfiniteQuery, useQuery } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { searchPlaces } from '@/api/compose'
import { keys } from '@/api/keys'
import { fetchPlace, fetchPlaceStatuses } from '@/api/places'

export function usePlaces(query: MaybeRefOrGetter<string>) {
  const term = computed(() => toValue(query).trim())

  return useQuery({
    queryKey: computed(() => keys.places(term.value)),
    queryFn: () => searchPlaces(term.value),
    enabled: computed(() => term.value.length >= 2),
    placeholderData: keepPreviousData,
    staleTime: 5 * 60_000,
  })
}

export function usePlace(id: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.place(toValue(id))),
    queryFn: () => fetchPlace(toValue(id)),
    staleTime: 30 * 60_000,
    retry: false,
  })
}

export function usePlaceStatuses(id: MaybeRefOrGetter<string>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.placeStatuses(toValue(id))),
    queryFn: ({ pageParam }) => fetchPlaceStatuses(toValue(id), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta.next_cursor,
    staleTime: 60_000,
  })
}
