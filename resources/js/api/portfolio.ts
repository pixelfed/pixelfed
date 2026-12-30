import { getJson, putJson } from '@/lib/http'
import type {
  PortfolioAccount,
  PortfolioCover,
  PortfolioGallery,
  PortfolioPost,
  PortfolioSettings,
} from '@/portfolio/types'

export interface PortfolioSettingsResponse {
  settings: PortfolioSettings
  url: string
  rss_url: string
  account: PortfolioAccount
  available: boolean
  searchable: boolean
  items_count: number
  limits: {
    items: number
    galleries: number
    title: number
    tagline: number
    statement: number
    cv: number
    cv_label: number
  }
}

export interface PortfolioPreviewResponse {
  posts: PortfolioPost[]
  galleries: PortfolioGallery[]
  cover: PortfolioCover | null
}

export type PortfolioSettingsUpdate = Partial<Omit<PortfolioSettings, 'colors'>>

export function fetchPortfolioSettings(): Promise<PortfolioSettingsResponse> {
  return getJson<PortfolioSettingsResponse>('/api/v1.2/settings/portfolio')
}

export function updatePortfolioSettings(input: PortfolioSettingsUpdate): Promise<PortfolioSettingsResponse> {
  return putJson<PortfolioSettingsResponse>('/api/v1.2/settings/portfolio', input)
}

export function fetchPortfolioItems(): Promise<{ data: PortfolioPost[]; meta: { limit: number } }> {
  return getJson('/api/v1.2/settings/portfolio/items')
}

export function updatePortfolioItems(ids: string[]): Promise<{ data: PortfolioPost[]; meta: { limit: number } }> {
  return putJson('/api/v1.2/settings/portfolio/items', { ids })
}

export function fetchPortfolioPreview(params: {
  source: string
  sensitive: string
  galleries: string[]
  coverStatusId: string | null
}): Promise<PortfolioPreviewResponse> {
  const search = new URLSearchParams({
    source: params.source,
    sensitive: params.sensitive,
    galleries: params.galleries.join(','),
  })
  if (params.coverStatusId) {
    search.set('cover_status_id', params.coverStatusId)
  }
  return getJson<PortfolioPreviewResponse>(`/api/v1.2/settings/portfolio/preview?${search.toString()}`)
}

export function fetchPortfolioLink(username: string): Promise<{ url: string }> {
  return getJson<{ url: string }>(`/api/v1.2/portfolio/${encodeURIComponent(username)}/link`, {
    skipAuthRedirect: true,
  })
}
