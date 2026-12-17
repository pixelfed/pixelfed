import { useInfiniteQuery } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { fetchFollowedTagPage } from '@/api/tags'

export function useFollowedTags(enabled: MaybeRefOrGetter<boolean> = true) {
  const query = useInfiniteQuery({
    queryKey: keys.followedTags(),
    queryFn: ({ pageParam }) => fetchFollowedTagPage(pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.next ?? undefined,
    enabled: computed(() => toValue(enabled)),
    staleTime: 5 * 60_000,
  })

  const tags = computed(() => query.data.value?.pages.flatMap((page) => page.data) ?? [])

  return { query, tags }
}
