import { describe, it } from 'vitest'
import * as fc from 'fast-check'
import { extractKeys, missingKeys } from '@/i18n/tools/keys'

// Segments are prefixed so they never collide with each other or inherited object props.
const segment = fc.stringMatching(/^[a-z][a-zA-Z0-9]{0,6}$/).map((s) => `k${s}`)
const keyArb = fc.array(segment, { minLength: 2, maxLength: 4 }).map((parts) => parts.join('.'))

type Form = 'call' | 'keypath'
const callFns = ['t', '$t', 'te', 'tm'] as const
const quotes = ["'", '"', '`'] as const

const placementArb = fc.record({
  key: keyArb,
  form: fc.constantFrom<Form>('call', 'keypath'),
  fn: fc.constantFrom(...callFns),
  quote: fc.constantFrom(...quotes),
})

function render(p: { key: string; form: Form; fn: string; quote: string }): string {
  if (p.form === 'keypath') return `<i18n-t keypath="${p.key}" tag="span" />`
  return `const x = ${p.fn}(${p.quote}${p.key}${p.quote})`
}

function toMessages(keys: string[]): Record<string, unknown> {
  const root: Record<string, unknown> = {}
  for (const key of keys) {
    const parts = key.split('.')
    let node = root
    for (let i = 0; i < parts.length - 1; i++) {
      const next = node[parts[i]]
      node =
        typeof next === 'object' && next !== null
          ? (next as Record<string, unknown>)
          : ((node[parts[i]] = {}) as Record<string, unknown>)
    }
    node[parts[parts.length - 1]] = 'text'
  }
  return root
}

describe('key extraction and lookup properties', () => {
  it('extractKeys returns exactly the keys placed in a source', () => {
    fc.assert(
      fc.property(
        fc.uniqueArray(placementArb, { selector: (p) => p.key }),
        fc.constantFrom('', 'set("x.y")\n', "format('q.r')\n"),
        (placements, noise) => {
          const source = noise + placements.map(render).join('\n')
          const got = extractKeys(source).toSorted()
          const want = placements.map((p) => p.key).toSorted()
          return JSON.stringify(got) === JSON.stringify(want)
        },
      ),
      { numRuns: 150 },
    )
  })

  it('missingKeys reports a file and key pair exactly when the key is absent from the messages', () => {
    const fixedDepthKey = fc.tuple(segment, segment, segment).map((parts) => parts.join('.'))
    fc.assert(
      fc.property(
        fc.uniqueArray(fc.tuple(fixedDepthKey, fc.boolean()), { selector: ([k]) => k, minLength: 1, maxLength: 8 }),
        (entries) => {
          const present = entries.filter(([, inEn]) => inEn).map(([k]) => k)
          const absent = entries.filter(([, inEn]) => !inEn).map(([k]) => k)
          const files = { 'a.vue': entries.map(([k]) => `t('${k}')`).join('\n'), 'b.ts': '' }
          const reported = missingKeys(files, toMessages(present))
            .map(({ file, key }) => `${file}|${key}`)
            .toSorted()
          const expected = absent.map((k) => `a.vue|${k}`).toSorted()
          return JSON.stringify(reported) === JSON.stringify(expected)
        },
      ),
      { numRuns: 150 },
    )
  })
})
