import { deleteJson, getJson, postJson, putJson } from '@/lib/http'
import type {
  Account,
  ProfileKitStyle,
  Relationship,
  StarterKit,
  StarterKitCandidate,
  StarterKitCard,
  StarterKitDetail,
  StarterKitItemRef,
  StarterKitLayout,
  StarterKitLinkResult,
  StarterKitPicker,
  StarterKitScope,
  StarterKitSort,
  StarterKitSummary,
} from '@/types/pixelfed'

const V1 = '/api/v1/collections'
const V12 = '/api/v1.2/starter-kits'

export interface StarterKitInput {
  name: string
  description: string | null
  tag_name: string | null
  language: string | null
  discoverable: boolean
  sensitive: boolean
  layout: StarterKitLayout
  account_ids?: string[]
}

export interface AccountStarterKits {
  data: StarterKitSummary[]
  meta: {
    kit_style: ProfileKitStyle
    can_create?: boolean
    create_note?: string | null
    max_items?: number
    syncing?: boolean
  }
}

export interface FollowAllResult {
  followed: string[]
  requested: string[]
  limit_reached: boolean
  relationships: Record<string, Relationship>
}

export interface UnfollowResult {
  unfollowed: string[]
  relationships: Record<string, Relationship>
}

function search(params: Record<string, string | null | undefined>): string {
  const query = new URLSearchParams()
  for (const [key, value] of Object.entries(params)) {
    if (value) {
      query.set(key, value)
    }
  }
  const text = query.toString()
  return text ? `?${text}` : ''
}

export interface StarterKitExplore {
  picks: StarterKitCard[]
  following: StarterKitCard[]
  following_more: boolean
  topics: string[]
  enabled: boolean
  remote: boolean
  can_create: boolean
  max_items: number
}

export interface StarterKitBrowseParams {
  scope: StarterKitScope
  sort: StarterKitSort
  topic: string | null
  q: string
  languages: string[]
  following?: boolean
  shelves?: boolean
}

export interface StarterKitBrowsePage {
  data: StarterKitCard[]
  meta: { next_offset: number | null }
}

export function fetchStarterKitExplore(scope: StarterKitScope, languages: string[]): Promise<StarterKitExplore> {
  return getJson<StarterKitExplore>(`${V12}/explore${search({ scope, languages: languages.join(',') })}`, {
    skipAuthRedirect: true,
  })
}

export function fetchStarterKitBrowse(params: StarterKitBrowseParams, offset: number): Promise<StarterKitBrowsePage> {
  return getJson<StarterKitBrowsePage>(
    `${V12}${search({
      scope: params.scope,
      sort: params.sort,
      topic: params.topic,
      q: params.q.trim(),
      languages: params.languages.join(','),
      following: params.following ? '1' : null,
      shelves: params.shelves ? '1' : null,
      offset: offset ? String(offset) : null,
    })}`,
    { skipAuthRedirect: true },
  )
}

export function fetchStarterKit(id: string): Promise<StarterKitDetail> {
  return getJson<StarterKitDetail>(`${V12}/${id}`, { skipAuthRedirect: true })
}

export function fetchAccountStarterKits(accountId: string): Promise<AccountStarterKits> {
  return getJson<AccountStarterKits>(`/api/v1.2/accounts/${accountId}/starter-kits`, { skipAuthRedirect: true })
}

export async function searchKitPeople(q: string, kitId: string | null): Promise<StarterKitCandidate[]> {
  const page = await getJson<{ data: StarterKitCandidate[] }>(`${V12}/people${search({ q, kit_id: kitId })}`)
  return page.data
}

export function fetchKitPicker(accountId: string): Promise<StarterKitPicker> {
  return getJson<StarterKitPicker>(`${V12}/picker${search({ account_id: accountId })}`)
}

export async function fetchKitSuggestions(kitId: string | null): Promise<StarterKitCandidate[]> {
  const page = await getJson<{ data: StarterKitCandidate[] }>(`${V12}/suggested${search({ kit_id: kitId })}`)
  return page.data
}

export function followAllInKit(id: string): Promise<FollowAllResult> {
  return postJson<FollowAllResult>(`${V12}/${id}/follow-all`, {})
}

export type KitReportType = 'spam' | 'sensitive' | 'abusive' | 'scam' | 'impersonation' | 'other'

export const KIT_REPORT_TYPES: { value: KitReportType; label: string }[] = [
  { value: 'spam', label: 'Spam' },
  { value: 'sensitive', label: 'Sensitive content that is not marked' },
  { value: 'abusive', label: 'Abusive or harmful' },
  { value: 'scam', label: 'Scam or fraud' },
  { value: 'impersonation', label: 'Impersonation' },
  { value: 'other', label: 'Something else' },
]

export const KIT_REPORT_NOTE_LIMIT = 500

export function reportStarterKit(id: string, type: KitReportType, note: string): Promise<{ reported: boolean }> {
  return postJson<{ reported: boolean }>(`${V12}/${id}/report`, { type, ...(note ? { note } : {}) })
}

export interface WelcomeKit extends StarterKitSummary {
  account: Account | null
  follow_all_count: number
}

export function fetchWelcomeKits(): Promise<{ data: WelcomeKit[]; show: boolean }> {
  return getJson<{ data: WelcomeKit[]; show: boolean }>(`${V12}/welcome`)
}

export function markWelcomeSeen(): Promise<{ seen: boolean }> {
  return postJson<{ seen: boolean }>(`${V12}/welcome/seen`, {})
}

export function resolveStarterKit(url: string): Promise<StarterKitLinkResult> {
  return getJson<StarterKitLinkResult>(`${V12}/resolve?url=${encodeURIComponent(url)}`)
}

export function noteKitFollow(id: string, accountId: string): Promise<{ counted: boolean }> {
  return postJson<{ counted: boolean }>(`${V12}/${id}/followed`, { account_id: accountId })
}

export function unfollowInKit(id: string, accountIds: string[]): Promise<UnfollowResult> {
  return postJson<UnfollowResult>(`${V12}/${id}/unfollow`, { account_ids: accountIds })
}

export async function createStarterKit(input: StarterKitInput): Promise<StarterKit> {
  const res = await postJson<{ collection: StarterKit }>(V1, input)
  return res.collection
}

export async function updateStarterKit(id: string, input: Omit<StarterKitInput, 'account_ids'>): Promise<StarterKit> {
  const res = await putJson<{ collection: StarterKit }>(`${V1}/${id}`, input)
  return res.collection
}

export function deleteStarterKit(id: string): Promise<unknown> {
  return deleteJson(`${V1}/${id}`)
}

export async function addStarterKitAccount(id: string, accountId: string): Promise<StarterKitItemRef> {
  const res = await postJson<{ collection_item: StarterKitItemRef }>(`${V1}/${id}/items`, { account_id: accountId })
  return res.collection_item
}

export function removeStarterKitItem(id: string, itemId: string): Promise<unknown> {
  return deleteJson(`${V1}/${id}/items/${itemId}`)
}

export function leaveStarterKit(id: string, itemId: string): Promise<unknown> {
  return postJson(`${V1}/${id}/items/${itemId}/revoke`, {})
}
