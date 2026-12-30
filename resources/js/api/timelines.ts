import { getPaginated, type Paginated } from '@/lib/pagination'
import type { Status } from '@/types/pixelfed'

export type FeedType = 'home' | 'local' | 'public' | 'tags' | 'circles'

export const FEEDS: Record<FeedType, { label: string; path: string }> = {
  home: { label: 'Home', path: '/api/v1.2/timelines/home?_pe=1&limit=20' },
  local: { label: 'Local', path: '/api/v1.2/timelines/public?local=1&limit=20&_pe=1' },
  public: { label: 'Network', path: '/api/v1.2/timelines/public?remote=1&limit=20&_pe=1' },
  tags: { label: 'Hashtags', path: '/api/v1.2/timelines/tag/{tag}?_pe=1&limit=20' },
  circles: { label: 'Circles', path: '/api/v1.2/timelines/circle/{tag}?_pe=1&limit=20' },
}

export function feedPath(feed: FeedType, tag: string | null = null): string {
  return FEEDS[feed].path.replace('{tag}', encodeURIComponent(tag ?? ''))
}

export function hasSubFeed(feed: FeedType): boolean {
  return feed === 'tags' || feed === 'circles'
}

export function fetchTimeline(
  feed: FeedType,
  pageUrl: string | null,
  tag: string | null = null,
): Promise<Paginated<Status>> {
  return getPaginated<Status>(pageUrl ?? feedPath(feed, tag))
}

export function withParam(url: string | null, key: string, value: string): string | null {
  if (!url) {
    return url
  }
  const absolute = /^https?:\/\//.test(url)
  const parsed = new URL(url, window.location.origin)
  parsed.searchParams.set(key, value)
  return absolute ? parsed.toString() : `${parsed.pathname}${parsed.search}`
}
