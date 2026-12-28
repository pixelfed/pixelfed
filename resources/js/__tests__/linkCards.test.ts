import { describe, expect, it } from 'vitest'
import { findUrls, splitLinks } from '@/utils/linkCards'

describe('findUrls', () => {
  it('keeps balanced parentheses in a url', () => {
    expect(findUrls('see https://en.wikipedia.org/wiki/Pixelfed_(software).')).toEqual([
      'https://en.wikipedia.org/wiki/Pixelfed_(software)',
    ])
  })

  it('drops a closing parenthesis that wraps the url', () => {
    expect(findUrls('(see https://example.com/a)')).toEqual(['https://example.com/a'])
  })
})

describe('splitLinks', () => {
  it('links the whole url when it ends in a balanced parenthesis', () => {
    const parts = splitLinks('read https://en.wikipedia.org/wiki/Foo_(bar) now')
    expect(parts.map((part) => part.text)).toEqual(['read ', 'https://en.wikipedia.org/wiki/Foo_(bar)', ' now'])
  })
})
