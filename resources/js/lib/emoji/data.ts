import { detectSupport, type EmojiSupport } from '@/lib/emoji/support'
import type { CustomEmoji } from '@/types/pixelfed'

type SkinField = 0 | 1 | string[]
type BaseRow = [
  emoji: string,
  group: number,
  version: number,
  label: string,
  tags: string,
  codes: string,
  skins: SkinField,
]

interface BaseFile {
  version: string
  emoji: BaseRow[]
}

interface LocaleFile {
  version: string
  names: [label: string, tags: string][]
}

export const TONES = ['\u{1F3FB}', '\u{1F3FC}', '\u{1F3FD}', '\u{1F3FE}', '\u{1F3FF}'] as const

export const GROUPS = [
  { label: 'webui.emoji.groups.smileys_emotion', icon: 'happy-outline' },
  { label: 'webui.emoji.groups.people_body', icon: 'hand-left-outline' },
  { label: 'webui.emoji.groups.animals_nature', icon: 'paw-outline' },
  { label: 'webui.emoji.groups.food_drink', icon: 'pizza-outline' },
  { label: 'webui.emoji.groups.travel_places', icon: 'airplane-outline' },
  { label: 'webui.emoji.groups.activities', icon: 'football-outline' },
  { label: 'webui.emoji.groups.objects', icon: 'bulb-outline' },
  { label: 'webui.emoji.groups.symbols', icon: 'heart-outline' },
  { label: 'webui.emoji.groups.flags', icon: 'flag-outline' },
] as const

export interface SystemEmoji {
  kind: 'system'
  key: string
  emoji: string
  group: number
  name: string
  shortcode: string
  search: string
  skins: readonly string[] | null
}

export interface PickerCustomEmoji {
  kind: 'custom'
  key: string
  emoji: string
  name: string
  shortcode: string
  url: string
  category: string
  search: string
}

export type PickerEmoji = SystemEmoji | PickerCustomEmoji

export interface EmojiCatalog {
  system: readonly SystemEmoji[]
  groups: readonly (readonly SystemEmoji[])[]
  byKey: ReadonlyMap<string, SystemEmoji>
}

