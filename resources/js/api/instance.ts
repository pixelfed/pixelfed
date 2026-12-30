import { getJson, postJson } from '@/lib/http'
import type { LandingLayoutKey } from '@/lib/landingLayouts'
import type { Account, Announcement, Instance, Status } from '@/types/pixelfed'

export interface LandingCreator {
  account: Account
  cover: Status
  more?: Status[]
}

export interface Landing {
  layout: LandingLayoutKey
  sections: Record<string, boolean>
  options: { grid?: number; open_on?: 'popular' | 'featured'; who?: 'rotate' | 'first' }
  copy: Record<string, string>
  min_likes: number
  popular: Status[]
  creators: LandingCreator[]
  featured: Status[]
  spotlight: string | null
  run_by: Account | null
  since: string | null
  banner: string | null
}

export const EMPTY_LANDING: Landing = {
  layout: 'gallery',
  sections: { popular: true, creators: true, about: true, guidelines: true },
  options: {},
  copy: {},
  min_likes: 0,
  popular: [],
  creators: [],
  featured: [],
  spotlight: null,
  run_by: null,
  since: null,
  banner: null,
}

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
