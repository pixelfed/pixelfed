import type { RouteLocationRaw } from 'vue-router'
import { appConfig } from '@/lib/config'

export type RichMark = 'strong' | 'em' | 'u' | 's' | 'code' | 'issue'
export type RichBlockKind = 'quote' | 'heading' | 'pre'
export type RichLinkKind = 'mention' | 'hashtag' | 'internal' | 'external' | 'group'

export interface RichText {
  type: 'text'
  text: string
}

export interface RichBreak {
  type: 'break'
}

export interface RichMarked {
  type: 'mark'
  mark: RichMark
  children: RichNode[]
}

export interface RichGroupRef {
  acct: string
  id: string | null
}

export interface RichLink {
  type: 'link'
  kind: RichLinkKind
  text: string
  to?: RouteLocationRaw
  href?: string
  group?: RichGroupRef
  acct?: string
}

export interface RichBlock {
  type: 'block'
  block: RichBlockKind
  children: RichNode[]
}

export interface RichEmoji {
  type: 'emoji'
  shortcode: string
  url: string
}

export type RichNode = RichText | RichBreak | RichMarked | RichLink | RichBlock | RichEmoji

export interface RichEmojiRef {
  shortcode: string
  url: string
}

export interface RichMention {
  acct: string
  username: string
  url?: string
}

export interface RichTag {
  name: string
  url?: string
}

export interface RichSource {
  html?: string | null
  text?: string | null
  mentions?: RichMention[] | null
  tags?: RichTag[] | null
  tagRoute?: ((name: string) => RouteLocationRaw) | null
  blocks?: boolean
  emojis?: RichEmojiRef[] | null
}

interface Gap {
  type: 'gap'
  size: number
}

type Draft = RichNode | Gap

const URL_DISPLAY_LENGTH = 32
const MAX_BREAKS = 2

const SKIPPED = new Set([
  'SCRIPT',
  'STYLE',
  'TEMPLATE',
  'NOSCRIPT',
  'IFRAME',
  'OBJECT',
  'EMBED',
  'SVG',
  'MATH',
  'HEAD',
  'TITLE',
  'AUDIO',
  'VIDEO',
  'PICTURE',
  'CANVAS',
  'FORM',
  'INPUT',
  'BUTTON',
  'SELECT',
  'TEXTAREA',
])

const MARKS: Record<string, RichMark> = {
  B: 'strong',
  STRONG: 'strong',
  I: 'em',
  EM: 'em',
  U: 'u',
  S: 's',
  DEL: 's',
  STRIKE: 's',
  CODE: 'code',
}

const BLOCK_GAPS: Record<string, number> = {
  P: 2,
  BLOCKQUOTE: 2,
  PRE: 2,
  UL: 2,
  OL: 2,
  H1: 2,
  H2: 2,
  H3: 2,
  H4: 2,
  H5: 2,
  H6: 2,
  DIV: 1,
  LI: 1,
  SECTION: 1,
  ARTICLE: 1,
  HEADER: 1,
  FOOTER: 1,
  TABLE: 1,
  TR: 1,
  HR: 1,
}

const BLOCKS: Record<string, RichBlockKind> = {
  BLOCKQUOTE: 'quote',
  PRE: 'pre',
  H1: 'heading',
  H2: 'heading',
  H3: 'heading',
  H4: 'heading',
  H5: 'heading',
  H6: 'heading',
}

