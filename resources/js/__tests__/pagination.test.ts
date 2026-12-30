import { describe, expect, it } from 'vitest'
import { keepPe, parseLinkHeader } from '@/lib/pagination'

describe('parseLinkHeader', () => {
  it('returns nulls when the header is missing or empty', () => {
    expect(parseLinkHeader(undefined)).toEqual({ next: null, prev: null })
    expect(parseLinkHeader(null)).toEqual({ next: null, prev: null })
    expect(parseLinkHeader('')).toEqual({ next: null, prev: null })
  })

  it('reads next and prev links', () => {
    const header = '<https://example.test/api?max_id=10>; rel="next", <https://example.test/api?min_id=20>; rel="prev"'
    expect(parseLinkHeader(header)).toEqual({
      next: 'https://example.test/api?max_id=10',
      prev: 'https://example.test/api?min_id=20',
    })
  })

  it('accepts unquoted rel values and ignores unknown or malformed parts', () => {
    const header = '<https://example.test/a>; rel=next, <https://example.test/b>; rel="last", garbage'
    expect(parseLinkHeader(header)).toEqual({ next: 'https://example.test/a', prev: null })
  })
})

describe('keepPe', () => {
  it('passes null through', () => {
    expect(keepPe(null)).toBeNull()
  })

  it('appends _pe=1 with the right separator', () => {
    expect(keepPe('/api/feed')).toBe('/api/feed?_pe=1')
    expect(keepPe('/api/feed?max_id=3')).toBe('/api/feed?max_id=3&_pe=1')
  })

  it('does not add it twice', () => {
    expect(keepPe('/api/feed?_pe=1')).toBe('/api/feed?_pe=1')
    expect(keepPe('/api/feed?_pe=1&max_id=3')).toBe('/api/feed?_pe=1&max_id=3')
  })
})
