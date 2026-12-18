const ORDER: Intl.LDMLPluralRule[] = ['zero', 'one', 'two', 'few', 'many', 'other']

export type PluralRule = (choice: number, choicesLength: number) => number

export function pluralRule(locale: string): PluralRule {
  let rules: Intl.PluralRules
  try {
    rules = new Intl.PluralRules(locale)
  } catch {
    rules = new Intl.PluralRules('en')
  }

  const seen = new Set<Intl.LDMLPluralRule>()
  for (let n = 0; n <= 200; n++) {
    seen.add(rules.select(n))
  }
  const forms = ORDER.filter((form) => seen.has(form))

  return (choice, choicesLength) => {
    const count = Math.abs(choice)
    const zero = choicesLength === forms.length + 1
    if (zero && count === 0) {
      return 0
    }
    const index = forms.indexOf(rules.select(count))
    const position = (index === -1 ? forms.length - 1 : index) + (zero ? 1 : 0)
    return Math.max(0, Math.min(position, choicesLength - 1))
  }
}