const TEXT_PATTERN =
  /(https?:\/\/[^\s<>"']+)|(?<![\w@/.])@([\w.-]+(?:@[\w-]+(?:\.[\w-]+)+)?)|(?<![\p{L}\p{N}_&/])#([\p{L}\p{N}_]+)/gu

const GROUP_TEXT = /^!([\w.-]{1,64})(?:@([\w-]+(?:\.[\w-]+)+))?$/u
const GROUP_PATH = /^\/(?:c|m|g|groups|community|communities)\/([^/]+)\/?$/i

function profileRoute(acct: string): RouteLocationRaw {
  return { name: 'profile', params: { username: acct } }
}

function tagRoute(name: string): RouteLocationRaw {
  return { name: 'tag', params: { name } }
}

function parseUrl(href: string): URL | null {
  try {
    const url = new URL(href, `https://${appConfig.domain}`)
    return url.protocol === 'http:' || url.protocol === 'https:' ? url : null
  } catch {
    return null
  }
}

function sameUrl(a: string | undefined, b: URL): boolean {
  if (!a) {
    return false
  }
  const other = parseUrl(a)
  const trim = (path: string) => path.replace(/\/+$/, '')
  return !!other && other.host === b.host && trim(other.pathname) === trim(b.pathname)
}

function isLocal(host: string): boolean {
  return host.toLowerCase() === appConfig.domain.toLowerCase()
}

function localAcct(username: string, host: string): string {
  return isLocal(host) ? username : `${username}@${host.toLowerCase()}`
}

function lastSegment(url: URL): string {
  const segment = url.pathname.split('/').filter(Boolean).at(-1) ?? ''
  try {
    return decodeURIComponent(segment)
  } catch {
    return segment
  }
}

function resolveAcct(text: string, url: URL, mentions: RichMention[]): string {
  const known = mentions.find((mention) => sameUrl(mention.url, url))
  if (known) {
    return known.acct
  }

  const handle = text.startsWith('@') ? text.slice(1) : lastSegment(url).replace(/^@/, '')
  const [username, host] = handle.split('@')
  if (host) {
    return localAcct(username, host)
  }

  const byName = mentions.find(
    (mention) =>
      mention.username.toLowerCase() === username.toLowerCase() &&
      (isLocal(url.host) ? !mention.acct.includes('@') : mention.acct.toLowerCase().endsWith(`@${url.host}`)),
  )
  return byName ? byName.acct : localAcct(username, url.host)
}

function localRoute(url: URL): RouteLocationRaw | null {
  const base = appConfig.base.replace(/\/+$/, '')
  const path = base && url.pathname.startsWith(`${base}/`) ? url.pathname.slice(base.length) : url.pathname
  const parts = path
    .split('/')
    .filter(Boolean)
    .map((part) => {
      try {
        return decodeURIComponent(part)
      } catch {
        return part
      }
    })

  if (parts.length === 3 && parts[0] === 'p') {
    return { name: 'post', params: { username: parts[1], id: parts[2] } }
  }
  if (parts.length === 2 && parts[0] === 'c') {
    return { name: 'collection', params: { id: parts[1] } }
  }
  if (parts.length === 2 && parts[0] === 'tags') {
    return tagRoute(parts[1])
  }
  if (parts.length === 3 && parts[0] === 'discover' && parts[1] === 'tags') {
    return tagRoute(parts[2])
  }
  if (parts.length === 1 && parts[0].startsWith('@')) {
    return profileRoute(parts[0].slice(1))
  }
  return null
}

function localGroupId(url: URL): string | null {
  if (!isLocal(url.host)) {
    return null
  }
  const base = appConfig.base.replace(/\/+$/, '')
  const path = base && url.pathname.startsWith(`${base}/`) ? url.pathname.slice(base.length) : url.pathname
  return path.match(/^\/groups\/(\d+)\/?$/)?.[1] ?? null
}

function groupLink(text: string, url: URL, classes: DOMTokenList): RichLink | null {
  const match = text.match(GROUP_TEXT)
  const name = match?.[1]?.toLowerCase()
  if (!match || !name) {
    return null
  }
  const id = localGroupId(url)
  const named = match[2]?.toLowerCase()
  const trusted =
    !!id ||
    classes.contains('group') ||
    classes.contains('mention') ||
    (!!named && named === url.host.toLowerCase()) ||
    GROUP_PATH.test(url.pathname)
  if (!trusted) {
    return null
  }
  const host = named ?? (isLocal(url.host) ? null : url.host.toLowerCase())
  const acct = host && !isLocal(host) ? `${name}@${host}` : name
  return {
    type: 'link',
    kind: 'group',
    text: named && isLocal(named) ? `!${match[1]}` : text,
    to: id ? { name: 'group', params: { id } } : { name: 'groupLookup', query: { acct } },
    group: { acct, id },
  }
}

function displayUrl(text: string): string {
  if (!/^https?:\/\//i.test(text)) {
    return text
  }
  const short = text
    .replace(/^https?:\/\//i, '')
    .replace(/^www\./i, '')
    .replace(/\/$/, '')
  return short.length > URL_DISPLAY_LENGTH ? `${short.slice(0, URL_DISPLAY_LENGTH)}…` : short
}

function squash(text: string): string {
  return text.replace(/\s+/g, ' ')
}

function anchorText(node: Node): string {
  let out = ''
  node.childNodes.forEach((child) => {
    if (child.nodeType === Node.TEXT_NODE) {
      out += child.textContent ?? ''
    } else if (child instanceof Element && !SKIPPED.has(child.tagName)) {
      if (child.classList.contains('invisible')) {
        return
      }
      out += anchorText(child)
      if (child.classList.contains('ellipsis')) {
        out += '…'
      }
    }
  })
  return out
}

function linkFromAnchor(anchor: Element, source: RichSource): Draft[] {
  const text = squash(anchorText(anchor)).trim()
  if (!text) {
    return []
  }

  const url = parseUrl(anchor.getAttribute('href') ?? '')
  if (!url) {
    return [{ type: 'text', text }]
  }

  const mentions = source.mentions ?? []
  const tags = source.tags ?? []
  const classes = anchor.classList
  const rel = (anchor.getAttribute('rel') ?? '').split(/\s+/)

  const group = groupLink(text, url, classes)
  if (group) {
    return [group]
  }

  const isTag =
    classes.contains('hashtag') ||
    rel.includes('tag') ||
    (text.startsWith('#') && tags.some((tag) => sameUrl(tag.url, url)))
  if (isTag) {
    const name = text.startsWith('#') ? text.slice(1) : lastSegment(url)
    return name
      ? [{ type: 'link', kind: 'hashtag', text, to: (source.tagRoute ?? tagRoute)(name) }]
      : [{ type: 'text', text }]
  }

  const isMention =
    classes.contains('mention') ||
    mentions.some((mention) => sameUrl(mention.url, url)) ||
    (text.startsWith('@') && classes.contains('u-url'))
  if (isMention) {
    const acct = resolveAcct(text, url, mentions)
    return acct ? [{ type: 'link', kind: 'mention', text, to: profileRoute(acct), acct }] : [{ type: 'text', text }]
  }

  const route = isLocal(url.host) ? localRoute(url) : null
  if (route) {
    return [{ type: 'link', kind: 'internal', text: displayUrl(text), to: route }]
  }

  return [{ type: 'link', kind: 'external', text: displayUrl(text), href: url.href }]
}

function listMarker(item: Element): string {
  const list = item.parentElement
  if (list?.tagName !== 'OL') {
    return '• '
  }
  const start = Number.parseInt(list.getAttribute('start') ?? '1', 10)
  const position = Array.from(list.children)
    .filter((sibling) => sibling.tagName === 'LI')
    .indexOf(item)
  return `${(Number.isFinite(start) ? start : 1) + Math.max(0, position)}. `
}

function block(element: Element, kind: RichBlockKind, source: RichSource): RichBlock | null {
  if (kind === 'pre') {
    const text = (element.textContent ?? '').replace(/^\n+|\s+$/g, '')
    return text ? { type: 'block', block: 'pre', children: [{ type: 'text', text }] } : null
  }
  const children: Draft[] = []
  walk(element, source, children)
  const clean = finish(children)
  return clean.length > 0 ? { type: 'block', block: kind, children: clean } : null
}

function walk(parent: Node, source: RichSource, out: Draft[]) {
  parent.childNodes.forEach((child) => {
    if (child.nodeType === Node.TEXT_NODE) {
      const text = squash(child.textContent ?? '')
      if (text) {
        out.push({ type: 'text', text })
      }
      return
    }

    if (!(child instanceof Element) || SKIPPED.has(child.tagName) || child.classList.contains('quote-inline')) {
      return
    }

    const tag = child.tagName

    if (tag === 'BR') {
      out.push({ type: 'break' })
    } else if (tag === 'IMG') {
      const alt = child.getAttribute('alt')?.trim()
      if (alt) {
        out.push({ type: 'text', text: alt })
      }
    } else if (tag === 'A') {
      out.push(...linkFromAnchor(child, source))
    } else if (MARKS[tag] || (tag === 'MARK' && child.hasAttribute('data-issue'))) {
      const children: Draft[] = []
      walk(child, source, children)
      const clean = finish(children, false)
      if (clean.length > 0) {
        out.push({ type: 'mark', mark: MARKS[tag] ?? 'issue', children: clean })
      }
    } else if (source.blocks && BLOCKS[tag]) {
      const node = block(child, BLOCKS[tag], source)
      if (node) {
        out.push(node)
      }
    } else if (BLOCK_GAPS[tag]) {
      const size = BLOCK_GAPS[tag]
      out.push({ type: 'gap', size })
      if (tag === 'LI') {
        out.push({ type: 'text', text: listMarker(child) })
      }
      walk(child, source, out)
      out.push({ type: 'gap', size })
    } else {
      walk(child, source, out)
    }
  })
}

function finish(drafts: Draft[], trimEdges = true): RichNode[] {
  const out: RichNode[] = []
  let breaks = 0
  let gap = 0
  let afterBlock = false

  const flush = () => {
    const count = afterBlock ? 0 : Math.min(MAX_BREAKS, Math.max(breaks, gap))
    if (out.length > 0 || !trimEdges) {
      for (let i = 0; i < count; i++) {
        out.push({ type: 'break' })
      }
    }
    breaks = 0
    gap = 0
  }

  for (const node of drafts) {
    if (node.type === 'break') {
      breaks += 1
      continue
    }
    if (node.type === 'gap') {
      gap = Math.max(gap, node.size)
      continue
    }

    if (node.type === 'block') {
      breaks = 0
      gap = 0
      afterBlock = true
      const previous = out.at(-1)
      if (previous?.type === 'text') {
        previous.text = previous.text.replace(/ +$/, '')
      }
      out.push(node)
      continue
    }

    const pending = breaks > 0 || gap > 0
    if (node.type === 'text') {
      const atLineStart = pending || out.length === 0 || out.at(-1)?.type === 'block'
      const text = atLineStart ? node.text.replace(/^ +/, '') : node.text
      if (!text) {
        continue
      }
      if (pending) {
        flush()
      }
      afterBlock = false
      const previous = out.at(-1)
      if (previous?.type === 'text') {
        previous.text += text
      } else {
        out.push({ type: 'text', text })
      }
      continue
    }

    if (pending) {
      flush()
    }
    afterBlock = false
    out.push(node)
  }

  if (!trimEdges) {
    flush()
  }

  const last = out.at(-1)
  if (trimEdges && last?.type === 'text') {
    last.text = last.text.replace(/ +$/, '')
    if (!last.text) {
      out.pop()
    }
  }

  return out
}

export function parseHtml(html: string, source: RichSource = {}): RichNode[] {
  const doc = new DOMParser().parseFromString(html, 'text/html')
  const drafts: Draft[] = []
  walk(doc.body, source, drafts)
  return finish(drafts)
}

function trimUrl(raw: string): string {
  let url = raw
  while (url.length > 0) {
    const last = url.at(-1) as string
    if ('.,;:!?\'"'.includes(last) || (last === ')' && !url.includes('('))) {
      url = url.slice(0, -1)
    } else {
      break
    }
  }
  return url
}

function linkifyLine(line: string, out: Draft[], source: RichSource) {
  let cursor = 0

  for (const match of line.matchAll(TEXT_PATTERN)) {
    const index = match.index ?? 0
    let token = match[0]
    let node: RichNode | null = null

    if (match[1]) {
      token = trimUrl(match[1])
      const url = parseUrl(token)
      if (url) {
        const route = isLocal(url.host) ? localRoute(url) : null
        node = route
          ? { type: 'link', kind: 'internal', text: displayUrl(token), to: route }
          : { type: 'link', kind: 'external', text: displayUrl(token), href: url.href }
      }
    } else if (match[2]) {
      const handle = match[2].replace(/[.-]+$/, '')
      token = `@${handle}`
      const [username, host] = handle.split('@')
      if (username) {
        const acct = host ? localAcct(username, host) : username
        node = { type: 'link', kind: 'mention', text: token, to: profileRoute(acct), acct }
      }
    } else if (match[3] && !/^\d+$/.test(match[3])) {
      node = { type: 'link', kind: 'hashtag', text: token, to: (source.tagRoute ?? tagRoute)(match[3]) }
    }

    if (!node) {
      continue
    }
    if (index > cursor) {
      out.push({ type: 'text', text: line.slice(cursor, index) })
    }
    out.push(node)
    cursor = index + token.length
  }

  if (cursor < line.length) {
    out.push({ type: 'text', text: line.slice(cursor) })
  }
}

export function parseText(text: string, source: RichSource = {}): RichNode[] {
  const drafts: Draft[] = []
  text.split(/\r?\n/).forEach((line, index) => {
    if (index > 0) {
      drafts.push({ type: 'break' })
    }
    linkifyLine(line.replace(/[^\S\n]+/g, ' '), drafts, source)
  })
  return finish(drafts)
}

const EMOJI_PATTERN = /(^|[^\p{L}\p{N}:]):([a-zA-Z0-9_]{2,}):(?=[^\p{L}\p{N}:]|$)/gu

const EMOJI_WIDTH = 2

export const EMOJI_CLASS = 'inline-block h-[1.25em] w-auto max-w-[3em] object-contain align-[-0.25em]'

export function emojiMap(emojis: RichEmojiRef[] | null | undefined): Map<string, string> {
  const map = new Map<string, string>()
  for (const emoji of emojis ?? []) {
    if (emoji?.shortcode && typeof emoji.url === 'string' && /^https?:\/\//.test(emoji.url)) {
      map.set(emoji.shortcode, emoji.url)
    }
  }
  return map
}

export function stripEmoji(text: string, emojis: RichEmojiRef[] | null | undefined): string {
  const map = emojiMap(emojis)
  if (map.size === 0 || !text.includes(':')) {
    return text
  }
  return text
    .replace(EMOJI_PATTERN, (match: string, lead: string, code: string) => (map.has(code) ? lead : match))
    .replace(/[ \t]{2,}/g, ' ')
    .trim()
}

export function splitEmoji(text: string, map: Map<string, string>): (RichText | RichEmoji)[] {
  const out: (RichText | RichEmoji)[] = []
  let cursor = 0

  if (map.size === 0 || !text.includes(':')) {
    return [{ type: 'text', text }]
  }

  for (const match of text.matchAll(EMOJI_PATTERN)) {
    const url = map.get(match[2])
    if (!url) {
      continue
    }
    const start = (match.index ?? 0) + match[1].length
    if (start > cursor) {
      out.push({ type: 'text', text: text.slice(cursor, start) })
    }
    out.push({ type: 'emoji', shortcode: match[2], url })
    cursor = start + match[2].length + 2
  }

  if (cursor < text.length) {
    out.push({ type: 'text', text: text.slice(cursor) })
  }

  return out
}

export function withEmoji(nodes: RichNode[], map: Map<string, string>): RichNode[] {
  if (map.size === 0) {
    return nodes
  }

  return nodes.flatMap((node): RichNode[] => {
    if (node.type === 'text') {
      return splitEmoji(node.text, map)
    }
    if (node.type === 'mark' || node.type === 'block') {
      return [{ ...node, children: withEmoji(node.children, map) }]
    }
    return [node]
  })
}

export function parseRich(source: RichSource): RichNode[] {
  const html = source.html?.trim()
  const text = source.text?.trim()
  const nodes = html ? parseHtml(html, source) : text ? parseText(text, source) : []
  return withEmoji(nodes, emojiMap(source.emojis))
}

export function richLength(nodes: RichNode[]): number {
  let total = 0
  for (const node of nodes) {
    if (node.type === 'text' || node.type === 'link') {
      total += node.text.length
    } else if (node.type === 'emoji') {
      total += EMOJI_WIDTH
    } else if (node.type === 'mark' || node.type === 'block') {
      total += richLength(node.children)
    }
  }
  return total
}

function take(nodes: RichNode[], budget: { left: number }): RichNode[] {
  const out: RichNode[] = []

  for (const node of nodes) {
    if (budget.left <= 0) {
      break
    }
    if (node.type === 'break') {
      out.push(node)
    } else if (node.type === 'emoji') {
      budget.left -= EMOJI_WIDTH
      out.push(node)
    } else if (node.type === 'mark' || node.type === 'block') {
      const children = take(node.children, budget)
      if (children.length > 0) {
        out.push({ ...node, children })
      }
    } else {
      const text = node.text.slice(0, budget.left)
      budget.left -= text.length
      out.push({ ...node, text })
    }
  }

  while (out.at(-1)?.type === 'break') {
    out.pop()
  }

  return out
}

export function truncateRich(nodes: RichNode[], count: number): RichNode[] {
  if (!Number.isFinite(count)) {
    return nodes
  }
  return take(nodes, { left: Math.max(0, Math.floor(count)) })
}
