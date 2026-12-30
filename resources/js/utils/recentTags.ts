const TAG = /(^|[^\p{L}\p{M}\p{N}_&/#])#([\p{L}\p{M}\p{N}_]+)/gu
const TAG_LINE = /^\s*#[\p{L}\p{M}\p{N}_]+(\s+#[\p{L}\p{M}\p{N}_]+)*\s*$/u

/**
 * The hashtags already in a caption, lowercased and without the #.
 */
export function captionTags(caption: string): Set<string> {
  const found = new Set<string>()
  for (const match of caption.matchAll(TAG)) {
    found.add(match[2].toLowerCase())
  }
  return found
}

/**
 * The tags from a recent post that the caption doesn't have yet, in order.
 */
export function missingTags(caption: string, tags: string[]): string[] {
  const have = captionTags(caption)
  const out: string[] = []
  for (const tag of tags) {
    const name = tag.replace(/^#/, '').toLowerCase()
    if (name && !have.has(name)) {
      have.add(name)
      out.push(tag.startsWith('#') ? tag : `#${tag}`)
    }
  }
  return out
}

/**
 * The caption with tags added at the end. They join the last line when it
 * holds only hashtags, otherwise they go after a blank line.
 */
export function appendTags(caption: string, tags: string[]): string {
  const base = caption.replace(/\s+$/u, '')
  const line = tags.join(' ')
  if (!line) {
    return caption
  }
  if (!base) {
    return line
  }
  const last = base.slice(base.lastIndexOf('\n') + 1)
  return TAG_LINE.test(last) ? `${base} ${line}` : `${base}\n\n${line}`
}
