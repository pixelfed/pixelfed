import * as fc from 'fast-check'
import { describe, expect, it } from 'vitest'
import { createI18n } from 'vue-i18n'
import { pluralRule } from '@/i18n/plural'

// Mirrors App\Util\Localization\FrontendMessages::escape()/convert() for the supported message shapes.
function escape(text: string): string {
  const named = text.replace(/(?<![\w:/]):([A-Za-z_][A-Za-z0-9_]*)/g, '{$1}')
  return named.replace(/\{[A-Za-z_][A-Za-z0-9_]*\}|[{}@|]/g, (m) => (m.length > 1 ? m : `{'${m}'}`))
}

function convert(forms: string[]): string {
  return forms.map(escape).join(' | ')
}

const NAMES = ['name', 'user', 'item', 'count'] as const

const word = fc.stringMatching(/^[A-Za-z][A-Za-z0-9.,!?'()@{\-/]{0,7}$/)
const token = fc.oneof(
  word,
  fc.constantFrom(...NAMES).map((n) => `:${n}`),
)

const form = fc.tuple(word, fc.array(token, { maxLength: 5 })).map(([head, rest]) => [head, ...rest].join(' '))

const message = fc.oneof(
  form.map((a) => ({ forms: [a], zero: false })),
  fc.tuple(form, form).map(([a, b]) => ({ forms: [a, b], zero: false })),
  fc.tuple(form, form, form).map(([a, b, c]) => ({ forms: [a, b, c], zero: true })),
)

const value = fc.stringMatching(/^[A-Za-z0-9]{1,8}$/)
const params = fc.record({ name: value, user: value, item: value })

function laravelRender(forms: string[], zero: boolean, count: number, values: Record<string, string>): string {
  let chosen: string
  if (forms.length === 1) {
    chosen = forms[0]
  } else if (zero) {
    chosen = count === 0 ? forms[0] : count === 1 ? forms[1] : forms[2]
  } else {
    chosen = count === 1 ? forms[0] : forms[1]
  }
  const all: Record<string, string> = { ...values, count: String(count) }
  return chosen.replace(/:([A-Za-z_][A-Za-z0-9_]*)/g, (m, n: string) => (n in all ? all[n] : m))
}

function vueRender(converted: string, count: number, values: Record<string, string>): string {
  const i18n = createI18n({
    legacy: false,
    locale: 'en-US',
    messages: { 'en-US': { m: converted } },
    pluralRules: { 'en-US': pluralRule('en-US') },
    missingWarn: false,
    fallbackWarn: false,
    warnHtmlMessage: false,
  })
  return i18n.global.t('m', { ...values, count }, count)
}

describe('message conversion', () => {
  it('renders converted messages like Laravel and leaves no :name behind', () => {
    // Validates: Requirements 2.1, 2.2, 2.3, 2.6
    fc.assert(
      fc.property(message, params, fc.integer({ min: 0, max: 1000 }), ({ forms, zero }, values, count) => {
        const converted = convert(forms)
        expect(converted).not.toMatch(/(?<![\w:/]):[A-Za-z_]/)
        expect(vueRender(converted, count, values)).toBe(laravelRender(forms, zero, count, values))
      }),
      { numRuns: 200 },
    )
  })

  it('handles a zero form and a count placeholder', () => {
    const converted = convert(['No posts', ':count post', ':count posts'])
    expect(vueRender(converted, 0, {})).toBe('No posts')
    expect(vueRender(converted, 1, {})).toBe('1 post')
    expect(vueRender(converted, 7, {})).toBe('7 posts')
  })
})
