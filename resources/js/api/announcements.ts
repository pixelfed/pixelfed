import { getJson, postJson } from '@/lib/http'
import type { SiteAnnouncement, SiteAnnouncementResult } from '@/types/pixelfed'

export async function fetchNextAnnouncement(): Promise<SiteAnnouncement | null> {
  const data = await getJson<{ announcement: SiteAnnouncement | null }>('/api/v1.2/announcements/next', {
    skipAuthRedirect: true,
  })
  return data.announcement ?? null
}

export function respondToAnnouncement(id: string, button: number): Promise<SiteAnnouncementResult> {
  return postJson<SiteAnnouncementResult>(`/api/v1.2/announcements/${encodeURIComponent(id)}/respond`, { button })
}
