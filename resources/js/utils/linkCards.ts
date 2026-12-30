import type { RouteLocationRaw } from 'vue-router'
import { appConfig } from '@/lib/config'
import type { DirectMessage, LinkCard, LinkCardType, LinkPreviewData } from '@/types/direct'
import type { Group } from '@/types/groups'
import { formatCount } from '@/utils/format'

export type LinkPart = { type: 'text'; text: string } | { type: 'link'; text: string; url: string; path: string | null }

const URL_RE = /https?:\/\/[^\s<>"']+/giu
const TRAIL_RE = /[.,;:!?)\]}'"]+$/u

const PATHS: [RegExp, LinkCardType][] = [
  [/^\/p\/[^/]+\/\d+$/, 'status'],
  [/^\/i\/web\/post\/\d+$/, 'status'],
  [/^\/groups\/\d+\/p\/\d+$/, 'group_post'],
  [/^\/groups\/\d+$/, 'group'],
  [/^\/c\/\d+$/, 'collection'],
  [/^\/kits\/\d+$/, 'starter_kit'],
  [/^\/@[A-Za-z0-9_.-]+$/, 'account'],
]

export const CARD_NOUN: Record<LinkCardType, string> = {
  link: 'link',
  status: 'post',
  group: 'group',
  group_post: 'group post',
  collection: 'collection',
  starter_kit: 'starter kit',
  account: 'profile',
}

function clean(raw: string): string {
  let url = raw.replace(TRAIL_RE, '')
  for (const char of raw.slice(url.length)) {
    if (char !== ')' || url.split('(').length <= url.split(')').length) {
      break
    }
    url += char
  }
  return url
}

function localPath(url: string): string | null {
  try {
    const parsed = new URL(url)
    return parsed.host === appConfig.domain ? `${parsed.pathname}${parsed.search}${parsed.hash}` : null
  } catch {
    return null
  }
}

export function findUrls(text: string, limit = 3): string[] {
  const out: string[] = []
  for (const match of text.matchAll(URL_RE)) {
    const url = clean(match[0])
    if (!out.includes(url)) {
      out.push(url)
    }
    if (out.length >= limit) {
      break
    }
  }
  return out
}

export function splitLinks(text: string): LinkPart[] {
  const parts: LinkPart[] = []
  let last = 0
  for (const match of text.matchAll(URL_RE)) {
    const url = clean(match[0])
    const start = match.index ?? 0
    if (start > last) {
      parts.push({ type: 'text', text: text.slice(last, start) })
    }
    parts.push({ type: 'link', text: url, url, path: localPath(url) })
    last = start + url.length
  }
  if (last < text.length) {
    parts.push({ type: 'text', text: text.slice(last) })
  }
  return parts
}

function escapeRegExp(text: string): string {
  return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}

export function splitGroups<T extends { text: string }>(
  text: string,
  groups: T[],
): ({ type: 'text'; text: string } | { type: 'group'; text: string; group: T })[] {
  const known = [...groups]
    .filter((group) => group.text.startsWith('!'))
    .toSorted((a, b) => b.text.length - a.text.length)
  if (!known.length || !text.includes('!')) {
    return [{ type: 'text', text }]
  }
  const pattern = new RegExp(
    `(?<![\\p{L}\\p{N}_!@/.&#])(${known.map((group) => escapeRegExp(group.text)).join('|')})(?![\\p{L}\\p{N}_@])`,
    'gu',
  )
  const parts: ({ type: 'text'; text: string } | { type: 'group'; text: string; group: T })[] = []
  let last = 0
  for (const match of text.matchAll(pattern)) {
    const start = match.index ?? 0
    const group = known.find((item) => item.text === match[1])
    if (!group) {
      continue
    }
    if (start > last) {
      parts.push({ type: 'text', text: text.slice(last, start) })
    }
    parts.push({ type: 'group', text: match[1], group })
    last = start + match[1].length
  }
  if (last < text.length) {
    parts.push({ type: 'text', text: text.slice(last) })
  }
  return parts
}

export function withoutUrls(text: string): string {
  return text.replace(URL_RE, '').trim()
}

export function localKind(url: string): LinkCardType | null {
  const path = localPath(url)?.split(/[?#]/)[0]?.replace(/\/$/, '')
  return path ? (PATHS.find(([pattern]) => pattern.test(path))?.[1] ?? null) : null
}

export function linkOnlyKind(message: DirectMessage): LinkCardType | null {
  const text = message.text?.trim() ?? ''
  if (message.media.length > 0 || !text || withoutUrls(text) !== '') {
    return null
  }
  const urls = findUrls(text, 2)
  if (urls.length !== 1 || !urls[0]) {
    return null
  }
  return localPath(urls[0]) === null ? 'link' : localKind(urls[0])
}

export function linkHost(url: string): string {
  try {
    return new URL(url).hostname.replace(/^www\./, '')
  } catch {
    return url
  }
}

export function wideImage(data: LinkPreviewData): boolean {
  const image = data.image
  return !!image?.width && !!image.height && image.width >= 320 && image.width / image.height >= 1.3
}

export function cardRoute(card: LinkCard): RouteLocationRaw | null {
  if (!card.data) {
    return null
  }
  switch (card.type) {
    case 'link':
      return null
    case 'status':
      return { name: 'post', params: { username: card.data.account.acct, id: card.data.id } }
    case 'group':
      return { name: 'group', params: { id: card.data.id } }
    case 'group_post':
      return { name: 'groupPost', params: { id: card.data.group.id, postId: card.data.post.id } }
    case 'collection':
      return { name: 'collection', params: { id: card.data.id } }
    case 'starter_kit':
      return { name: 'starterKit', params: { id: card.data.id } }
    case 'account':
      return { name: 'profile', params: { username: card.data.acct } }
  }
}

export function unavailableTitle(type: LinkCardType): string {
  return `This ${CARD_NOUN[type]} isn’t available`
}

export function groupMeta(group: Group): string {
  const kind =
    group.membership === 'private'
      ? 'Private group'
      : group.membership === 'local'
        ? 'Server only group'
        : 'Public group'
  return `${kind} · ${formatCount(group.member_count)} ${group.member_count === 1 ? 'member' : 'members'}`
}
