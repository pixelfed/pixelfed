import type { QueryClient } from '@tanstack/vue-query'
import { keys } from '@/api/keys'
import { fetchTimelineSettings } from '@/api/settings'
import { FEEDS, fetchTimeline, withParam, type FeedType } from '@/api/timelines'
import type { Paginated } from '@/lib/pagination'
import type { Status } from '@/types/pixelfed'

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

export async function fetchFeedPage(
  queryClient: QueryClient,
  feed: FeedType,
  pageParam: string | null,
  tag: string | null = null,
): Promise<Paginated<Status>> {
  if (feed !== 'home') {
    return fetchTimeline(feed, pageParam, tag)
  }
  const reblogs = (await homeReblogs(queryClient)) ? '1' : '0'
  const page = await fetchTimeline(feed, pageParam ?? withParam(FEEDS.home.path, 'include_reblogs', reblogs))
  return { ...page, next: withParam(page.next, 'include_reblogs', reblogs) }
}
