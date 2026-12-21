import * as fc from 'fast-check'
import { describe, expect, it } from 'vitest'
import { resolveLocale } from '../i18n'

const bundle = new Set(
  Object.keys(import.meta.glob('../i18n/locales/*.json')).map((p) => p.slice(p.lastIndexOf('/') + 1, -'.json'.length)),
)

const known = [...bundle]
const mixCase = (s: string, flips: boolean[]) =>
  [...s].map((c, i) => (flips[i % Math.max(flips.length, 1)] ? c.toUpperCase() : c.toLowerCase())).join('')

const tag = fc.oneof(
  fc.string(),
  fc.constantFrom('', ' ', '-', '_', 'en', 'EN-us', 'xx-YY', '-US', '-us'),
  fc.stringMatching(/^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,8}){0,2}$/),
  fc.stringMatching(/^-[A-Za-z]{2}$/),
  fc
    .tuple(fc.constantFrom(...known), fc.array(fc.boolean(), { minLength: 1, maxLength: 8 }))
    .map(([c, f]) => mixCase(c, f)),
  fc.constantFrom(...known).map((c) => c.split('-')[0]),
  fc.constantFrom(...known).map((c) => `  ${c}  `),
  fc.constantFrom(null, undefined),
)

describe('resolveLocale property', () => {
  it('always returns a locale available in the bundle', () => {
    expect(bundle.has('en-US')).toBe(true)
    fc.assert(
      fc.property(tag, (input) => {
        expect(bundle.has(resolveLocale(input))).toBe(true)
      }),
      { numRuns: 200 },
    )
  })

  it('returns the matching locale for any casing of an available code', () => {
    fc.assert(
      fc.property(fc.constantFrom(...known), fc.array(fc.boolean(), { minLength: 1, maxLength: 8 }), (code, flips) => {
        expect(resolveLocale(mixCase(code, flips))).toBe(code)
      }),
      { numRuns: 100 },
    )
  })
})
