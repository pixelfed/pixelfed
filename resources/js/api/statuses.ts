import { appConfig } from '@/lib/config'
import { getJson, postJson, putJson } from '@/lib/http'
import type { Status, StatusContext, StatusRevision } from '@/types/pixelfed'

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
  return appConfig.guest ? `/api/v1.2/public/statuses/${id}` : `/api/v1/statuses/${id}`
}

export function fetchStatus(id: string): Promise<Status> {
  return getJson<Status>(`${statusBase(id)}?_pe=1`, { skipAuthRedirect: true })
}

export function fetchContext(id: string): Promise<StatusContext> {
  return getJson<StatusContext>(`${statusBase(id)}/context?_pe=1`, { skipAuthRedirect: true })
}

export function postReply(id: string, status: string): Promise<Status> {
  return postJson<Status>('/api/v1/statuses?_pe=1', { status, in_reply_to_id: id })
}

export function updateStatus(id: string, input: StatusUpdateInput): Promise<Status> {
  return putJson<Status>(`/api/v1/statuses/${id}`, input)
}

export function fetchStatusHistory(id: string): Promise<StatusRevision[]> {
  return getJson<StatusRevision[]>(`/api/v1/statuses/${id}/history`)
}
