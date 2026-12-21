import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
import type { Place, SearchPlace } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'

export const PLACE_NAME_MIN = 2
export const PLACE_NAME_MAX = 60
export const PLACE_NOTE_MAX = 200

const STATE = 'webui.places.region_state'
const PROVINCE = 'webui.places.region_province'
const PREFECTURE = 'webui.places.region_prefecture'
const REGION_KEYS: Record<string, string> = {
  AU: STATE,
  BR: STATE,
  CA: PROVINCE,
  CN: PROVINCE,
  DE: STATE,
  IN: STATE,
  JP: PREFECTURE,
  MX: STATE,
  MY: STATE,
  NG: STATE,
  US: STATE,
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

export function regionLabel(country: string | null | undefined, t: Translate = i18n.global.t): string {
  return t(REGION_KEYS[(country ?? '').toUpperCase()] ?? 'webui.places.region_default')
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

export function placeNameError(name: string, t: Translate = i18n.global.t): string {
  const clean = cleanPlaceName(name)
  const length = [...clean].length
  if (length < PLACE_NAME_MIN || length > PLACE_NAME_MAX) {
    return t('webui.places.name_length', { min: PLACE_NAME_MIN, max: PLACE_NAME_MAX })
  }
  if (/https?:\/\/|www\.|\.[a-z]{2,}\//i.test(clean)) {
    return t('webui.places.name_links')
  }
  if (!/\p{L}/u.test(clean)) {
    return t('webui.places.name_letters')
  }
  return ''
}

export function searchPlaceLine(place: SearchPlace, labelCommunity = true, t: Translate = i18n.global.t): string {
  const area =
    labelCommunity && place.community
      ? [t('webui.places.community_label'), place.state || place.country]
      : [placeArea(place)]
  const posts = place.posts_count
    ? t('webui.places.post_count', { count: formatCount(place.posts_count) }, place.posts_count)
    : t('webui.places.no_posts_yet')
  return [...area, posts].filter(Boolean).join(' · ')
}

export function roundCoordinate(value: number): number {
  return Math.round(value * 100) / 100
}
