import { getJson, postJson } from '@/lib/http'
import type { Announcement, Instance, Status } from '@/types/pixelfed'

export const LANDING_POSTS_PATH = '/api/v1/timelines/public?local=1&limit=6&_pe=1'

export function fetchInstance(): Promise<Instance> {
  return getJson<Instance>('/api/v1/instance', { skipAuthRedirect: true })
}

export async function fetchLandingPosts(): Promise<Status[]> {
  try {
    return await getJson<Status[]>(LANDING_POSTS_PATH, { skipAuthRedirect: true })
  } catch {
    return []
  }
}

export function fetchAnnouncements(): Promise<Announcement[]> {
  return getJson<Announcement[]>('/api/v1/announcements')
}

export function dismissAnnouncement(id: string): Promise<unknown> {
  return postJson<unknown>(`/api/v1/announcements/${id}/dismiss`)
}
