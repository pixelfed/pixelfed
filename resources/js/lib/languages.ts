const CODES = [
  'af ak am an ar as ast av ay az ba be bg bm bn bo br bs ca ce ckb cnr co cs cv cy da de dv dz ee el en eo es et eu',
  'fa ff fi fil fj fo fr fy ga gd gl gn gu gv ha haw he hi hr ht hu hy ia id ig ii is it iu ja jv ka kab ki kk kl km',
  'kn ko ks ku kw ky la lb lg li ln lo lt lu lv mg mi mk ml mn mr ms mt my nb nd ne nl nn no nv ny oc om or os pa pl',
  'ps pt qu rm rn ro ru rw sa sc sco sd se sg si sk sl sm sn so sq sr st su sv sw szl ta te tg th ti tk tl tn to tok',
  'tr ts tt ug uk ur uz ve vi wa wo xh yi yo yue za zh zh-TW zh-HK zu',
]
  .join(' ')
  .split(' ')

const LEGACY: Record<string, string> = { iw: 'he', in: 'id', ji: 'yi', jw: 'jv', mo: 'ro' }
const UNKNOWN = new Set(['und', 'mul', 'mis', 'zxx'])
const PATTERN = /^([a-z]{2,3})(?:-([a-z]{4}|[a-z]{2}|[0-9]{3}))?(?:-[a-z0-9]{1,8})*$/i

export interface LanguageOption {
  value: string
  label: string
}

export function normalizeLanguage(value: unknown): string | null {
  if (typeof value !== 'string') {
    return null
  }
  const tag = value.trim().replace(/_/g, '-')
  const match = tag.length <= 35 ? PATTERN.exec(tag) : null
  if (!match) {
    return null
  }
  const lower = match[1].toLowerCase()
  const primary = LEGACY[lower] ?? lower
  if (UNKNOWN.has(primary)) {
    return null
  }
  const sub = match[2]
  if (!sub) {
    return primary
  }
  return `${primary}-${sub.length === 4 ? sub[0].toUpperCase() + sub.slice(1).toLowerCase() : sub.toUpperCase()}`
}

export function baseLanguage(code: string): string {
  return code.split('-')[0].toLowerCase()
}

const CLOSE = [
  ['da', 'nb', 'nn', 'no'],
  ['bs', 'cnr', 'hr', 'sr'],
  ['id', 'ms'],
]

export function closeLanguages(a: string | null | undefined, b: string | null | undefined): boolean {
  if (!a || !b) {
    return false
  }
  const [x, y] = [baseLanguage(a), baseLanguage(b)]
  return x === y || CLOSE.some((group) => group.includes(x) && group.includes(y))
}

export function localeLanguage(locale: string | null | undefined): string | null {
  const code = normalizeLanguage(locale)
  if (!code) {
    return null
  }
  const [primary, sub = ''] = code.split('-')
  if (primary === 'zh') {
    return sub === 'TW' || sub === 'Hant' ? 'zh-TW' : sub === 'HK' || sub === 'MO' ? 'zh-HK' : 'zh'
  }
  return primary === 'me' ? 'cnr' : primary
}

let english: Intl.DisplayNames | null | undefined

function names(): Intl.DisplayNames | null {
  if (english === undefined) {
    try {
      english = new Intl.DisplayNames(['en'], { type: 'language', fallback: 'none' })
    } catch {
      english = null
    }
  }
  return english
}

function nameOf(code: string): string | null {
  try {
    const name = names()?.of(code)
    return name && name.toLowerCase() !== code.toLowerCase() ? name : null
  } catch {
    return null
  }
}

function nativeNameOf(code: string): string | null {
  try {
    const name = new Intl.DisplayNames([code], { type: 'language', fallback: 'none' }).of(code)
    return name && name.toLowerCase() !== code.toLowerCase() ? name : null
  } catch {
    return null
  }
}

export function languageName(code: string | null | undefined): string {
  if (!code) {
    return ''
  }
  return nameOf(code) ?? nameOf(baseLanguage(code)) ?? code
}

let known: { code: string; name: string; native: string | null }[] | null = null

function knownLanguages() {
  if (!known) {
    known = CODES.flatMap((code) => {
      const name = nameOf(code)
      return name ? [{ code, name, native: nativeNameOf(code) }] : []
    }).toSorted((a, b) => a.name.localeCompare(b.name, 'en'))
  }
  return known
}

export function languageOptions(include: (string | null | undefined)[] = [], native = false): LanguageOption[] {
  const list = knownLanguages().map(({ code, name, native: own }) => ({
    value: code,
    label: native && own && own.toLowerCase() !== name.toLowerCase() ? `${own} (${name})` : name,
  }))
  for (const code of include) {
    if (code && !list.some((option) => option.value === code)) {
      list.unshift({ value: code, label: languageName(code) })
    }
  }
  return list
}
