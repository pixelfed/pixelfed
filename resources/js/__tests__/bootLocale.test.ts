import { afterEach, describe, expect, it, vi } from 'vitest'
import { bootLocale } from '../i18n'
import { resolveLocale } from '../lib/resolveLocale'

const supported = ['en-US', 'de-DE', 'pt-BR', 'pt-PT']

describe('resolveLocale', () => {
  it('matches exactly, ignoring case and underscores', () => {
    expect(resolveLocale('de-de', supported)).toBe('de-DE')
    expect(resolveLocale('pt_BR', supported)).toBe('pt-BR')
  })

  it('falls back to the primary subtag', () => {
    expect(resolveLocale('de', supported)).toBe('de-DE')
    expect(resolveLocale('de-AT', supported)).toBe('de-DE')
  })

  it('prefers the exact region over the primary subtag', () => {
    expect(resolveLocale('pt-PT', supported)).toBe('pt-PT')
  })

  it('returns null for empty or unsupported input', () => {
    expect(resolveLocale('', supported)).toBeNull()
    expect(resolveLocale(null, supported)).toBeNull()
    expect(resolveLocale(undefined, supported)).toBeNull()
    expect(resolveLocale('xx-YY', supported)).toBeNull()
  })
})

describe('bootLocale', () => {
  afterEach(() => {
    document.documentElement.lang = ''
    vi.restoreAllMocks()
  })

  function setBrowser(languages: string[]) {
    vi.spyOn(navigator, 'languages', 'get').mockReturnValue(languages)
  }

  it('prefers the account language', async () => {
    document.documentElement.lang = 'fr-FR'
    setBrowser(['es-ES'])
    expect(await bootLocale({ language: 'de' })).toBe('de-DE')
  })

  it('uses html lang when the account has no usable language', async () => {
    document.documentElement.lang = 'fr'
    setBrowser(['es-ES'])
    expect(await bootLocale({ language: 'xx' })).toBe('fr-FR')
  })

  it('uses the first supported navigator language', async () => {
    setBrowser(['xx-YY', 'es-ES', 'de'])
    expect(await bootLocale()).toBe('es-ES')
  })

  it('falls back to en-US', async () => {
    setBrowser(['xx-YY'])
    expect(await bootLocale()).toBe('en-US')
  })
})
