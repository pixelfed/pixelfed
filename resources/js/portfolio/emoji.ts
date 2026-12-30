import type { PortfolioEmoji } from './types'

export interface EmojiPart {
  text?: string
  shortcode?: string
  url?: string
}

const PATTERN = /(^|[^\p{L}\p{N}:]):([a-zA-Z0-9_]{2,}):(?=[^\p{L}\p{N}:]|$)/gu

function emojiMap(emojis: PortfolioEmoji[] | null | undefined): Map<string, string> {
  const map = new Map<string, string>()
  for (const emoji of emojis ?? []) {
    if (emoji?.shortcode && typeof emoji.url === 'string' && /^https?:\/\//.test(emoji.url)) {
      map.set(emoji.shortcode, emoji.url)
    }
  }
  return map
}

export function emojiParts(text: string, emojis: PortfolioEmoji[] | null | undefined): EmojiPart[] {
  const map = emojiMap(emojis)
  if (map.size === 0 || !text.includes(':')) {
    return [{ text }]
  }
  const out: EmojiPart[] = []
  let cursor = 0
  for (const match of text.matchAll(PATTERN)) {
    const url = map.get(match[2])
    if (!url) {
      continue
    }
    const start = (match.index ?? 0) + match[1].length
    if (start > cursor) {
      out.push({ text: text.slice(cursor, start) })
    }
    out.push({ shortcode: match[2], url })
    cursor = start + match[2].length + 2
  }
  if (cursor < text.length) {
    out.push({ text: text.slice(cursor) })
  }
  return out
}

export function plainText(text: string, emojis: PortfolioEmoji[] | null | undefined): string {
  const map = emojiMap(emojis)
  if (map.size === 0 || !text.includes(':')) {
    return text
  }
  return text
    .replace(PATTERN, (match: string, lead: string, code: string) => (map.has(code) ? lead : match))
    .replace(/[ \t]{2,}/g, ' ')
    .trim()
}
