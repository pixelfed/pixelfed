import { getJson, postJson } from '@/lib/http'
import type { Account, Announcement, Instance, Status } from '@/types/pixelfed'

export interface LandingCreator {
  account: Account
  cover: Status
}

export interface Landing {
  popular: Status[]
  creators: LandingCreator[]
  banner: string | null
}

const EMPTY_LANDING: Landing = { popular: [], creators: [], banner: null }

export function fetchInstance(): Promise<Instance> {
  return getJson<Instance>('/api/v1/instance', { skipAuthRedirect: true })
}

export async function fetchLanding(): Promise<Landing> {
  try {
    return {
      ...EMPTY_LANDING,
      ...(await getJson<Partial<Landing>>('/api/v1.2/public/landing', { skipAuthRedirect: true })),
    }
  } catch {
    return EMPTY_LANDING
  }
}

export function fetchAnnouncements(): Promise<Announcement[]> {
  return getJson<Announcement[]>('/api/v1/announcements')
}

export function dismissAnnouncement(id: string): Promise<unknown> {
  return postJson<unknown>(`/api/v1/announcements/${id}/dismiss`)
}
