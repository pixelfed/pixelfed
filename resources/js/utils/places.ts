import type { Place } from '@/types/pixelfed'

export function placeArea(place: Pick<Place, 'state' | 'country'> | null | undefined): string {
  if (!place) {
    return ''
  }
  return [place.state, place.country].filter((part): part is string => !!part && part.trim() !== '').join(', ')
}
