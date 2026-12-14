import { getJson, postJson } from '@/lib/http'
import type { Account, Hashtag, Place, Status } from '@/types/pixelfed'

export type Visibility = 'public' | 'unlisted' | 'private'

export type QuotePolicy = 'default' | 'public' | 'followers' | 'nobody'

export const QUOTE_POLICIES: { value: QuotePolicy; label: string }[] = [
  { value: 'default', label: 'Your default' },
  { value: 'public', label: 'Anyone' },
  { value: 'followers', label: 'Followers' },
  { value: 'nobody', label: 'Just me' },
]

export const VISIBILITIES: { value: Visibility; label: string }[] = [
  { value: 'public', label: 'Public' },
  { value: 'unlisted', label: 'Unlisted' },
  { value: 'private', label: 'Followers only' },
]

export interface StatusInput {
  status: string
  media_ids: string[]
  visibility: Visibility
  sensitive: boolean
  spoiler_text?: string
  comments_disabled: boolean
  place_id?: string | number
  collection_ids?: string[]
  quoted_status_id?: string
  quote_approval_policy?: Exclude<QuotePolicy, 'default'>
  language?: string
}

export function createStatus(input: StatusInput): Promise<Status> {
  return postJson<Status>(input.quoted_status_id ? '/api/v1.2/statuses?_pe=1' : '/api/v1/statuses?_pe=1', input)
}

/** Hashtags from one of your recent posts, for the composer to offer again. */
export interface RecentHashtagSet {
  id: string
  created_at: string | null
  thumb: string | null
  tags: string[]
}

export function fetchRecentHashtags(): Promise<RecentHashtagSet[]> {
  return getJson<{ data?: RecentHashtagSet[] }>('/api/v1.2/compose/recent-hashtags').then((res) => res.data ?? [])
}

export function searchPlaces(query: string): Promise<Place[]> {
  return getJson<Place[]>(`/api/v1.1/compose/search/location?q=${encodeURIComponent(query)}`)
}

interface SuggestResults {
  accounts?: Account[]
  hashtags?: Hashtag[]
}

export function suggestAccounts(query: string): Promise<Account[]> {
  const q = encodeURIComponent(query)
  return getJson<SuggestResults>(`/api/v2/search?q=${q}&type=accounts&limit=6&_pe=1`).then((res) => res.accounts ?? [])
}

export function suggestHashtags(query: string): Promise<Hashtag[]> {
  const q = encodeURIComponent(query)
  return getJson<SuggestResults>(`/api/v2/search?q=${q}&type=hashtags&limit=6&_pe=1`).then((res) => res.hashtags ?? [])
}
