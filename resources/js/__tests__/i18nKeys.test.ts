import { describe, expect, it } from 'vitest'
import * as fc from 'fast-check'
import enUS from '@/i18n/locales/en-US.json'
import { extractKeys, missingKeys } from '@/i18n/tools/keys'

const sources = import.meta.glob<string>(['../**/*.vue', '../**/*.ts', '!../**/__tests__/**', '!../**/*.test.ts'], {
  eager: true,
  query: '?raw',
  import: 'default',
})

describe('extractKeys', () => {
  it('finds every supported call form', () => {
    const source = `
      t('a.one'); $t("a.two"); te('a.three'); tm(\`a.four\`)
      this.$t('a.five', { n: 1 }); i18n.global.t('a.six')
      <i18n-t keypath="a.seven" />
    `
    expect(extractKeys(source).toSorted()).toEqual(
      ['a.one', 'a.two', 'a.three', 'a.four', 'a.five', 'a.six', 'a.seven'].toSorted(),
    )
  })

  it('ignores dynamic keys and unrelated calls', () => {
    expect(extractKeys('t(key); t(`a.${b}`); set("x.y"); format(\'q.r\')')).toEqual([])
  })

  it('returns exactly the keys placed in a source', () => {
    const key = fc.stringMatching(/^[a-z][a-zA-Z0-9]{0,6}(\.[a-z][a-zA-Z0-9]{0,6}){1,3}$/)
    const fn = fc.constantFrom('t', '$t', 'te', 'tm')
    fc.assert(
      fc.property(fc.uniqueArray(fc.tuple(fn, key), { selector: ([, k]) => k }), (calls) => {
        const source = calls.map(([f, k]) => `${f}('${k}')`).join('\n')
        expect(extractKeys(source).toSorted()).toEqual(calls.map(([, k]) => k).toSorted())
      }),
    )
  })
})

describe('missingKeys', () => {
  const messages = { a: { b: 'x' }, 'flat.key': 'y' }

  it('reports file and key for unresolved keys only', () => {
    expect(missingKeys({ 'f.vue': "t('a.b'); t('flat.key'); t('a.c')" }, messages)).toEqual([
      { file: 'f.vue', key: 'a.c' },
    ])
  })

  it('returns an empty list when all keys resolve', () => {
    expect(missingKeys({ 'f.vue': "t('a.b')" }, messages)).toEqual([])
  })
})

describe('keys used in resources/js', () => {
  it('all resolve in en-US.json', () => {
    const missing = missingKeys(sources, enUS)
    const report = missing.map(({ file, key }) => `${file}: ${key}`).join('\n')
    expect(report).toBe('')
  })
})
