import type { PluralizationRule } from 'vue-i18n'
import locales from '../../../lang/locales.json'

type PluralizationRules = Record<string, PluralizationRule>

const CATEGORY_ORDER: readonly Intl.LDMLPluralRule[] = ['zero', 'one', 'two', 'few', 'many', 'other']

export function createPluralRule(code: string): PluralizationRule {
  const rules = new Intl.PluralRules(code)
  const used = new Set(rules.resolvedOptions().pluralCategories)
  const categories = CATEGORY_ORDER.filter((category) => used.has(category))
  const hasZeroForm = categories.includes('zero')

  return (choice, choicesLength) => {
    // A leading "none" form is allowed for locales without a zero category.
    const offset = !hasZeroForm && choicesLength === categories.length + 1 ? 1 : 0
    if (offset === 1 && choice === 0) return 0

    const index = categories.indexOf(rules.select(Math.abs(choice)))
    return Math.min(index + offset, choicesLength - 1)
  }
}

export function createPluralRules(codes: readonly string[]): PluralizationRules {
  const result: PluralizationRules = {}
  for (const code of codes) {
    try {
      result[code] = createPluralRule(code)
    } catch {
      // Unsupported tag: vue-i18n falls back to its default rule.
    }
  }
  return result
}

export const pluralRules = createPluralRules(locales.map((locale) => locale.code))
