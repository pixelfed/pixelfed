import { describe, expect, it } from 'vitest'
import {
  clamp,
  hexColor,
  linkLabel,
  MAX_LINK_LENGTH,
  MAX_TEXT_LENGTH,
  minPhotoZoom,
  normalizeHashtag,
  normalizeLink,
  pollError,
  snapAngle,
  textError,
} from '@/utils/storyCanvas'

describe('hexColor', () => {
  it('normalizes valid colors and rejects the rest', () => {
    expect(hexColor(' #ff2d55 ')).toBe('#FF2D55')
    expect(hexColor('#fff')).toBeNull()
    expect(hexColor('ff2d55')).toBeNull()
    expect(hexColor('#GG2D55')).toBeNull()
  })
})

describe('textError', () => {
  it('validates sticker text', () => {
    expect(textError('   ')).toBe('Type something first.')
    expect(textError('Hello, world!')).toBeNull()
    expect(textError('a'.repeat(MAX_TEXT_LENGTH))).toBeNull()
    expect(textError('a'.repeat(MAX_TEXT_LENGTH + 1))).toContain(String(MAX_TEXT_LENGTH))
    expect(textError('héllo')).toBe('Use letters A to Z, numbers, punctuation and emoji.')
  })
})

describe('normalizeHashtag', () => {
  it('adds a single leading hash and enforces the allowed characters', () => {
    expect(normalizeHashtag('summer')).toBe('#summer')
    expect(normalizeHashtag('  ##summer_24 ')).toBe('#summer_24')
    expect(normalizeHashtag('two words')).toBeNull()
    expect(normalizeHashtag('')).toBeNull()
    expect(normalizeHashtag('a'.repeat(30))).toBeNull()
  })
})

describe('normalizeLink', () => {
  it('adds https when the scheme is missing', () => {
    expect(normalizeLink('example.com/path')).toEqual({ url: 'https://example.com/path' })
  })

  it('rejects empty input, other schemes and non-links', () => {
    expect(normalizeLink('  ')).toEqual({ error: 'Paste a link first.' })
    expect(normalizeLink('http://example.com')).toEqual({ error: 'Use a link that starts with https://' })
    expect(normalizeLink('javascript:alert(1)')).toEqual({ error: 'Use a link that starts with https://' })
    expect(normalizeLink('localhost')).toEqual({ error: "That doesn't look like a link." })
    expect(normalizeLink('https://exa mple.com')).toEqual({ error: "That doesn't look like a link." })
  })

  it('rejects links that are too long', () => {
    const result = normalizeLink(`https://example.com/${'a'.repeat(MAX_LINK_LENGTH)}`)
    expect(result).toEqual({ error: `Keep the link under ${MAX_LINK_LENGTH} characters.` })
  })
})

describe('linkLabel', () => {
  it('shows the host, and the path when it is short', () => {
    expect(linkLabel('https://www.example.com/')).toBe('example.com')
    expect(linkLabel('https://example.com/about/')).toBe('example.com/about')
    expect(linkLabel(`https://example.com/${'a'.repeat(40)}`)).toBe('example.com')
  })

  it('returns the input when it is not a URL', () => {
    expect(linkLabel('nope')).toBe('nope')
  })
})

describe('geometry helpers', () => {
  it('clamps', () => {
    expect(clamp(5, 0, 3)).toBe(3)
    expect(clamp(-1, 0, 3)).toBe(0)
    expect(clamp(2, 0, 3)).toBe(2)
  })

  it('allows zooming out only when the photo does not match the story ratio', () => {
    expect(minPhotoZoom({ width: 1080, height: 1920 })).toBe(1)
    expect(minPhotoZoom({ width: 1920, height: 1080 })).toBeLessThan(1)
  })

  it('snaps angles near the stops and rounds elsewhere', () => {
    expect(snapAngle(3)).toBe(0)
    expect(snapAngle(-88)).toBe(-90)
    expect(snapAngle(93)).toBe(90)
    expect(snapAngle(-178)).toBe(180)
    expect(snapAngle(190)).toBe(-170)
    expect(snapAngle(30.4)).toBe(30)
  })
})

describe('pollError', () => {
  it('accepts a valid poll', () => {
    expect(pollError('Best color?', ['Red', 'Blue'])).toBeNull()
  })

  it('reports the first problem', () => {
    expect(pollError(' ', ['A', 'B'])).toBe('Ask a question first.')
    expect(pollError('Q?', ['A', ' '])).toBe('Add at least 2 options.')
    expect(pollError('Q?', ['A', 'B', ''])).toBe('Fill in or remove the empty option.')
    expect(pollError('Q?', ['Yes', 'yes'])).toBe('Each option needs to be different.')
    expect(pollError('Q?', ['A', 'Bé'])).toBe('Use letters A to Z, numbers, punctuation and emoji.')
  })
})
