import type { InfiniteData, QueryClient } from '@tanstack/vue-query'
import { shallowRef } from 'vue'
import { keys } from '@/api/keys'
import type { FeedType } from '@/api/timelines'
import { fetchFeedPage } from '@/lib/feedPage'
import type { Paginated } from '@/lib/pagination'
import type { Status } from '@/types/pixelfed'

export type OwnFeed = 'home' | 'local'

type Pages = InfiniteData<Paginated<Status>, string | null>

interface Pending {
  status: Status
  feeds: Set<OwnFeed>
  at: number
}

const FEED_TYPES = ['photo', 'photo:album', 'video', 'video:album', 'photo:video:album']
const DELAYS = [1000, 2000, 4000, 8000, 15000, 30000, 30000]
const TTL = 2 * 60_000

const pending = new Map<string, Pending>()

export const lastPosted = shallowRef<{ id: string; feeds: OwnFeed[] } | null>(null)

function newer(a: string, b: string): boolean {
  return a.length === b.length ? a > b : a.length > b.length
}

function insert(list: Status[], status: Status, hasMore: boolean): Status[] {
  if (list.some((item) => item.id === status.id)) {
    return list
  }
  const index = list.findIndex((item) => !newer(item.id, status.id))
  if (index === -1) {
    return hasMore ? list : [...list, status]
  }
  return [...list.slice(0, index), status, ...list.slice(index)]
}

function withPost(data: Pages | undefined, status: Status): Pages | undefined {
  if (!data?.pages.length || data.pages.some((page) => page.data.some((item) => item.id === status.id))) {
    return data
  }
  const [first, ...rest] = data.pages
  return {
    ...data,
    pages: [{ ...first, data: insert(first.data, status, data.pages.length > 1 || !!first.next) }, ...rest],
  }
}

function swapPost(data: Pages | undefined, status: Status): Pages | undefined {
  if (!data) {
    return data
  }
  return {
    ...data,
    pages: data.pages.map((page) => ({
      ...page,
      data: page.data.map((item) => (item.id === status.id ? status : item)),
    })),
  }
}

export function ownFeeds(status: Status): OwnFeed[] {
  const feedable = FEED_TYPES.includes(status.pf_type ?? '') || !!status.quoted_status_id
  if (status.in_reply_to_id || status.reblog || status.circle || !feedable) {
    return []
  }
  const feeds: OwnFeed[] = []
  if (['public', 'unlisted', 'private'].includes(status.visibility ?? '')) {
    feeds.push('home')
  }
  if (status.visibility === 'public' && !status.sensitive) {
    feeds.push('local')
  }
  return feeds
}

export function addOwnPost(queryClient: QueryClient, status: Status): OwnFeed[] {
  const feeds = ownFeeds(status)
  if (!feeds.length) {
    return feeds
  }
  pending.set(status.id, { status, feeds: new Set(feeds), at: Date.now() })
  feeds.forEach((feed) => queryClient.setQueryData<Pages>(keys.timeline(feed), (data) => withPost(data, status)))
  lastPosted.value = { id: status.id, feeds }
  poll(queryClient, status.id, 0)
  return feeds
}

export function mergeOwnPosts(feed: FeedType, page: Paginated<Status>): Paginated<Status> {
  if (feed !== 'home' && feed !== 'local') {
    return page
  }
  let data = page.data
  const now = Date.now()
  pending.forEach((entry, id) => {
    if (now - entry.at > TTL) {
      pending.delete(id)
      return
    }
    if (!entry.feeds.has(feed)) {
      return
    }
    if (page.data.some((item) => item.id === id)) {
      entry.feeds.delete(feed)
      if (!entry.feeds.size) {
        pending.delete(id)
      }
      return
    }
    data = insert(data, entry.status, !!page.next)
  })
  return data === page.data ? page : { ...page, data }
}

export function forgetOwnPost(id: string) {
  pending.delete(id)
}

export function updateOwnPost(status: Status) {
  const entry = pending.get(status.id)
  if (entry) {
    entry.status = { ...entry.status, ...status }
  }
}

function poll(queryClient: QueryClient, id: string, attempt: number) {
  if (!pending.has(id)) {
    return
  }
  if (attempt >= DELAYS.length) {
    pending.delete(id)
    return
  }
  window.setTimeout(async () => {
    const entry = pending.get(id)
    if (!entry) {
      return
    }
    for (const feed of entry.feeds) {
      if (!queryClient.getQueryData<Pages>(keys.timeline(feed))) {
        continue
      }
      try {
        const page = await fetchFeedPage(queryClient, feed, null)
        const found = page.data.find((item) => item.id === id)
        if (found) {
          entry.feeds.delete(feed)
          queryClient.setQueryData<Pages>(keys.timeline(feed), (data) => swapPost(data, found))
        }
      } catch {
        continue
      }
    }
    if (entry.feeds.size) {
      poll(queryClient, id, attempt + 1)
    } else {
      pending.delete(id)
    }
  }, DELAYS[attempt])
}
