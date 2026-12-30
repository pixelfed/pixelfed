import { getJson, putJson } from '@/lib/http'
import type { AltTextCounts, AltTextPage, AltTextSaved, AltTextSquares } from '@/types/altText'

const BASE = '/api/v1.2/alt-text'

export function fetchMissingAltText(cursor: string | null): Promise<AltTextPage> {
  return getJson<AltTextPage>(cursor ? `${BASE}?cursor=${encodeURIComponent(cursor)}` : BASE)
}

export function fetchAltTextSummary(): Promise<AltTextCounts> {
  return getJson<AltTextCounts>(`${BASE}/summary`)
}

export function fetchAltTextSquares(): Promise<AltTextSquares> {
  return getJson<AltTextSquares>(`${BASE}/squares`)
}

export function saveAltText(id: string, description: string): Promise<AltTextSaved> {
  return putJson<AltTextSaved>(`${BASE}/${id}`, { description })
}
