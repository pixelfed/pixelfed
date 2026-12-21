import * as fc from 'fast-check'
import { describe, expect, it } from 'vitest'
import { invalidKeyNames, isValidKeyTree } from '@/i18n/tools/placement'

type Tree = { [key: string]: Tree | string }

const validSegment = fc
  .array(fc.stringMatching(/^[a-z][a-z0-9]{0,5}$/), { minLength: 1, maxLength: 3 })
  .map((parts) => parts.join('_'))

const badSegment = fc.oneof(
  fc.constantFrom(
    '',
    'Title',
    'camelCase',
    'kebab-case',
    'with space',
    '1leading',
    '_lead',
    'trail_',
    'dou__ble',
    'dot.ted',
    'ünï',
  ),
  validSegment.map((s) => s.toUpperCase()),
  validSegment.map((s) => `${s}-x`),
)

const segment = fc.oneof({ weight: 4, arbitrary: validSegment }, { weight: 1, arbitrary: badSegment })

const tree = (depth: number): fc.Arbitrary<Tree> =>
  fc.dictionary(
    segment,
    depth <= 0 ? fc.string({ maxLength: 8 }) : fc.oneof(fc.string({ maxLength: 8 }), tree(depth - 1)),
    { maxKeys: 3 },
  )

const allSegmentsSnakeCase = (node: Tree): boolean =>
  Object.entries(node).every(
    ([name, child]) =>
      /^[a-z][a-z0-9]*(_[a-z0-9]+)*$/.test(name) && (typeof child === 'string' || allSegmentsSnakeCase(child)),
  )

const maxDepth = (node: Tree): number =>
  Object.values(node).reduce<number>(
    (deepest, child) => Math.max(deepest, 1 + (typeof child === 'string' ? 0 : maxDepth(child))),
    0,
  )

describe('key name validation', () => {
  it('accepts a tree exactly when all segments are snake_case and depth is at most three', () => {
    fc.assert(
      fc.property(tree(4), (t) => {
        const expected = allSegmentsSnakeCase(t) && maxDepth(t) <= 3
        expect(isValidKeyTree(t)).toBe(expected)
        expect(invalidKeyNames(t).length === 0).toBe(expected)
      }),
      { numRuns: 300 },
    )
  })

  it('accepts only snake_case trees nested to three levels', () => {
    expect(isValidKeyTree({ a: { b_c: { d1: 'x' } } })).toBe(true)
    expect(isValidKeyTree({ a: { b: { c: { d: 'x' } } } })).toBe(false)
    expect(isValidKeyTree({ a: { camelCase: 'x' } })).toBe(false)
  })
})
