import { getJson, postJson } from '@/lib/http'
import type {
  CursorPage,
  Place,
  PlaceCountry,
  PlaceInput,
  PlaceRegion,
  PlaceSuggestionInput,
  Status,
} from '@/types/pixelfed'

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

export function fetchPlaceCountries(): Promise<PlaceCountry[]> {
  return getJson<PlaceCountry[]>('/api/v1.2/places/countries')
}

export function fetchPlaceRegions(country: string): Promise<PlaceRegion[]> {
  return getJson<PlaceRegion[]>(`/api/v1.2/places/countries/${encodeURIComponent(country)}/regions`)
}

export function createPlace(input: PlaceInput): Promise<Place> {
  return postJson<Place>('/api/v1.2/places', input)
}

export function suggestPlaceEdit(id: string, input: PlaceSuggestionInput): Promise<{ suggested: boolean }> {
  return postJson<{ suggested: boolean }>(`/api/v1.2/places/${encodeURIComponent(id)}/suggestions`, input)
}
