import { postJson } from '@/lib/http'
import { getPaginated, type Paginated } from '@/lib/pagination'
import type { Status } from '@/types/pixelfed'

export function fetchArchives(pageUrl: string | null): Promise<Paginated<Status>> {
  return getPaginated<Status>(pageUrl ?? '/api/v1.2/archives?_pe=1&limit=24')
}

export function archiveStatus(id: string): Promise<Status> {
  return postJson<Status>(`/api/v1.2/statuses/${id}/archive?_pe=1`)
}

export function unarchiveStatus(id: string): Promise<Status> {
  return postJson<Status>(`/api/v1.2/statuses/${id}/unarchive?_pe=1`)
}
