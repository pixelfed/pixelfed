import { getJson } from '@/lib/http'
import type { SearchResults, Status } from '@/types/pixelfed'

export type DiscoverRange = 'daily' | 'monthly' | 'yearly'

export const RANGES: { value: DiscoverRange; label: string }[] = [
  { value: 'daily', label: 'Today' },
  { value: 'monthly', label: 'This month' },
  { value: 'yearly', label: 'This year' },
]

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
    `/api/v2/search?q=${encodeURIComponent(query)}&limit=20&resolve=${resolve ? 'true' : 'false'}&_pe=1`,
    { signal },
  )
}
