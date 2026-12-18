import { describe, expect, it } from 'vitest'
import { createI18n, type I18nOptions } from 'vue-i18n'
import { createPluralRule, pluralRules } from '@/i18n/plural'

function translator(locale: string, message: string) {
  const i18n = createI18n({
    legacy: false,
    flatJson: true,
    locale,
    pluralRules,
    messages: { [locale]: { items: message } },
  } as unknown as I18nOptions)
  const t = i18n.global.t as (key: string, named: object, plural: number) => string
  return (count: number) => t('items', { count }, count)
}

describe('pluralRules', () => {
  it('covers en-US and de-DE', () => {
    expect(pluralRules['en-US']).toBeTypeOf('function')
    expect(pluralRules['de-DE']).toBeTypeOf('function')
  })

  it('selects one/other for en-US', () => {
    const rule = createPluralRule('en-US')
    expect([0, 1, 2, 5].map((n) => rule(n, 2))).toEqual([1, 0, 1, 1])
  })

  it('selects one/other for de-DE', () => {
    const rule = createPluralRule('de-DE')
    expect([0, 1, 2, 5].map((n) => rule(n, 2))).toEqual([1, 0, 1, 1])
  })

  it('supports a leading zero form in en-US and de-DE', () => {
    const en = translator('en-US', 'no items | one item | {count} items')
    expect([0, 1, 3].map(en)).toEqual(['no items', 'one item', '3 items'])

    const de = translator('de-DE', 'keine Einträge | ein Eintrag | {count} Einträge')
    expect([0, 1, 3].map(de)).toEqual(['keine Einträge', 'ein Eintrag', '3 Einträge'])
  })

  it('renders two-form messages in de-DE', () => {
    const de = translator('de-DE', 'ein Eintrag | {count} Einträge')
    expect([1, 2].map(de)).toEqual(['ein Eintrag', '2 Einträge'])
  })
})
