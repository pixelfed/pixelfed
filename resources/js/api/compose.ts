import { getJson, postJson } from '@/lib/http'
import type { Account, CommentPolicy, Hashtag, Place, Status } from '@/types/pixelfed'

export type Visibility = 'public' | 'unlisted' | 'private'

export type QuotePolicy = 'default' | 'public' | 'followers' | 'nobody'

export const QUOTE_POLICIES: { value: QuotePolicy; label: string }[] = [
  { value: 'default', label: 'Your default' },
  { value: 'public', label: 'Anyone' },
  { value: 'followers', label: 'Followers' },
  { value: 'nobody', label: 'Just me' },
]

export type SettableCommentPolicy = Exclude<CommentPolicy, 'circle' | 'open'>

export type ComposeCommentPolicy = SettableCommentPolicy | 'circle'

export type ComposeAudience = Visibility | 'circle'

export type CircleAudience = 'members' | 'everyone'

export const COMMENT_POLICIES: { value: SettableCommentPolicy; label: string; hint: string }[] = [
  { value: 'anyone', label: 'Anyone', hint: 'You approve each comment first.' },
  { value: 'followers', label: 'Followers', hint: 'Everyone else asks first.' },
  { value: 'following', label: 'People you follow', hint: 'Everyone else asks first.' },
  { value: 'mentioned', label: 'Only people you mention', hint: 'Nobody else can comment or ask.' },
]

export const VISIBILITIES: { value: Visibility; label: string }[] = [
  { value: 'public', label: 'Public' },
  { value: 'unlisted', label: 'Unlisted' },
  { value: 'private', label: 'Followers only' },
]

export interface StatusInput {
  status: string
  media_ids: string[]
  visibility: ComposeAudience
  sensitive: boolean
  spoiler_text?: string
  comments_disabled: boolean
  place_id?: string | number
  collection_ids?: string[]
  quoted_status_id?: string
  quote_approval_policy?: Exclude<QuotePolicy, 'default'>
  language?: string
  license?: number
  local_only?: boolean
  protected_comments?: boolean
  comment_policy?: ComposeCommentPolicy
  hide_new_accounts?: boolean
  circle_id?: string
  circle_audience?: CircleAudience
}

export function createStatus(input: StatusInput): Promise<Status> {
  return postJson<Status>('/api/v1.2/statuses?_pe=1', input)
}

export function createMixedStatus(input: StatusInput): Promise<Status> {
  return postJson<Status>('/api/v1.2/statuses/mixed?_pe=1', input)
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
