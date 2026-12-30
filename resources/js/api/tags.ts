import { appConfig } from '@/lib/config'
import { getJson, postJson } from '@/lib/http'
import { getPaginated, type Paginated } from '@/lib/pagination'
import type { Status, Tag } from '@/types/pixelfed'
import type { FollowedTag } from '@/types/settings'

export function fetchTag(name: string): Promise<Tag> {
  const base = appConfig.guest ? '/api/v1.2/public/tags' : '/api/v1/tags'
  return getJson<Tag>(`${base}/${encodeURIComponent(name)}?_pe=1`, { skipAuthRedirect: true })
}

export function followTag(name: string): Promise<unknown> {
  return postJson(`/api/v1/tags/${encodeURIComponent(name)}/follow`)
}

export function unfollowTag(name: string): Promise<unknown> {
  return postJson(`/api/v1/tags/${encodeURIComponent(name)}/unfollow`)
}

export function fetchTagTimeline(
  name: string,
  pageUrl: string | null,
  media = true,
  sensitive = false,
): Promise<Paginated<Status>> {
  const safe = sensitive ? '' : '&hide_sensitive=1'
  const first = appConfig.guest
    ? `/api/v1.2/public/tags/${encodeURIComponent(name)}/statuses?_pe=1&limit=24${media ? '' : '&only_media=0'}${safe}`
    : `/api/v1.2/timelines/tag/${encodeURIComponent(name)}?_pe=1&only_media=${media ? 1 : 0}&limit=24${safe}`
  return getPaginated<Status>(pageUrl ?? first, { skipAuthRedirect: true })
}

export function fetchFollowedTagPage(pageUrl: string | null): Promise<Paginated<FollowedTag>> {
  return getPaginated<FollowedTag>(pageUrl ?? '/api/v1/followed_tags?limit=100', { skipAuthRedirect: true })
}
