import * as fc from 'fast-check'
import { describe, expect, it } from 'vitest'
import { createI18n } from 'vue-i18n'

const key = fc.stringMatching(/^[a-z][a-zA-Z0-9]{0,11}$/)
const text = fc.stringMatching(/^[A-Za-z0-9 ]{1,24}$/)

const scenario = fc
  .record({
    english: fc.dictionary(key, text, { minKeys: 1, maxKeys: 12 }),
    other: fc.dictionary(key, text, { maxKeys: 12 }),
    locale: fc.constantFrom('de-DE', 'fr-FR', 'ja-JP', 'pt-BR', 'ru-RU'),
  })
  .map(({ english, other, locale }) => {
    const translated = Object.fromEntries(Object.entries(other).filter(([k]) => k in english && k.length % 2 === 0))
    const extra = Object.fromEntries(Object.entries(other).filter(([k]) => !(k in english)))
    return { english, locale, messages: { ...translated, ...extra } }
  })

function build(english: Record<string, string>, locale: string, messages: Record<string, string>) {
  return createI18n({
    legacy: false,
    locale,
    fallbackLocale: 'en-US',
    messages: { 'en-US': english, [locale]: messages },
    missingWarn: false,
    fallbackWarn: false,
    warnHtmlMessage: false,
  })
}

describe('fallback to English', () => {
  it('returns the en-US text for keys the active locale lacks', () => {
    fc.assert(
      fc.property(scenario, ({ english, locale, messages }) => {
        const { t } = build(english, locale, messages).global
        for (const [k, value] of Object.entries(english)) {
          if (!(k in messages)) {
            expect(t(k)).toBe(value)
          }
        }
      }),
      { numRuns: 100 },
    )
  })

  it('prefers the locale text when it exists', () => {
    const { t } = build({ hello: 'Hello' }, 'de-DE', { hello: 'Hallo' }).global
    expect(t('hello')).toBe('Hallo')
  })
})
