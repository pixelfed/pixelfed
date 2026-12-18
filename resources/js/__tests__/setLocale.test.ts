import { readFileSync } from 'node:fs'
import { afterEach, beforeAll, describe, expect, it } from 'vitest'
const langDir = `${process.cwd()}/lang`
function readFile(code: string): Record<string, string> {
  return JSON.parse(readFileSync(`${langDir}/${code}/frontend.json`, 'utf8'))
}
function readMessage(code: string, key: string): string {
  return readFile(code)[key] || readFile('en-US')[key]
}
type I18nModule = typeof import('../i18n')
let mod: I18nModule
beforeAll(async () => {
  mod = await import('../i18n')
})
afterEach(async () => {
  await mod.setLocale('en-US')
  document.documentElement.removeAttribute('lang')
  document.documentElement.removeAttribute('dir')
})
describe('loadLocale', () => {
  it('registers messages only after the locale is loaded', async () => {
    expect(mod.i18n.global.availableLocales).not.toContain('ar-SA')
    await mod.loadLocale('ar-SA')
    expect(mod.i18n.global.availableLocales).toContain('ar-SA')
    expect(mod.i18n.global.t('auth.login.submit', {}, { locale: 'ar-SA' as never })).toBe(
      readMessage('ar-SA', 'auth.login.submit'),
    )
  })

  it('falls back to en-US for empty values and uses translated ones', async () => {
    const de = readFile('de-DE')
    const emptyKey = Object.keys(de).find((key) => de[key] === '')
    await mod.setLocale('de-DE')
    expect(mod.i18n.global.t('auth.login.submit')).toBe(de['auth.login.submit'])
    if (emptyKey) {
      expect(mod.i18n.global.t(emptyKey as never)).toBe(readFile('en-US')[emptyKey])
    }
  })
  it('rejects locales without a message file', async () => {
    await expect(mod.loadLocale('xx-YY')).rejects.toThrow()
  })
})

describe('setLocale', () => {
  it('switches the locale and updates lang and dir for an LTR code', async () => {
    await mod.setLocale('de-DE')
    expect(mod.i18n.global.locale.value).toBe('de-DE')
    expect(mod.i18n.global.t('auth.login.submit')).toBe(readMessage('de-DE', 'auth.login.submit'))
    expect(document.documentElement.lang).toBe('de-DE')
    expect(document.documentElement.dir).toBe('ltr')
  })

  it('sets dir to rtl for an RTL code', async () => {
    await mod.setLocale('ar-SA')
    expect(mod.i18n.global.locale.value).toBe('ar-SA')
    expect(document.documentElement.lang).toBe('ar-SA')
    expect(document.documentElement.dir).toBe('rtl')
  })

  it('returns to ltr when switching back from an RTL code', async () => {
    await mod.setLocale('ar-SA')
    await mod.setLocale('en-US')
    expect(document.documentElement.lang).toBe('en-US')
    expect(document.documentElement.dir).toBe('ltr')
  })

  it('keeps the current locale when the load fails', async () => {
    await mod.setLocale('xx-YY')
    expect(mod.i18n.global.locale.value).toBe('en-US')
    expect(document.documentElement.lang).not.toBe('xx-YY')
  })
})

describe('applyAccountLocale', () => {
  it('boots from the account language and applies it', async () => {
    await mod.applyAccountLocale({ language: 'ar' })
    expect(mod.i18n.global.locale.value).toBe('ar-SA')
    expect(document.documentElement.dir).toBe('rtl')
  })
})
