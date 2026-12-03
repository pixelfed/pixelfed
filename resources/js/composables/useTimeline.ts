import { useInfiniteQuery, useQueryClient, type QueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { fetchTimelineSettings } from '@/api/settings'
import { FEEDS, fetchTimeline, withParam, type FeedType } from '@/api/timelines'
import { keepPe } from '@/lib/pagination'

async function homeReblogs(queryClient: QueryClient): Promise<boolean> {
  try {
    const settings = await queryClient.fetchQuery({
      queryKey: keys.settings('timelines'),
      queryFn: fetchTimelineSettings,
      staleTime: 60_000,
    })
    return settings.reblogs_enabled
  } catch {
    return true
  }
}

export function useTimeline(feed: MaybeRefOrGetter<FeedType> = 'home') {
  const queryClient = useQueryClient()

  return useInfiniteQuery({
    queryKey: computed(() => keys.timeline(toValue(feed))),
    queryFn: async ({ pageParam }) => {
      const name = toValue(feed)
      if (name !== 'home') {
        return fetchTimeline(name, pageParam)
      }
      const reblogs = (await homeReblogs(queryClient)) ? '1' : '0'
      const page = await fetchTimeline(name, pageParam ?? withParam(FEEDS.home.path, 'include_reblogs', reblogs))
      return { ...page, next: withParam(page.next, 'include_reblogs', reblogs) }
    },
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => keepPe(lastPage.next),
  })
}
