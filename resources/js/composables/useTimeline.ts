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

export function refreshHomeFeed(queryClient: QueryClient) {
  const queryKey = keys.timeline('home')
  const query = queryClient.getQueryCache().find({ queryKey, exact: true })
  if (!query) {
    return
  }
  if (query.getObserversCount() > 0) {
    queryClient.invalidateQueries({ queryKey, exact: true, refetchType: 'none' })
  } else {
    queryClient.removeQueries({ queryKey, exact: true })
  }
}

export function timelineKey(feed: FeedType, tag: string | null = null): string {
  return feed === 'tags' ? `feed-tag:${(tag ?? '').toLowerCase()}` : feed
}

export function useTimeline(feed: MaybeRefOrGetter<FeedType> = 'home', tag: MaybeRefOrGetter<string | null> = null) {
  const queryClient = useQueryClient()

  return useInfiniteQuery({
    queryKey: computed(() => keys.timeline(timelineKey(toValue(feed), toValue(tag)))),
    queryFn: async ({ pageParam }) => {
      const name = toValue(feed)
      if (name !== 'home') {
        return fetchTimeline(name, pageParam, toValue(tag))
      }
      const reblogs = (await homeReblogs(queryClient)) ? '1' : '0'
      const page = await fetchTimeline(name, pageParam ?? withParam(FEEDS.home.path, 'include_reblogs', reblogs))
      return { ...page, next: withParam(page.next, 'include_reblogs', reblogs) }
    },
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => keepPe(lastPage.next),
    enabled: computed(() => toValue(feed) !== 'tags' || !!toValue(tag)),
  })
}
