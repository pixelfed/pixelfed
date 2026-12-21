import { useInfiniteQuery, useQueryClient, type QueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { hasSubFeed, type FeedType } from '@/api/timelines'
import { mergeOwnPosts } from '@/composables/useOwnPosts'
import { fetchFeedPage } from '@/lib/feedPage'
import { keepPe } from '@/lib/pagination'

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
  if (feed === 'circles') {
    return `feed-circle:${tag ?? ''}`
  }
  return feed === 'tags' ? `feed-tag:${(tag ?? '').toLowerCase()}` : feed
}

export function useTimeline(feed: MaybeRefOrGetter<FeedType> = 'home', tag: MaybeRefOrGetter<string | null> = null) {
  const queryClient = useQueryClient()

  return useInfiniteQuery({
    queryKey: computed(() => keys.timeline(timelineKey(toValue(feed), toValue(tag)))),
    queryFn: async ({ pageParam }) => {
      const name = toValue(feed)
      const page = await fetchFeedPage(queryClient, name, pageParam, toValue(tag))
      return pageParam === null ? mergeOwnPosts(name, page) : page
    },
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => keepPe(lastPage.next),
    enabled: computed(() => !hasSubFeed(toValue(feed)) || !!toValue(tag)),
  })
}
