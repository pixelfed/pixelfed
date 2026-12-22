import * as fc from 'fast-check'
import { describe, expect, it } from 'vitest'
import { misplacedKeys } from '@/i18n/tools/placement'

const word = fc.stringMatching(/^[a-z][a-z0-9]{0,5}$/)
const section = fc.array(word, { minLength: 1, maxLength: 2 }).map((p) => p.join('.'))
const path = fc.array(word, { minLength: 1, maxLength: 3 }).map((p) => p.join('.'))

const keyFor = (own: string) =>
  fc.oneof(
    path.map((p) => `webui.common.${p}`),
    path.map((p) => `webui.${own}.${p}`),
    fc.tuple(section, path).map(([s, p]) => `webui.${s}.${p}`),
    path.map((p) => `web.${p}`),
    path.map((p) => `webui.${p}`),
    word.map((w) => `webui.${w}`),
    word.map((w) => `webui.common${w}.x`),
  )

describe('misplacedKeys property', () => {
  it('returns exactly the keys outside common and the own section', () => {
    fc.assert(
      fc.property(
        fc.stringMatching(/^[a-z]{1,8}\.(vue|ts)$/),
        section.chain((own) => fc.tuple(fc.constant(own), fc.array(keyFor(own), { maxLength: 12 }))),
        (file, [own, keys]) => {
          const expected = keys.filter((k) => !k.startsWith('webui.common.') && !k.startsWith(`webui.${own}.`))
          expect(misplacedKeys(file, keys, own)).toEqual(expected)
        },
      ),
      { numRuns: 200 },
    )
  })
})
