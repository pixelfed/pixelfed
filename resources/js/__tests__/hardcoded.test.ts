import { describe, expect, it } from 'vitest'
import { findHardcoded } from '@/i18n/tools/hardcoded'

const sources = import.meta.glob<string>(['../**/*.vue', '!../**/__tests__/**'], {
  eager: true,
  query: '?raw',
  import: 'default',
})

const manifests = import.meta.glob<{ batches?: Array<{ files: string[]; done?: boolean }> }>(
  '../i18n/tools/batches.ts',
  { eager: true },
)

function doneFiles(): string[] {
  const batches = Object.values(manifests).flatMap((mod) => mod.batches ?? [])
  return batches.filter((batch) => batch.done).flatMap((batch) => batch.files)
}

describe('findHardcoded', () => {
  it('flags text nodes and listed attributes with their line', () => {
    const source = [
      '<template>',
      '  <div>',
      '    <input placeholder="Search" title="Find" alt="x1" aria-label="Query" label="Name" />',
      '    <p>Hello there</p>',
      '  </div>',
      '</template>',
    ].join('\n')
    expect(findHardcoded(source)).toEqual([
      { line: 3, text: 'Search' },
      { line: 3, text: 'Find' },
      { line: 3, text: 'x1' },
      { line: 3, text: 'Query' },
      { line: 3, text: 'Name' },
      { line: 4, text: 'Hello there' },
    ])
  })

  it('allows translated text, data interpolations and bound attributes', () => {
    const source = `<div :title="t('a.b')" class="Big Box" data-x="Text"><span>{{ t('a.b') }}</span><b>{{ name }}</b><i>42</i> ©</div>`
    expect(findHardcoded(source)).toEqual([])
  })

  it('skips ignore-listed text', () => {
    expect(findHardcoded('<span>Pixelfed</span>')).toEqual([])
  })

  it('works on a full component and ignores script and style', () => {
    const source = `<script setup>const a = 'Some words'</script>\n<template><h1>Title</h1></template>\n<style>.a::after { content: "Words" }</style>`
    expect(findHardcoded(source)).toEqual([{ line: 2, text: 'Title' }])
  })
})

describe('completed areas', () => {
  it('contain no hardcoded strings', () => {
    const wanted = new Set(doneFiles())
    const report: string[] = []
    for (const [path, source] of Object.entries(sources)) {
      const relative = path.replace(/^\.\.\//, '')
      if (!wanted.has(relative) && !wanted.has(path)) continue
      for (const hit of findHardcoded(source)) report.push(`${relative}:${hit.line}: ${hit.text}`)
    }
    expect(report.join('\n')).toBe('')
  })
})
