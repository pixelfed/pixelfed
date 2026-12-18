import { readdirSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { baseCompile } from '@intlify/message-compiler'
import { describe, expect, it } from 'vitest'

const langDir = resolve(__dirname, '../../../lang')
const source = 'en-US'

function read(code: string): Record<string, string> {
  return JSON.parse(readFileSync(resolve(langDir, code, 'frontend.json'), 'utf8'))
}

const manifestCodes: string[] = JSON.parse(readFileSync(resolve(langDir, 'locales.json'), 'utf8'))
  .map((entry: { code: string }) => entry.code)
  .sort()

const filesWithFrontend = readdirSync(langDir, { withFileTypes: true })
  .filter((entry) => entry.isDirectory())
  .map((entry) => entry.name)
  .filter((code) => {
    try {
      readFileSync(resolve(langDir, code, 'frontend.json'))
      return true
    } catch {
      return false
    }
  })
  .sort()

describe('frontend.json files', () => {
  it('exist for exactly the codes in locales.json', () => {
    expect(filesWithFrontend).toEqual(manifestCodes)
  })

  it.each(manifestCodes)('%s has the same keys as en-US', (code) => {
    const expected = Object.keys(read(source)).sort()
    expect(Object.keys(read(code)).sort()).toEqual(expected)
  })

  it.each(manifestCodes)('%s keys are sorted alphabetically', (code) => {
    const keys = Object.keys(read(code))
    expect(keys).toEqual([...keys].sort())
  })

  it('en-US has no empty values', () => {
    expect(Object.entries(read(source)).filter(([, value]) => value === '')).toEqual([])
  })

  it.each(manifestCodes)('%s compiles every non-empty message', (code) => {
    const failures: string[] = []
    for (const [key, message] of Object.entries(read(code))) {
      expect(typeof message).toBe('string')
      if (message === '') continue
      baseCompile(message, {
        onError: (error) => failures.push(`${key}: ${error.message}`),
      })
    }
    expect(failures).toEqual([])
  })
})
