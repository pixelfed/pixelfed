import type { SettableCommentPolicy } from '@/api/compose'
import { deleteJson, getJson, patchJson, postJson } from '@/lib/http'
import { getPaginated, type Paginated } from '@/lib/pagination'
import type { Account, CommentPolicy, Status } from '@/types/pixelfed'

export type CanComment = 'yes' | 'ask' | 'no'

export interface CommentSettings {
  policy: CommentPolicy
  locked: boolean
  comments_count: number
  can_comment: CanComment
  hide_new_accounts?: boolean
  pending_count?: number
}

export interface CommentSettingsInput {
  policy?: SettableCommentPolicy
  locked?: boolean
  hide_new_accounts?: boolean
}

export interface CommentRequest {
  comment_revision: number
  id: string
  created_at: string | null
  status: Status
}

export interface CommentDecision {
  id: string
  status_id: string
  state: 'pending' | 'admitted' | 'declined' | 'removed' | 'withdrawn'
}

export interface CommentBlock {
  id: string
  account: Account | null
  domain: string | null
  status_id: string | null
  created_at: string | null
}

export interface CommentBlockInput {
  account_id?: string
  domain?: string
  status_id?: string
}

export interface ProtectedReach {
  followers: number
  reachable: number
}

export function fetchCommentSettings(id: string): Promise<CommentSettings> {
  return getJson<CommentSettings>(`/api/v1.2/statuses/${id}/comment-settings`)
}

export function updateCommentSettings(id: string, input: CommentSettingsInput): Promise<CommentSettings> {
  return patchJson<CommentSettings>(`/api/v1.2/statuses/${id}/comment-settings`, input)
}

export function fetchCommentRequests(id: string, pageUrl: string | null): Promise<Paginated<CommentRequest>> {
  return getPaginated<CommentRequest>(pageUrl ?? `/api/v1.2/statuses/${id}/comment-requests?limit=20`)
}

export function approveCommentRequest(id: string, revision: number): Promise<CommentDecision> {
  return postJson<CommentDecision>(`/api/v1.2/comment-requests/${id}/approve`, { comment_revision: revision })
}

export function declineCommentRequest(id: string, revision: number): Promise<CommentDecision> {
  return postJson<CommentDecision>(`/api/v1.2/comment-requests/${id}/decline`, { comment_revision: revision })
}

export function removeComment(statusId: string, commentId: string): Promise<CommentDecision> {
  return deleteJson<CommentDecision>(`/api/v1.2/statuses/${statusId}/comments/${commentId}`)
}

export function fetchCommentBlocks(statusId: string | null): Promise<CommentBlock[]> {
  return getJson<CommentBlock[]>(
    statusId ? `/api/v1.2/comment-blocks?status_id=${encodeURIComponent(statusId)}` : '/api/v1.2/comment-blocks',
  )
}

export function createCommentBlock(input: CommentBlockInput): Promise<CommentBlock> {
  return postJson<CommentBlock>('/api/v1.2/comment-blocks', input)
}

export function deleteCommentBlock(id: string): Promise<{ id: string; deleted: boolean }> {
  return deleteJson<{ id: string; deleted: boolean }>(`/api/v1.2/comment-blocks/${id}`)
}

export function fetchProtectedReach(): Promise<ProtectedReach> {
  return getJson<ProtectedReach>('/api/v1.2/compose/protected-reach')
}
