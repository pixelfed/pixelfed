import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
import { getJson, patchJson, postJson } from '@/lib/http'
import type {
  DiscoverHideKind,
  DiscoverHome,
  DiscoverPage,
  DiscoverSettings,
  SearchPlace,
  SearchResults,
  Status,
} from '@/types/pixelfed'

export type DiscoverRange = 'daily' | 'monthly' | 'yearly'

export function rangeOptions(t: Translate = i18n.global.t): { value: DiscoverRange; label: string }[] {
  return [
    { value: 'daily', label: t('webui.search.range_today') },
    { value: 'monthly', label: t('webui.search.range_month') },
    { value: 'yearly', label: t('webui.search.range_year') },
  ]
}

export type TrendingKind = 'photos' | 'text'

export function fetchTrending(range: DiscoverRange, kind: TrendingKind = 'photos'): Promise<Status[]> {
  return kind === 'text'
    ? getJson<Status[]>(`/api/v1.2/discover/posts/trending/text?range=${range}`)
    : getJson<Status[]>(`/api/v1.1/discover/posts/trending?range=${range}`)
}

export function lookupHost(query: string): string | null {
  const term = query.trim()
  if (/^https?:\/\//i.test(term)) {
    try {
      return new URL(term).hostname.toLowerCase() || null
    } catch {
      return null
    }
  }
  const handle = /^@?[^\s@]+@([^\s@]+\.[^\s@]+)$/.exec(term)
  return handle ? handle[1].toLowerCase() : null
}

export function search(query: string, signal?: AbortSignal): Promise<SearchResults> {
  const resolve = /@|https?:\/\//.test(query)
  return getJson<SearchResults>(
    `/api/v2.1/search?q=${encodeURIComponent(query)}&limit=20&resolve=${resolve ? 'true' : 'false'}`,
    { signal },
  )
}

export const PLACES_PAGE = 20

export async function searchPlaces(query: string, offset: number, signal?: AbortSignal): Promise<SearchPlace[]> {
  const params = new URLSearchParams({ q: query, type: 'places', limit: String(PLACES_PAGE), offset: String(offset) })
  const results = await getJson<SearchResults>(`/api/v2.1/search?${params}`, { signal })
  return results.places ?? []
}

export function fetchDiscoverHome(): Promise<DiscoverHome> {
  return getJson<DiscoverHome>('/api/v1.2/discover', { skipAuthRedirect: true })
}

export function fetchDiscoverPosts(feed: string, cursor: string | null): Promise<DiscoverPage> {
  const query = new URLSearchParams({ feed })
  if (cursor) {
    query.set('cursor', cursor)
  }
  return getJson<DiscoverPage>(`/api/v1.2/discover/posts?${query.toString()}`, { skipAuthRedirect: true })
}

export function fetchDiscoverSettings(): Promise<DiscoverSettings> {
  return getJson<DiscoverSettings>('/api/v1.2/discover/settings')
}

export function updateDiscoverSettings(patch: Partial<DiscoverSettings>): Promise<DiscoverSettings> {
  return patchJson<DiscoverSettings>('/api/v1.2/discover/settings', patch)
}

export function resetDiscover(): Promise<DiscoverSettings> {
  return postJson<DiscoverSettings>('/api/v1.2/discover/reset', {})
}

export function hideFromDiscover(statusId: string, kind: DiscoverHideKind): Promise<unknown> {
  return postJson('/api/v1.2/discover/hide', { status_id: statusId, kind })
}

export function unhideFromDiscover(statusId: string, kind: DiscoverHideKind): Promise<unknown> {
  return postJson('/api/v1.2/discover/unhide', { status_id: statusId, kind })
}
