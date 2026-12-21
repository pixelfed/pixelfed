import { describe, expect, it } from 'vitest'
import enUS from '@/i18n/locales/en-US.json'
import { batches, sectionFor } from '@/i18n/tools/batches'
import { findHardcoded } from '@/i18n/tools/hardcoded'
import { extractKeys } from '@/i18n/tools/keys'
import { duplicatedCommon, misplacedKeys } from '@/i18n/tools/placement'

const sources = import.meta.glob<string>(['../**/*.vue', '../**/*.ts', '!../**/__tests__/**', '!../**/*.test.ts'], {
  eager: true,
  query: '?raw',
  import: 'default',
})
const byPath: Record<string, string> = {}
for (const [path, source] of Object.entries(sources)) byPath[path.replace(/^\.\.\//, '')] = source
const vueFiles = Object.keys(byPath).filter((file) => file.endsWith('.vue'))
const isVue = (file: string) => file.endsWith('.vue')

describe('batch manifest', () => {
  it('keeps each batch at 40 .vue files or fewer', () => {
    const oversized = batches.filter((batch) => batch.files.filter(isVue).length > 40).map((batch) => batch.name)
    expect(oversized).toEqual([])
  })

  it('lists only files that exist', () => {
    const missing = batches.flatMap((batch) => batch.files.filter((file) => !(file in byPath)))
    expect(missing).toEqual([])
  })

  it('places every .vue file in exactly one batch', () => {
    const owners = new Map<string, string[]>()
    for (const batch of batches) {
      for (const file of batch.files) owners.set(file, [...(owners.get(file) ?? []), batch.name])
    }
    const uncovered = vueFiles.filter((file) => !owners.has(file))
    const repeated = [...owners].filter(([, names]) => names.length > 1).map(([file, names]) => `${file}: ${names}`)
    expect(uncovered).toEqual([])
    expect(repeated).toEqual([])
  })

  it('maps every file to a section', () => {
    const unmapped = batches.flatMap((batch) =>
      batch.files.filter((file) => sectionFor(batch, file) === undefined).map((file) => `${batch.name}: ${file}`),
    )
    expect(unmapped).toEqual([])
  })

  it('uses the longest matching prefix', () => {
    const batch = { name: 'x', files: [], sections: { 'components/': 'components', 'components/auth/': 'auth' } }
    expect(sectionFor(batch, 'components/auth/AuthCard.vue')).toBe('auth')
    expect(sectionFor(batch, 'components/Avatar.vue')).toBe('components')
    expect(sectionFor(batch, 'pages/x.vue')).toBeUndefined()
  })
})

describe('completed batches', () => {
  const done = batches.filter((batch) => batch.done)

  it('contain no hardcoded strings', () => {
    const report = done.flatMap((batch) =>
      batch.files
        .filter(isVue)
        .flatMap((file) => findHardcoded(byPath[file] ?? '').map((hit) => `${file}:${hit.line}: ${hit.text}`)),
    )
    expect(report).toEqual([])
  })

  it('read only common keys and keys of their own section', () => {
    const report = done.flatMap((batch) =>
      batch.files.flatMap((file) => {
        const section = sectionFor(batch, file) ?? ''
        return misplacedKeys(file, extractKeys(byPath[file] ?? ''), section).map((key) => `${file}: ${key}`)
      }),
    )
    expect(report).toEqual([])
  })

  it('leave no page key that repeats common text', () => {
    if (done.length === 0) return
    expect(duplicatedCommon({ webui: (enUS as Record<string, unknown>).webui as Record<string, unknown> })).toEqual([])
  })
})
