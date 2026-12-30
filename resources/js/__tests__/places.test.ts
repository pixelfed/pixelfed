import { describe, expect, it } from 'vitest'
import {
  cleanPlaceName,
  localeCountry,
  placeArea,
  placeLabel,
  placeNameError,
  regionLabel,
  roundCoordinate,
  searchPlaceLine,
} from '@/utils/places'
import type { SearchPlace } from '@/types/pixelfed'

describe('placeArea', () => {
  it('joins the province and country', () => {
    expect(placeArea({ state: 'Ohio', country: 'USA' })).toBe('Ohio, USA')
  })

  it('skips missing or blank parts', () => {
    expect(placeArea({ state: null, country: 'USA' })).toBe('USA')
    expect(placeArea({ state: ' ', country: 'Canada' })).toBe('Canada')
    expect(placeArea(null)).toBe('')
  })
})

describe('placeLabel', () => {
  it('puts the name before the area', () => {
    expect(placeLabel({ name: 'Grovedale', state: 'Alberta', country: 'Canada' })).toBe('Grovedale, Alberta, Canada')
    expect(placeLabel({ name: 'Monaco', state: null, country: null })).toBe('Monaco')
    expect(placeLabel(null)).toBe('')
  })
})

describe('regionLabel', () => {
  it('names the first level the way the country does', () => {
    expect(regionLabel('CA')).toBe('Province')
    expect(regionLabel('us')).toBe('State')
    expect(regionLabel('JP')).toBe('Prefecture')
    expect(regionLabel('FR')).toBe('Region')
    expect(regionLabel(null)).toBe('Region')
  })
})

describe('localeCountry', () => {
  const codes = ['CA', 'US', 'TW']

  it('reads the region from the first known locale', () => {
    expect(localeCountry(['en-CA', 'en-US'], codes)).toBe('CA')
    expect(localeCountry(['fr', 'en_us'], codes)).toBe('US')
    expect(localeCountry(['zh-Hant-TW'], codes)).toBe('TW')
  })

  it('returns nothing for unknown or bare languages', () => {
    expect(localeCountry(['en', 'de-DE'], codes)).toBe('')
    expect(localeCountry([], codes)).toBe('')
  })
})

describe('placeNameError', () => {
  it('accepts ordinary names', () => {
    expect(placeNameError('  Grovedale  ')).toBe('')
    expect(placeNameError('Ōtautahi')).toBe('')
    expect(placeNameError('Saint-Jean-sur-Richelieu')).toBe('')
  })

  it('rejects short, long, link and letterless names', () => {
    expect(placeNameError('a')).toBe('Place names are 2 to 60 characters.')
    expect(placeNameError('x'.repeat(61))).toBe('Place names are 2 to 60 characters.')
    expect(placeNameError('https://spam.example')).toBe('Place names cannot be links.')
    expect(placeNameError('www.spam.example')).toBe('Place names cannot be links.')
    expect(placeNameError('1234')).toBe('Place names need at least one letter.')
  })

  it('collapses spaces', () => {
    expect(cleanPlaceName(' Grande   Prairie ')).toBe('Grande Prairie')
  })
})

describe('roundCoordinate', () => {
  it('keeps two decimals', () => {
    expect(roundCoordinate(55.171234)).toBe(55.17)
    expect(roundCoordinate(-118.79499)).toBe(-118.79)
  })
})

describe('searchPlaceLine', () => {
  const place: SearchPlace = {
    id: '1',
    slug: 'banff',
    name: 'Banff',
    state: 'Alberta',
    country: 'Canada',
    country_code: 'CA',
    url: '',
    community: false,
    pending: false,
    approximate: false,
    posts_count: 12480,
    previews: [],
  }

  it('shows the area and post count', () => {
    expect(searchPlaceLine(place)).toBe('Alberta, Canada · 12,480 posts')
  })

  it('names community places and empty ones', () => {
    expect(searchPlaceLine({ ...place, community: true, posts_count: 1 })).toBe('Community · Alberta · 1 post')
    expect(searchPlaceLine({ ...place, state: null, posts_count: 0 })).toBe('Canada · No posts yet')
    expect(searchPlaceLine({ ...place, community: true }, false)).toBe('Alberta, Canada · 12,480 posts')
  })
})
