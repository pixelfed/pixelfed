import * as fc from 'fast-check'
import { describe, expect, it } from 'vitest'
import { duplicatedCommon } from '@/i18n/tools/placement'

// **Validates: Requirements 1.2, 1.3, 9.8**

const text = fc.constantFrom('Save', 'Cancel', 'Delete', 'Post', 'Follow', 'Share', 'Report')
const name = fc.stringMatching(/^[a-z][a-z0-9]{0,5}$/)
const flat = fc.dictionary(name, text, { minKeys: 0, maxKeys: 5 })
const groups = fc.dictionary(
  name.filter((n) => n !== 'common'),
  fc.oneof(flat, fc.dictionary(name, flat, { maxKeys: 3 })),
  { maxKeys: 4 },
)

function pageLeaves(tree: Record<string, unknown>, prefix: string): Array<[string, string]> {
  return Object.entries(tree).flatMap(([k, v]) =>
    typeof v === 'string'
      ? [[`${prefix}.${k}`, v] as [string, string]]
      : pageLeaves(v as Record<string, unknown>, `${prefix}.${k}`),
  )
}

describe('duplicatedCommon property', () => {
  it('reports a page key iff its text equals some common text', () => {
    fc.assert(
      fc.property(flat, groups, fc.boolean(), (common, pages, rooted) => {
        const body = { common, ...pages }
        const result = duplicatedCommon(rooted ? { webui: body } : body)
        const prefix = rooted ? 'webui' : ''
        const q = (k: string) => (prefix ? `${prefix}.${k}` : k)
        const commonTexts = new Set<string>(Object.values(common))

        const expected = Object.entries(pages)
          .flatMap(([g, v]) => pageLeaves(v as Record<string, unknown>, q(g)))
          .filter(([, t]) => commonTexts.has(t))
          .map(([k]) => k)
          .toSorted()

        expect(result.map((r) => r.key).toSorted()).toEqual(expected)
        for (const r of result) {
          expect(r.common.startsWith(q('common.'))).toBe(true)
        }
      }),
      { numRuns: 200 },
    )
  })
})
