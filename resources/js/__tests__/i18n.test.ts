import { describe, expect, it } from 'vitest'
import { createI18n } from 'vue-i18n'
import { i18n, resolveLocale, setLocale } from '@/i18n'
import { pluralRule } from '@/i18n/plural'

function forms(locale: string, length: number, counts: number[]) {
  const rule = pluralRule(locale)
  return counts.map((count) => rule(count, length))
}

describe('pluralRule', () => {
  it('follows English one and other', () => {
    expect(forms('en-US', 2, [0, 1, 2, 5])).toEqual([1, 0, 1, 1])
  })

  it('treats one extra form as a zero form', () => {
    expect(forms('en-US', 3, [0, 1, 2, 5])).toEqual([0, 1, 2, 2])
  })

  it('picks Russian one, few and many like Laravel', () => {
    expect(forms('ru-RU', 3, [1, 2, 5, 11, 21, 22, 25])).toEqual([0, 1, 2, 2, 0, 1, 2])
  })

  it('picks Polish one, few and many like Laravel', () => {
    expect(forms('pl-PL', 3, [1, 2, 5, 12, 22])).toEqual([0, 1, 2, 2, 1])
  })

  it('picks all six Arabic forms', () => {
    expect(forms('ar-SA', 6, [0, 1, 2, 3, 11, 100])).toEqual([0, 1, 2, 3, 4, 5])
  })

  it('counts zero as one in French', () => {
    expect(forms('fr-FR', 2, [0, 1, 2])).toEqual([0, 0, 1])
  })

  it('uses one form where a language has no plurals', () => {
    expect(forms('ja-JP', 1, [0, 1, 5])).toEqual([0, 0, 0])
  })

  it('never points past the forms a translation has', () => {
    expect(forms('ru-RU', 2, [1, 2, 5])).toEqual([0, 1, 1])
  })

  it('falls back to English for an unknown tag', () => {
    expect(forms('not a locale', 2, [1, 2])).toEqual([0, 1])
  })
})

describe('locales', () => {
  it('matches page tags to the locales we have', () => {
    expect(resolveLocale('de-DE')).toBe('de-DE')
    expect(resolveLocale('de-de')).toBe('de-DE')
    expect(resolveLocale('de')).toBe('de-DE')
    expect(resolveLocale('en')).toBe('en-US')
    expect(resolveLocale('')).toBe('en-US')
    expect(resolveLocale('xx-YY')).toBe('en-US')
  })

  it('serves British English with American English as the fallback', async () => {
    expect(resolveLocale('en-GB')).toBe('en-GB')
    expect(resolveLocale('en-gb')).toBe('en-GB')
    expect(resolveLocale('en')).toBe('en-US')

    expect(await setLocale('en-GB')).toBe('en-GB')
    expect(i18n.global.t('helpcenter.helpcenter')).toBe('Help Centre')
    expect(i18n.global.t('web.navmenu.about')).toBe('About')

    await setLocale('en-US')
  })

  it('loads a locale and falls back to English for missing keys', async () => {
    expect(await setLocale('de-DE')).toBe('de-DE')
    expect(i18n.global.locale.value).toBe('de-DE')
    expect(i18n.global.t('web.landing.create_account')).toBe('Create account')
    expect(i18n.global.te('web.landing.create_account', 'en-US')).toBe(true)
    await setLocale('en-US')
  })

  it('formats converted Laravel plurals', () => {
    const local = createI18n({
      legacy: false,
      locale: 'ru-RU',
      messages: { 'ru-RU': { posts: '{count} пост | {count} поста | {count} постов' } },
      pluralRules: { 'ru-RU': pluralRule('ru-RU') },
    })
    expect(local.global.t('posts', 1)).toBe('1 пост')
    expect(local.global.t('posts', 3)).toBe('3 поста')
    expect(local.global.t('posts', 7)).toBe('7 постов')
  })
})
