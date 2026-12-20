import { describe, expect, it } from 'vitest'
import { placeArea } from '@/utils/places'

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
