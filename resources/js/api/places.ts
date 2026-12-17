import { getJson } from '@/lib/http'
import type { CursorPage, Place, Status } from '@/types/pixelfed'

export function fetchPlace(id: string): Promise<Place> {
  return getJson<Place>(`/api/v1.2/places/${encodeURIComponent(id)}`)
}

export function fetchPlaceStatuses(id: string, cursor: string | null): Promise<CursorPage<Status>> {
  const params = new URLSearchParams({ limit: '24' })
  if (cursor) {
    params.set('cursor', cursor)
  }
  return getJson<CursorPage<Status>>(`/api/v1.2/places/${encodeURIComponent(id)}/statuses?${params}`)
}
