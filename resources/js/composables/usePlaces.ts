import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { searchPlaces } from '@/api/compose'
import { keys } from '@/api/keys'
import {
  createPlace,
  fetchPlace,
  fetchPlaceCountries,
  fetchPlaceRegions,
  fetchPlaceStatuses,
  suggestPlaceEdit,
} from '@/api/places'
import type { PlaceInput, PlaceSuggestionInput } from '@/types/pixelfed'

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

export function usePlaceCountries() {
  return useQuery({
    queryKey: keys.placeCountries(),
    queryFn: fetchPlaceCountries,
    staleTime: 24 * 60 * 60_000,
  })
}

export function usePlaceRegions(country: MaybeRefOrGetter<string>) {
  const code = computed(() => toValue(country).trim().toUpperCase())

  return useQuery({
    queryKey: computed(() => keys.placeRegions(code.value)),
    queryFn: () => fetchPlaceRegions(code.value),
    enabled: computed(() => /^[A-Z]{2}$/.test(code.value)),
    staleTime: 24 * 60 * 60_000,
  })
}

export function useCreatePlace() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (input: PlaceInput) => createPlace(input),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: [...keys.all, 'places'] }),
  })
}

export function useSuggestPlaceEdit() {
  return useMutation({
    mutationFn: ({ id, input }: { id: string; input: PlaceSuggestionInput }) => suggestPlaceEdit(id, input),
  })
}
