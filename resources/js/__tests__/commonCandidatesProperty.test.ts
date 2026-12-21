import * as fc from 'fast-check'
import { describe, expect, it } from 'vitest'
import { commonCandidates } from '@/i18n/tools/commonCandidates'

const TEXTS = [
  'Save',
  'Cancel',
  'Log in',
  'Sign up now',
  'Load more',
  'Follow',
  'Delete',
  'Report this post',
  'Show all replies now',
  'Add to your story please',
  'Hello :name',
  'Posts {count}',
  'Total :count items',
]
const FOLDERS = ['a', 'b', 'c', 'd', 'e']

const wordCount = (text: string) => text.split(/\s+/).length
const hasPlaceholder = (text: string) => /(?<!\w):[a-z_]\w*|\{[^}]*\}/i.test(text)

const placementsArb = fc.array(
  fc.record({
    text: fc.constantFrom(...TEXTS),
    folder: fc.constantFrom(...FOLDERS),
  }),
  { maxLength: 40 },
)

describe('commonCandidates property', () => {
  it('returns exactly the short, placeholder-free literals seen in at least three folders', () => {
    fc.assert(
      fc.property(placementsArb, (placements) => {
        const files: Record<string, string> = {}
        const folderSets = new Map<string, Set<string>>()
        placements.forEach(({ text, folder }, index) => {
          files[`${folder}/File${index}.vue`] = `<template><button>${text}</button></template>`
          const set = folderSets.get(text) ?? new Set<string>()
          set.add(folder)
          folderSets.set(text, set)
        })

        const expected = [...folderSets.entries()]
          .filter(([text, folders]) => wordCount(text) <= 3 && !hasPlaceholder(text) && folders.size >= 3)
          .map(([text]) => text)
          .toSorted()

        const result = commonCandidates(files)
        expect(result.map((candidate) => candidate.text).toSorted()).toEqual(expected)
        for (const candidate of result) {
          expect(candidate.folders.toSorted()).toEqual([...folderSets.get(candidate.text)!].toSorted())
        }
      }),
      { numRuns: 200 },
    )
  })
})
