import { getJson, postJson } from '@/lib/http'
import type { GroupCounts } from '@/types/groups'

export interface UnreadCounts {
  notifications: number
  follow_requests: number
  messages: { primary: number; requests: number }
  groups: GroupCounts
}

export function fetchCounts(): Promise<UnreadCounts> {
  return getJson<UnreadCounts>('/api/v1.2/counts')
}

export function markNotificationsRead(): Promise<UnreadCounts> {
  return postJson<UnreadCounts>('/api/v1.2/notifications/read')
}
