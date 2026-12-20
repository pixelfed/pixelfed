import type { Place } from '@/types/pixelfed'

export const PLACE_NAME_MIN = 2
export const PLACE_NAME_MAX = 60
export const PLACE_NOTE_MAX = 200

const REGION_LABELS: Record<string, string> = {
  AU: 'State',
  BR: 'State',
  CA: 'Province',
  CN: 'Province',
  DE: 'State',
  IN: 'State',
  JP: 'Prefecture',
  MX: 'State',
  MY: 'State',
  NG: 'State',
  US: 'State',
}

export function placeArea(place: Pick<Place, 'state' | 'country'> | null | undefined): string {
  if (!place) {
    return ''
  }
  return [place.state, place.country].filter((part): part is string => !!part && part.trim() !== '').join(', ')
}

export function placeLabel(place: Pick<Place, 'name' | 'state' | 'country'> | null | undefined): string {
  if (!place) {
    return ''
  }
  return [place.name, placeArea(place)].filter(Boolean).join(', ')
}

export function regionLabel(country: string | null | undefined): string {
  return REGION_LABELS[(country ?? '').toUpperCase()] ?? 'Region'
}

export function localeCountry(locales: readonly string[], codes: readonly string[]): string {
  const known = new Set(codes.map((code) => code.toUpperCase()))
  for (const locale of locales) {
    const match = /^[a-z]{2,3}(?:[-_][A-Za-z]{4})?[-_]([A-Za-z]{2})\b/.exec(locale.trim())
    const code = match?.[1]?.toUpperCase()
    if (code && known.has(code)) {
      return code
    }
  }
  return ''
}

export function cleanPlaceName(name: string): string {
  return name.replace(/\s+/g, ' ').trim()
}

export function placeNameError(name: string): string {
  const clean = cleanPlaceName(name)
  const length = [...clean].length
  if (length < PLACE_NAME_MIN || length > PLACE_NAME_MAX) {
    return `Place names are ${PLACE_NAME_MIN} to ${PLACE_NAME_MAX} characters.`
  }
  if (/https?:\/\/|www\.|\.[a-z]{2,}\//i.test(clean)) {
    return 'Place names cannot be links.'
  }
  if (!/\p{L}/u.test(clean)) {
    return 'Place names need at least one letter.'
  }
  return ''
}

export function roundCoordinate(value: number): number {
  return Math.round(value * 100) / 100
}
