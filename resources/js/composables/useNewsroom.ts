import { useInfiniteQuery, useQuery } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { fetchNewsroom, fetchNewsroomPost } from '@/api/site'

export function useNewsroom() {
  return useInfiniteQuery({
    queryKey: keys.newsroom(),
    queryFn: ({ pageParam }) => fetchNewsroom(pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta.next_cursor,
    staleTime: 5 * 60_000,
  })
}

export function useNewsroomPost(params: MaybeRefOrGetter<{ year: string; month: string; slug: string }>) {
  return useQuery({
    queryKey: computed(() => {
      const value = toValue(params)
      return keys.newsroomPost(`${value.year}/${value.month}/${value.slug}`)
    }),
    queryFn: () => {
      const value = toValue(params)
      return fetchNewsroomPost(value.year, value.month, value.slug)
    },
    staleTime: 5 * 60_000,
  })
}
