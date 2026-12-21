import type { RouteLocationRaw } from 'vue-router'
import type { Group } from '@/types/groups'
export type GroupSearchSort = 'best' | 'newest'

export type GroupSearchRange = 'any' | 'week' | 'month' | 'year'

export interface GroupSearchParams {
  q: string
  sort: GroupSearchSort
  range: GroupSearchRange
  photos: boolean
}

export interface HighlightPart {
  text: string
  hit: boolean
}

export const GROUP_SEARCH_SORTS: { key: GroupSearchSort; label: string }[] = [
  { key: 'best', label: 'webui.groups.group_search_helpers.sort_best' },
  { key: 'newest', label: 'webui.common.newest' },
]

export const GROUP_SEARCH_RANGES: { key: GroupSearchRange; label: string }[] = [
  { key: 'any', label: 'webui.groups.group_search_helpers.range_any' },
  { key: 'week', label: 'webui.groups.group_search_helpers.range_week' },
  { key: 'month', label: 'webui.groups.group_search_helpers.range_month' },
  { key: 'year', label: 'webui.groups.group_search_helpers.range_year' },
]

export const SIMILAR_MIN_WORDS = 3

const MAX_QUERY = 200

const MAX_TERMS = 8

const STOP_WORDS = new Set(
  'a about an and any anyone are as at be but by can do does for from has have how i if in into is it its me my of on or our so that the their them then there they this to was we what when where which who why will with you your'.split(
    ' ',
  ),
)

const WIDE = /[\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}\p{Script=Hangul}]/u

export function searchWords(text: string): string[] {
  return text
    .slice(0, MAX_QUERY)
    .toLowerCase()
    .split(/[^\p{L}\p{N}]+/u)
    .filter(Boolean)
}

function stem(word: string): string {
  if (!/^[a-z]+$/.test(word)) {
    return word
  }
  if (word.length > 5 && word.endsWith('ing')) {
    return word.slice(0, -3)
  }
  if (word.length > 4 && word.endsWith('ed')) {
    return word.slice(0, -2)
  }
  if (word.length > 3 && word.endsWith('s') && !word.endsWith('ss')) {
    return word.slice(0, -1)
  }
  return word
}

export function searchTerms(text: string): string[] {
  const all: string[] = []
  const kept: string[] = []
  for (const word of searchWords(text)) {
    const term = stem(word.slice(0, 64))
    if ((term.length < 2 && !WIDE.test(term)) || all.includes(term)) {
      continue
    }
    all.push(term)
    if (!STOP_WORDS.has(word)) {
      kept.push(term)
    }
  }
  return (kept.length ? kept : all).slice(0, MAX_TERMS)
}

function escape(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}

function matcher(terms: string[]): RegExp | null {
  if (!terms.length) {
    return null
  }
  const parts = [...terms]
    .toSorted((a, b) => b.length - a.length)
    .map((term) => (WIDE.test(term) ? escape(term) : `(?<![\\p{L}\\p{N}])${escape(term)}[\\p{L}\\p{N}]*`))
  return new RegExp(parts.join('|'), 'giu')
}

export function highlight(text: string, terms: string[]): HighlightPart[] {
  const pattern = matcher(terms)
  if (!pattern || !text) {
    return text ? [{ text, hit: false }] : []
  }
  const parts: HighlightPart[] = []
  let last = 0
  for (const match of text.matchAll(pattern)) {
    const start = match.index ?? 0
    if (!match[0]) {
      continue
    }
    if (start > last) {
      parts.push({ text: text.slice(last, start), hit: false })
    }
    parts.push({ text: match[0], hit: true })
    last = start + match[0].length
  }
  if (last < text.length) {
    parts.push({ text: text.slice(last), hit: false })
  }
  return parts
}

export function snippet(text: string, terms: string[], lead = 48): string {
  const clean = text.replace(/\s+/g, ' ').trim()
  const pattern = matcher(terms)
  const found = pattern ? clean.search(pattern) : -1
  if (found <= lead + 12) {
    return clean
  }
  const from = clean.lastIndexOf(' ', found - lead)
  return `…${clean.slice(from > 0 ? from + 1 : found - lead)}`
}

export function similarSource(title: string, text: string): string {
  const heading = title.trim()
  if (heading) {
    return heading
  }
  return (
    text
      .split('\n')
      .map((line) => line.trim())
      .find(Boolean) ?? ''
  )
}

export function groupSearchRoute(id: string, params: Partial<GroupSearchParams> = {}): RouteLocationRaw {
  const query: Record<string, string> = {}
  if (params.q?.trim()) {
    query.q = params.q.trim()
  }
  if (params.sort && params.sort !== 'best') {
    query.sort = params.sort
  }
  if (params.range && params.range !== 'any') {
    query.range = params.range
  }
  if (params.photos) {
    query.photos = '1'
  }
  return { name: 'groupSearch', params: { id }, query }
}

export function groupAskRoute(id: string, q: string): RouteLocationRaw {
  return { name: 'group', params: { id }, query: { ask: q.trim().slice(0, MAX_QUERY) } }
}

export function searchLock(
  group: Pick<Group, 'membership' | 'self' | 'signed_in_only'> | null | undefined,
  user: { is_admin?: boolean } | null | undefined,
): 'private' | 'signed-in' | null {
  if (!group) {
    return null
  }
  if (group.membership === 'private' && !group.self?.is_member && !user?.is_admin) {
    return 'private'
  }
  return !user && group.signed_in_only ? 'signed-in' : null
}

export function readSearchParams(query: Record<string, unknown>): GroupSearchParams {
  const value = (key: string) => (typeof query[key] === 'string' ? (query[key] as string) : '')
  const sort = value('sort')
  const range = value('range')
  return {
    q: value('q').slice(0, MAX_QUERY),
    sort: GROUP_SEARCH_SORTS.some((item) => item.key === sort) ? (sort as GroupSearchSort) : 'best',
    range: GROUP_SEARCH_RANGES.some((item) => item.key === range) ? (range as GroupSearchRange) : 'any',
    photos: value('photos') === '1',
  }
}
