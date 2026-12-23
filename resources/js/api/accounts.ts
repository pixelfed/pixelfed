import { loadRelationship } from '@/api/follows'
import { appConfig } from '@/lib/config'
import { deleteJson, getJson, postJson } from '@/lib/http'
import { getPaginated, type Paginated } from '@/lib/pagination'
import type {
  Account,
  AccountDetails,
  BackfillState,
  ProfileCard,
  ProfilePage,
  Relationship,
  Status,
} from '@/types/pixelfed'

export type AccountFeed = 'posts' | 'all' | 'shares'

export function fetchSuggestedAccounts(url: string | null = null): Promise<Paginated<Account>> {
  return getPaginated<Account>(url ?? '/api/v1.2/discover/accounts/popular')
}

export function dismissSuggestion(id: string): Promise<Record<string, never>> {
  return deleteJson<Record<string, never>>(`/api/v1/suggestions/${encodeURIComponent(id)}`)
}

export function fetchAccount(id: string): Promise<Account> {
  return getJson<Account>(`/api/v1/accounts/${encodeURIComponent(id)}`)
}

export function lookupAccount(acct: string): Promise<Account> {
  return getJson<Account>(`/api/v1/accounts/lookup?acct=${encodeURIComponent(acct)}&_pe=1`, {
    skipAuthRedirect: true,
  })
}

export function fetchProfile(acct: string): Promise<ProfilePage> {
  return getJson<ProfilePage>(`/api/v1.2/profiles/${encodeURIComponent(acct)}`, {
    skipAuthRedirect: true,
  })
}

export function fetchProfileBackfill(acct: string): Promise<{ backfill: BackfillState | null }> {
  return getJson<{ backfill: BackfillState | null }>(`/api/v1.2/profiles/${encodeURIComponent(acct)}/backfill`, {
    skipAuthRedirect: true,
  })
}

export function fetchProfileCard(acct: string): Promise<ProfileCard> {
  return getJson<ProfileCard>(`/api/v1.2/profiles/${encodeURIComponent(acct)}/card`, {
    skipAuthRedirect: true,
  })
}

export function fetchAccountDetails(acct: string): Promise<AccountDetails> {
  return getJson<AccountDetails>(`/api/v1.2/profiles/${encodeURIComponent(acct)}/details`, {
    skipAuthRedirect: true,
  })
}

export function fetchMutuals(id: string): Promise<Account[]> {
  return getJson<Account[]>(`/api/v1.1/accounts/mutuals/${id}`)
}

export function fetchAccountStatuses(id: string, feed: AccountFeed, maxId: string | null): Promise<Paginated<Status>> {
  const filter =
    feed === 'shares' ? 'only_reposts=1' : feed === 'all' ? 'exclude_replies=1' : 'only_media=1&exclude_replies=1'
  const cursor = maxId ? `&max_id=${encodeURIComponent(maxId)}` : ''
  const base = appConfig.guest ? `/api/v1.2/public/accounts/${id}/statuses` : `/api/v1.2/accounts/${id}/statuses`
  return getPaginated<Status>(`${base}?_pe=1&${filter}&limit=21${cursor}`, {
    skipAuthRedirect: true,
  })
}

export function fetchRelationship(id: string): Promise<Relationship | null> {
  return loadRelationship(id)
}

export function followAccount(id: string): Promise<Relationship> {
  return postJson<Relationship>(`/api/v1/accounts/${id}/follow`)
}

export function unfollowAccount(id: string): Promise<Relationship> {
  return postJson<Relationship>(`/api/v1/accounts/${id}/unfollow`)
}
