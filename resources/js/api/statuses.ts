import type { Visibility } from '@/api/compose'
import { appConfig } from '@/lib/config'
import { deleteJson, getJson, postJson, putJson } from '@/lib/http'
import type { Account, BackfillState, QuoteApproval, Status, StatusRevision } from '@/types/pixelfed'

export interface StatusLocation {
  id: string | number
  name: string
  country: string | null
}

export interface StatusUpdateInput {
  status: string
  spoiler_text: string
  sensitive: boolean
  media_ids?: string[]
  location: StatusLocation | null
}

function action(id: string, name: string): Promise<Status> {
  return postJson<Status>(`/api/v1/statuses/${id}/${name}?_pe=1`)
}

export const favourite = (id: string) => action(id, 'favourite')
export const unfavourite = (id: string) => action(id, 'unfavourite')
export const reblog = (id: string) => action(id, 'reblog')
export const unreblog = (id: string) => action(id, 'unreblog')
export const bookmark = (id: string) => action(id, 'bookmark')
export const unbookmark = (id: string) => action(id, 'unbookmark')

function statusBase(id: string): string {
  return appConfig.guest ? `/api/v1.2/public/statuses/${id}` : `/api/v1.2/statuses/${id}`
}

export function fetchStatus(id: string): Promise<Status> {
  return getJson<Status>(`${statusBase(id)}?_pe=1`, { skipAuthRedirect: true })
}

export type CommentSort = 'oldest' | 'newest' | 'popular'

export type ReplyBackfill = BackfillState

export interface CommentPage {
  data: Status[]
  meta: { next_cursor: string | null; backfill?: ReplyBackfill | null }
}

export function fetchComments(id: string, sort: CommentSort, cursor: string | null, limit = 20): Promise<CommentPage> {
  const params = new URLSearchParams({ sort, limit: String(limit) })
  if (cursor) {
    params.set('cursor', cursor)
  }
  return getJson<CommentPage>(`/api/v1.2/statuses/${id}/comments?${params.toString()}`, { skipAuthRedirect: true })
}

export function fetchReplyBackfill(id: string): Promise<{ backfill: ReplyBackfill | null }> {
  return getJson<{ backfill: ReplyBackfill | null }>(`/api/v1.2/statuses/${id}/comments/backfill`, {
    skipAuthRedirect: true,
  })
}

export type ReactionKind = 'likes' | 'shares'

export interface PeoplePage {
  data: Account[]
  meta: { next_cursor: string | null }
}

export function fetchReactions(
  id: string,
  kind: ReactionKind,
  query: string,
  cursor: string | null,
  limit = 40,
): Promise<PeoplePage> {
  const params = new URLSearchParams({ limit: String(limit) })
  if (query) {
    params.set('q', query)
  }
  if (cursor) {
    params.set('cursor', cursor)
  }
  return getJson<PeoplePage>(`/api/v1.2/statuses/${id}/${kind}?${params.toString()}`, { skipAuthRedirect: true })
}

export interface StatusPage {
  data: Status[]
  meta: { next_cursor: string | null }
}

export function fetchQuotes(id: string, cursor: string | null, limit = 20): Promise<StatusPage> {
  const params = new URLSearchParams({ limit: String(limit) })
  if (cursor) {
    params.set('cursor', cursor)
  }
  return getJson<StatusPage>(`/api/v1.2/statuses/${id}/quotes?${params.toString()}`, { skipAuthRedirect: true })
}

export function fetchQuoteApproval(id: string): Promise<QuoteApproval> {
  return getJson<QuoteApproval>(`/api/v1.2/statuses/${id}/quote_approval`, { skipAuthRedirect: true })
}

export interface ReplyInput {
  status: string
  visibility: Visibility
  sensitive?: boolean
  spoiler_text?: string
  media_ids?: string[]
  language?: string
}

export function postReply(id: string, input: ReplyInput): Promise<Status> {
  return postJson<Status>('/api/v1/statuses?_pe=1', { ...input, in_reply_to_id: id })
}

export function updatePost(id: string, input: StatusUpdateInput & { license?: number }): Promise<Status> {
  return putJson<Status>(`/api/v1.2/statuses/${id}`, input)
}

export function updateStatus(id: string, input: StatusUpdateInput): Promise<Status> {
  return putJson<Status>(`/api/v1/statuses/${id}`, input)
}

export function fetchStatusHistory(id: string): Promise<StatusRevision[]> {
  return getJson<StatusRevision[]>(`/api/v1/statuses/${id}/history`)
}

export function pinStatus(id: string): Promise<Status> {
  return postJson<Status>(`/api/v1/statuses/${id}/pin`)
}

export function unpinStatus(id: string): Promise<Status> {
  return postJson<Status>(`/api/v1/statuses/${id}/unpin`)
}

export function deleteStatus(id: string): Promise<{ id: string }> {
  return deleteJson<{ id: string }>(`/api/v1.2/statuses/${id}`)
}
