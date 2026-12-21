import { findHardcoded } from './hardcoded'

export interface CommonCandidate {
  text: string
  folders: string[]
  count: number
}

export const MAX_WORDS = 3
export const MIN_FOLDERS = 3

const PLACEHOLDER = /(?<!\w):[a-z_]\w*|\{[^}]*\}/i

function folderOf(file: string): string {
  const index = file.lastIndexOf('/')
  return index === -1 ? '' : file.slice(0, index)
}

function qualifies(text: string): boolean {
  return text.split(/\s+/).length <= MAX_WORDS && !PLACEHOLDER.test(text)
}

/**
 * Literals of at most three words, without placeholders, that appear in
 * components of at least three different folders. Sorted by folder count,
 * then occurrence count, then text.
 */
export function commonCandidates(files: Record<string, string>): CommonCandidate[] {
  const seen = new Map<string, { folders: Set<string>; count: number }>()
  for (const [file, source] of Object.entries(files)) {
    if (!file.endsWith('.vue')) continue
    for (const { text } of findHardcoded(source)) {
      if (!qualifies(text)) continue
      const entry = seen.get(text) ?? { folders: new Set<string>(), count: 0 }
      entry.folders.add(folderOf(file))
      entry.count += 1
      seen.set(text, entry)
    }
  }
  return [...seen.entries()]
    .filter(([, { folders }]) => folders.size >= MIN_FOLDERS)
    .map(([text, { folders, count }]) => ({ text, folders: [...folders].toSorted(), count }))
    .toSorted((a, b) => b.folders.length - a.folders.length || b.count - a.count || a.text.localeCompare(b.text))
}
