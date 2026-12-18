import { readdirSync, readFileSync } from 'node:fs'
import { join, relative, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
const jsRoot = resolve(__dirname, '..')
const source: Record<string, string> = JSON.parse(
  readFileSync(resolve(jsRoot, '../../lang/en-US/frontend.json'), 'utf8'),
)
function sourceFiles(dir: string): string[] {
  return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const path = join(dir, entry.name)
    if (entry.isDirectory()) return entry.name === '__tests__' ? [] : sourceFiles(path)
    return /\.(vue|ts)$/.test(entry.name) ? [path] : []
  })
}
const translated = sourceFiles(jsRoot).filter((path) => /useI18n\(|<i18n-t\b|<I18nT\b/.test(readFileSync(path, 'utf8')))
const callPattern = /(?<![\w$.])t\(\s*(['"`])([^'"`$]+)\1/g
const keypathPattern = /keypath=(['"])([^'"]+)\1/g
function usedKeys(text: string): string[] {
  const keys: string[] = []
  for (const pattern of [callPattern, keypathPattern]) {
    for (const match of text.matchAll(pattern)) keys.push(match[2])
  }
  return keys
}
describe('translation key usage', () => {
  it('finds translated files', () => {
    expect(translated.length).toBeGreaterThan(0)
  })
  it.each(translated.map((path) => [relative(jsRoot, path), path]))(
    '%s only uses keys defined in en-US',
    (_name, path) => {
      const missing = usedKeys(readFileSync(path, 'utf8')).filter((key) => !(key in source))
      expect(missing).toEqual([])
    },
  )
})
