import { createI18n, type LocaleMessageValue, type VueMessageType } from 'vue-i18n'
import { pluralRule } from './plural'

type Messages = Record<string, LocaleMessageValue<VueMessageType>>

const FALLBACK_LOCALE: string = 'en-US'

const fallback = import.meta.glob<Messages>('./locales/en-US.json', { eager: true, import: 'default' })
const loaders = import.meta.glob<Messages>(['./locales/*.json', '!./locales/en-US.json'], { import: 'default' })

const available = new Map(
  Object.entries(loaders).map(([path, load]) => [path.slice('./locales/'.length, -'.json'.length), load]),
)
const locales = [FALLBACK_LOCALE, ...available.keys()]

export const i18n = createI18n({
  legacy: false,
  locale: FALLBACK_LOCALE,
  fallbackLocale: FALLBACK_LOCALE,
  messages: { [FALLBACK_LOCALE]: Object.values(fallback)[0] ?? {} },
  pluralRules: Object.fromEntries(locales.map((code) => [code, pluralRule(code)])),
  missingWarn: false,
  fallbackWarn: false,
  warnHtmlMessage: false,
})

export function resolveLocale(tag: string | null | undefined): string {
  const wanted = (tag ?? '').trim().toLowerCase()
  if (!wanted) {
    return FALLBACK_LOCALE
  }
  const exact = locales.find((code) => code.toLowerCase() === wanted)
  if (exact) {
    return exact
  }
  const base = wanted.split('-')[0]
  return locales.find((code) => code.toLowerCase().split('-')[0] === base) ?? FALLBACK_LOCALE
}

export async function setLocale(tag: string | null | undefined): Promise<string> {
  const code = resolveLocale(tag)
  const load = available.get(code)
  if (load && !i18n.global.availableLocales.includes(code)) {
    try {
      i18n.global.setLocaleMessage(code, await load())
    } catch {
      return i18n.global.locale.value
    }
  }
  i18n.global.locale.value = code
  if (typeof document !== 'undefined') {
    document.documentElement.lang = code
  }
  return code
}
