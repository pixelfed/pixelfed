import { describe, expect, it } from 'vitest'
import { useI18n } from '@/i18n'
import { runWithI18n } from './helpers/i18n'

describe('flat keys', () => {
  it('resolves a dotted key as a single flat key', () => {
    const { t } = runWithI18n(() => useI18n())
    expect(t('auth.login.submit')).toBe('Log in')
    expect(t('landing.hero.title')).toBe('Share your photos')
  })

  it('does not resolve a partial path', () => {
    const { te } = runWithI18n(() => useI18n())
    expect(te('auth.login')).toBe(false)
    expect(te('auth')).toBe(false)
  })
})

describe('key typing', () => {
  it('accepts known keys and rejects unknown keys at compile time', () => {
    const { t } = runWithI18n(() => useI18n())
    t('auth.login.submit')
    // @ts-expect-error unknown key is not part of the en-US schema
    t('auth.login.nope')
    expect(true).toBe(true)
  })
})
