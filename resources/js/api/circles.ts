import { deleteJson, getJson, patchJson, postJson } from '@/lib/http'
import type { Account, Circle } from '@/types/pixelfed'

export const CIRCLE_MAX_MEMBERS = 25

export const CIRCLE_NAME_MAX = 60

export interface SavedCircle extends Circle {
  skipped: string[]
}

export function fetchOwnCircles(): Promise<Circle[]> {
  return getJson<Circle[]>('/api/v1.2/circles')
}

export function fetchCircleMemberships(): Promise<Circle[]> {
  return getJson<Circle[]>('/api/v1.2/circles/memberships')
}

export function createCircle(name: string, accountIds: string[]): Promise<SavedCircle> {
  return postJson<SavedCircle>('/api/v1.2/circles', { name, account_ids: accountIds })
}

export function renameCircle(id: string, name: string): Promise<Circle> {
  return patchJson<Circle>(`/api/v1.2/circles/${id}`, { name })
}

export function deleteCircle(id: string): Promise<{ deleted: boolean }> {
  return deleteJson<{ deleted: boolean }>(`/api/v1.2/circles/${id}`)
}

export function fetchCircleMembers(id: string): Promise<Account[]> {
  return getJson<Account[]>(`/api/v1.2/circles/${id}/members`)
}

export function addCircleMembers(id: string, accountIds: string[]): Promise<SavedCircle> {
  return postJson<SavedCircle>(`/api/v1.2/circles/${id}/members`, { account_ids: accountIds })
}

export function removeCircleMember(id: string, accountId: string): Promise<Circle> {
  return deleteJson<Circle>(`/api/v1.2/circles/${id}/members/${accountId}`)
}

export function leaveCircle(id: string): Promise<{ left: boolean }> {
  return postJson<{ left: boolean }>(`/api/v1.2/circles/${id}/leave`)
}

export function muteCircle(id: string): Promise<Circle> {
  return postJson<Circle>(`/api/v1.2/circles/${id}/mute`)
}

export function unmuteCircle(id: string): Promise<Circle> {
  return deleteJson<Circle>(`/api/v1.2/circles/${id}/mute`)
}

export function fetchCircleEligibility(ids: string[]): Promise<Record<string, boolean>> {
  const query = ids.map((id) => `account_ids[]=${encodeURIComponent(id)}`).join('&')
  return getJson<Record<string, boolean>>(`/api/v1.2/circles/eligibility?${query}`)
}
