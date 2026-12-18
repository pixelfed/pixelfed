import type { App } from 'vue'
import { createI18n, useI18n as useVueI18n, type Composer } from 'vue-i18n'
import './types'
import enUS from '../../../lang/en-US/frontend.json'
import locales from '../../../lang/locales.json'
import { resolveLocale } from '../lib/resolveLocale'
import { getDirection } from './direction'
import { pluralRules } from './plural'

export const FALLBACK_LOCALE = 'en-US'

export const i18n = createI18n({
  legacy: false,
  globalInjection: false,
  flatJson: true,
  locale: FALLBACK_LOCALE,
  fallbackLocale: FALLBACK_LOCALE,
  messages: { [FALLBACK_LOCALE]: enUS },
  pluralRules,
  missingWarn: import.meta.env.DEV,
  fallbackWarn: import.meta.env.DEV,
})

export const SUPPORTED_LOCALES: readonly string[] = locales.map((locale) => locale.code)

const localeLoaders = import.meta.glob<Record<string, string>>('../../../lang/*/frontend.json', {
  import: 'default',
})

const loadedLocales = new Set<string>([FALLBACK_LOCALE])

export async function loadLocale(code: string): Promise<void> {
  if (loadedLocales.has(code)) return
  const loader = localeLoaders[`../../../lang/${code}/frontend.json`]
  if (!loader) throw new Error(`No messages available for locale ${code}`)
  const messages = await loader()
  i18n.global.setLocaleMessage(code as typeof FALLBACK_LOCALE, messages as typeof enUS)
  loadedLocales.add(code)
}

export async function setLocale(code: string): Promise<void> {
  try {
    await loadLocale(code)
  } catch (error) {
    if (import.meta.env.DEV) console.error(error)
    return
  }
  i18n.global.locale.value = code as typeof FALLBACK_LOCALE
  document.documentElement.lang = code
  document.documentElement.dir = getDirection(code)
}

export async function bootLocale(account?: { language?: string | null }): Promise<string> {
  const candidates: Array<string | null | undefined> = [
    account?.language,
    document.documentElement.lang,
    ...(typeof navigator === 'undefined' ? [] : navigator.languages),
  ]
  for (const candidate of candidates) {
    const resolved = resolveLocale(candidate, SUPPORTED_LOCALES)
    if (resolved) return resolved
  }
  return FALLBACK_LOCALE
}

export async function applyAccountLocale(account?: { language?: string | null } | null): Promise<void> {
  await setLocale(await bootLocale(account ?? undefined))
}

export function setupI18n(app: App): void {
  app.use(i18n)
}

export type MessageKey = keyof typeof enUS

type NamedValues = Record<string, unknown>

export interface TypedTranslate {
  (key: MessageKey): string
  (key: MessageKey, named: NamedValues): string
  (key: MessageKey, plural: number): string
  (key: MessageKey, named: NamedValues, plural: number): string
}

export interface TypedComposer extends Omit<Composer, 't'> {
  t: TypedTranslate
}

export function useI18n(): TypedComposer {
  return useVueI18n() as unknown as TypedComposer
}
