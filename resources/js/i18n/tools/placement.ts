import type { Messages } from './keys'

const COMMON_PREFIX = 'webui.common.'

/**
 * Keys that are neither in the shared common group nor in the file's own
 * section. The section is the first segment after `webui` and may itself be a
 * dotted prefix such as `settings.privacy`.
 */
export function misplacedKeys(_file: string, keys: string[], ownSection: string): string[] {
  const own = `webui.${ownSection}.`
  return keys.filter((key) => !key.startsWith(COMMON_PREFIX) && !key.startsWith(own))
}

function leaves(node: unknown, path: string[], out: Map<string, string>): void {
  if (typeof node === 'string') {
    out.set(path.join('.'), node)
  } else if (node !== null && typeof node === 'object') {
    for (const [name, child] of Object.entries(node as Messages)) {
      leaves(child, [...path, name], out)
    }
  }
}

function isTree(value: unknown): value is Messages {
  return value !== null && typeof value === 'object'
}

/**
 * Page keys whose English text equals the text of a common key. Accepts either
 * the full message tree (with a `webui` root) or the tree under `webui`.
 */
export function duplicatedCommon(messages: Messages): Array<{ key: string; common: string }> {
  const rooted = !('common' in messages) && isTree(messages.webui)
  const root = rooted ? (messages.webui as Messages) : messages
  const prefix = rooted ? ['webui'] : []

  const commonLeaves = new Map<string, string>()
  leaves(root.common, [...prefix, 'common'], commonLeaves)

  const byText = new Map<string, string>()
  for (const [key, text] of commonLeaves) {
    if (!byText.has(text)) byText.set(text, key)
  }

  const duplicates: Array<{ key: string; common: string }> = []
  for (const [group, value] of Object.entries(root)) {
    if (group === 'common') continue
    const pageLeaves = new Map<string, string>()
    leaves(value, [...prefix, group], pageLeaves)
    for (const [key, text] of pageLeaves) {
      const common = byText.get(text)
      if (common !== undefined) duplicates.push({ key, common })
    }
  }
  return duplicates
}

export const MAX_KEY_DEPTH = 3

const SNAKE_CASE = /^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/

/**
 * Checks the key tree under `webui`: every segment is lowercase snake_case
 * and no key sits deeper than three levels. Returns the offending key paths.
 */
export function invalidKeyNames(tree: Messages, maxDepth = MAX_KEY_DEPTH): string[] {
  const invalid: string[] = []
  const visit = (node: Messages, path: string[]): void => {
    for (const [name, child] of Object.entries(node)) {
      const next = [...path, name]
      if (!SNAKE_CASE.test(name) || next.length > maxDepth) {
        invalid.push(next.join('.'))
      } else if (isTree(child)) {
        visit(child, next)
      }
    }
  }
  visit(tree, [])
  return invalid
}

export function isValidKeyTree(tree: Messages, maxDepth = MAX_KEY_DEPTH): boolean {
  return invalidKeyNames(tree, maxDepth).length === 0
}
