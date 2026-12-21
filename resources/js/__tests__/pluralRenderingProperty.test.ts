import * as fc from 'fast-check'
import { describe, it } from 'vitest'
import { createI18n } from 'vue-i18n'
import { pluralRule } from '@/i18n/plural'

const word = fc.stringMatching(/^[a-z]{1,10}$/)

function render(zero: string, one: string, other: string, count: number): string {
  const i18n = createI18n({
    legacy: false,
    locale: 'en-US',
    pluralRules: { 'en-US': pluralRule('en-US') },
    missingWarn: false,
    messages: { 'en-US': { items: `${zero} | ${one} | ${other}` } },
  })
  return i18n.global.t('items', { count: count.toLocaleString('en-US') }, count)
}

describe('plural rendering in en-US', () => {
  it('uses zero for 0, singular for 1 and plural otherwise, keeping the count format', () => {
    fc.assert(
      fc.property(fc.nat({ max: 10_000_000 }), word, word, word, (count, zero, one, other) => {
        const shown = count.toLocaleString('en-US')
        const result = render(`${zero} {count}`, `${one} {count}`, `${other} {count}`, count)
        const expected = count === 0 ? `${zero} ${shown}` : count === 1 ? `${one} ${shown}` : `${other} ${shown}`
        return result === expected
      }),
      { numRuns: 200 },
    )
  })
})