const baseFiles = import.meta.glob<BaseFile>('../../assets/emoji/base.json', { import: 'default' })
const localeFiles = import.meta.glob<LocaleFile>(['../../assets/emoji/*.json', '!../../assets/emoji/base.json'], {
  import: 'default',
})
const LOCALES = new Map(
  Object.keys(localeFiles).map((path) => [path.slice(path.lastIndexOf('/') + 1, -'.json'.length), path]),
)
const ALIASES: Record<string, string> = {
  'zh-tw': 'zh-hant',
  'zh-hk': 'zh-hant',
  'zh-mo': 'zh-hant',
  no: 'nb',
  nn: 'nb',
}
const TONE_RE = /[\u{1F3FB}-\u{1F3FF}]/gu
const SPLIT_RE = /[\s|_:,.’'()-]+/u

const catalogs = new Map<string, Promise<EmojiCatalog>>()

export function emojiLocale(lang = document.documentElement.lang || 'en'): string {
  const code = lang.toLowerCase().replace('_', '-')
  for (const candidate of [code, code.split('-')[0] ?? '']) {
    const name = ALIASES[candidate] ?? candidate
    if (LOCALES.has(name)) {
      return name
    }
  }
  return 'en'
}

export function stripTone(emoji: string): string {
  return emoji.replace(TONE_RE, '')
}

export function haystack(...parts: string[]): string {
  return ` ${parts.join(' ').toLowerCase().split(SPLIT_RE).join(' ')} `
}

export function withTone(item: SystemEmoji, tone: number): string {
  return tone > 0 && item.skins ? (item.skins[tone - 1] ?? item.emoji) : item.emoji
}

function skinsFor(emoji: string, field: SkinField): string[] | null {
  if (Array.isArray(field)) {
    return field
  }
  if (field !== 1) {
    return null
  }
  const [first = '', ...rest] = Array.from(emoji)
  if (rest[0] === '️') {
    rest.shift()
  }
  return TONES.map((tone) => first + tone + rest.join(''))
}

function isFlag(emoji: string): boolean {
  const code = emoji.codePointAt(0) ?? 0
  return (code >= 0x1f1e6 && code <= 0x1f1ff) || emoji.includes('\u{E0067}')
}

async function build(locale: string): Promise<EmojiCatalog> {
  const loadBase = baseFiles['../../assets/emoji/base.json']
  const path = LOCALES.get(locale)
  const [base, names] = await Promise.all([
    loadBase ? loadBase() : Promise.resolve<BaseFile>({ version: '', emoji: [] }),
    path && localeFiles[path] ? localeFiles[path]().catch(() => null) : Promise.resolve(null),
  ])
  const support: EmojiSupport = detectSupport(base.emoji.map((row) => [row[0], row[2]]))
  const system: SystemEmoji[] = []
  const groups: SystemEmoji[][] = GROUPS.map(() => [])
  const byKey = new Map<string, SystemEmoji>()

  base.emoji.forEach(([emoji, group, version, label, tags, codes, skins], index) => {
    if (version > support.version || (!support.flags && isFlag(emoji))) {
      return
    }
    const [localLabel = '', localTags = ''] = names?.names[index] ?? []
    const shortcodes = codes ? codes.split('|') : []
    const item: SystemEmoji = {
      kind: 'system',
      key: emoji,
      emoji,
      group,
      name: localLabel || label,
      shortcode: shortcodes[0] ?? '',
      search: `${haystack(localLabel, localTags, label, tags, ...shortcodes)}${shortcodes.join(' ')} `,
      skins: skinsFor(emoji, skins),
    }
    system.push(item)
    groups[group]?.push(item)
    byKey.set(emoji, item)
  })

  return { system, groups, byKey }
}

export function loadEmojiCatalog(locale = emojiLocale()): Promise<EmojiCatalog> {
  let catalog = catalogs.get(locale)
  if (!catalog) {
    catalog = build(locale)
    catalogs.set(locale, catalog)
    catalog.catch(() => catalogs.delete(locale))
  }
  return catalog
}

export function customPickerEmoji(list: readonly CustomEmoji[] | null | undefined): PickerCustomEmoji[] {
  const rank = (item: PickerCustomEmoji) => (item.category === 'Custom' ? '' : item.category)
  return (list ?? [])
    .filter((item) => item.visible_in_picker !== false)
    .map((item) => ({
      kind: 'custom' as const,
      key: `:${item.shortcode}:`,
      emoji: `:${item.shortcode}:`,
      name: item.shortcode,
      shortcode: item.shortcode,
      url: item.static_url || item.url,
      category: item.category || 'Custom',
      search: `${haystack(item.shortcode, item.category ?? '')}${item.shortcode.toLowerCase()} `,
    }))
    .toSorted((a, b) => rank(a).localeCompare(rank(b)) || a.shortcode.localeCompare(b.shortcode))
}

export function searchEmoji(items: readonly PickerEmoji[], query: string, limit = 240): PickerEmoji[] {
  const needle = query.trim().toLowerCase().replace(/^:|:$/g, '')
  const words = needle.split(SPLIT_RE).filter(Boolean)
  if (!words.length) {
    return []
  }
  const exact = needle.replace(/\s+/g, '_')
  const tiers: PickerEmoji[][] = [[], [], [], []]

  for (const item of items) {
    const text = item.search
    if (!words.every((word) => text.includes(word))) {
      continue
    }
    const name = item.name.toLowerCase()
    if (item.shortcode === exact || name === needle) {
      tiers[0]?.push(item)
    } else if (name.startsWith(needle) || item.shortcode.startsWith(exact)) {
      tiers[1]?.push(item)
    } else if (words.every((word) => text.includes(` ${word}`))) {
      tiers[2]?.push(item)
    } else {
      tiers[3]?.push(item)
    }
  }

  tiers[1]?.sort((a, b) => a.name.length - b.name.length)

  return tiers
    .flatMap((tier) => [
      ...tier.filter((item) => item.kind === 'custom'),
      ...tier.filter((item) => item.kind === 'system'),
    ])
    .slice(0, limit)
}
