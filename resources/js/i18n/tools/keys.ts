export type Messages = { [key: string]: unknown }

const CALL = /(?<![\w$])\$?(?:t|te|tm)\(\s*(['"`])([^'"`$\\\n]+)\1/g
const KEYPATH = /(?<![\w:-])keypath=(['"])([^'"\n]+)\1/g

export function extractKeys(source: string): string[] {
  const found = new Set<string>()
  for (const re of [CALL, KEYPATH]) {
    for (const match of source.matchAll(re)) {
      found.add(match[2])
    }
  }
  return [...found]
}

function resolves(messages: Messages, key: string): boolean {
  if (key in messages) return true
  let node: unknown = messages
  for (const part of key.split('.')) {
    if (node === null || typeof node !== 'object' || !(part in node)) return false
    node = (node as Messages)[part]
  }
  return true
}

export function missingKeys(files: Record<string, string>, messages: Messages): Array<{ file: string; key: string }> {
  const missing: Array<{ file: string; key: string }> = []
  for (const [file, source] of Object.entries(files)) {
    for (const key of extractKeys(source)) {
      if (!resolves(messages, key)) missing.push({ file, key })
    }
  }
  return missing
}
