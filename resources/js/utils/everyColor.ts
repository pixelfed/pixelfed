import type { MediaFocus } from '@/types/pixelfed'
import type { YearReviewCard, YearReviewPhoto } from '@/types/yearReview'

const MIN_CHROMA = 0.02
const LETTER_WIDTH = 0.41
const NAME_HEIGHT = 0.66
const PURE_LIGHTNESS = [
  [0, 0.66],
  [29, 0.63],
  [60, 0.77],
  [100, 0.91],
  [142, 0.8],
  [195, 0.8],
  [240, 0.68],
  [264, 0.52],
  [300, 0.54],
  [360, 0.66],
]
const LIGHT_INK = '#ffffff'
const DARK_INK = '#000000'

export const NAME_LEADING = 0.9
export const HASHTAG_COLORS = [
  ['#ff5f9a', '#000000'],
  ['#ffc135', '#000000'],
  ['#3dcde3', '#000000'],
  ['#6cc83a', '#000000'],
  ['#e32012', '#ffffff'],
]
export const PLACE_COLORS = ['#5fb0e3', '#1fbdae', '#ff6a2d', '#1f63d0', '#2e9b57']
export const FOLLOWER_COLORS = ['#ffd23f', '#ffe14d', '#ffb3c7', '#ff5f9a', '#e32012', '#fbf3e0', '#c4120a']
export const FOLLOWING_COLORS = ['#3dcde3', '#8fb8f0', '#1fbdae', '#5c7cfa', '#cdb6f0', '#e3ebf9', '#2f6bde']
export const COLLECTION_TURNS = [-2.5, 1.5, -1, 2.5]
export const KIT_COLORS = hexes(
  'ff5f9a 1b3fa8 ffc135 6cc83a e32012 3dcde3 5d35ab ff9f1c 1fbdae 2f6bde ff6a2d a6cc46 ce2028 5fb0e3 ffe14d 2e9b57',
)
export const SKY_COLORS = hexes(
  '1b2a6b 1b2a6b 22347d 2c3f94 5c4bb0 b35fb8 ff7e8a ffa64d ffd23f bfe3f7 8fd0f5 5fb8ee 3fa3e6 3fa3e6 5fb8ee 8fd0f5 ffe08a ffb35c ff7a4d d9568f 8a4db0 4a3b9a 2c3390 22307f',
)

const SAMPLE_MONTHS = [9, 12, 14, 18, 24, 31, 28, 36, 29, 22, 11, 14]
const SAMPLE_COLORS = [
  '1B3FA8 2F6BDE 8FB8F0 E3EBF9 3A2E8B',
  '2C4BC4 6D8FE8 C9D6F2 F2C14E 7A3E9E',
  '2E9B57 88C95A 5FB0E3 D8E24A 3F6FE1',
  'FF8FB3 F9C6D9 6CC83A 1FB0AA FFD84D',
  'FF5F9A FFB3C7 1FBDAE 8EDDCF F9E04E 5C7CFA',
  '06AFA8 4FDDD0 FFE14D FF9F1C 2E8CF0 EB3A46',
  '0CA5B4 3DCDE3 FFDB33 FF6240 1F63D0 FBF3E0',
  'E32012 F7391A FF6A2D FFB01F C4120A F5281F',
  'EE5226 F8AC12 A6CC46 CE2028 4FA088 FFCF46',
  'D1470C EC801A F7B72A 9E2F18 E2571A',
  '5D35AB 8F5CD7 CDB6F0 EC801A 3A3666',
  '123AAE 1E5AE6 D21A24 EFEFEF 0B8A53 FFC135',
]

const NAMED_HUES: Record<string, number> = {
  pink: 0,
  red: 27,
  orange: 56,
  yellow: 96,
  lime: 124,
  green: 147,
  teal: 184,
  aqua: 220,
  blue: 262,
  purple: 303,
}
const YELLOW = (98 * Math.PI) / 180
const PULL = 0.62
const YELLOW_PULL = 0.86
const YELLOW_FROM = (32 * Math.PI) / 180
const YELLOW_UNTIL = (20 * Math.PI) / 180

function hexes(list: string): string[] {
  return list.split(' ').map((color) => `#${color}`)
}

type Lch = [lightness: number, chroma: number, hue: number]

const linear = (value: number) => (value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4)
const gamma = (value: number) => (value <= 0.0031308 ? value * 12.92 : 1.055 * value ** (1 / 2.4) - 0.055)
const clamp = (value: number, min: number, max: number) => Math.min(max, Math.max(min, value))

function channels(hex: string): number[] {
  const value = Number.parseInt(hex.replace('#', ''), 16) || 0
  return [(value >> 16) & 255, (value >> 8) & 255, value & 255].map((channel) => linear(channel / 255))
}

function toLch(hex: string): Lch {
  const [r, g, b] = channels(hex)
  const l = Math.cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b)
  const m = Math.cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b)
  const s = Math.cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b)
  const lightness = 0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s
  const x = 1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s
  const y = 0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s
  return [lightness, Math.hypot(x, y), Math.atan2(y, x)]
}

function toRgb([lightness, chroma, hue]: Lch): number[] {
  const x = Math.cos(hue) * chroma
  const y = Math.sin(hue) * chroma
  const l = (lightness + 0.3963377774 * x + 0.2158037573 * y) ** 3
  const m = (lightness - 0.1055613458 * x - 0.0638541728 * y) ** 3
  const s = (lightness - 0.0894841775 * x - 1.291485548 * y) ** 3
  return [
    4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
    -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
    -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
  ]
}

function toHex(color: Lch): string {
  let [, chroma] = color
  let rgb = toRgb(color)
  while (chroma > 0 && rgb.some((value) => value < -0.002 || value > 1.002)) {
    chroma = Math.max(0, chroma - 0.005)
    rgb = toRgb([color[0], chroma, color[2]])
  }
  return `#${rgb
    .map((value) =>
      Math.round(gamma(clamp(value, 0, 1)) * 255)
        .toString(16)
        .padStart(2, '0'),
    )
    .join('')}`
}

function pureLightness(hue: number): number {
  const angle = ((hue * 180) / Math.PI + 360) % 360
  const next = PURE_LIGHTNESS.findIndex(([at]) => at > angle)
  const [toAngle, to] = PURE_LIGHTNESS[next]
  const [fromAngle, from] = PURE_LIGHTNESS[next - 1]
  return from + ((angle - fromAngle) / (toAngle - fromAngle)) * (to - from)
}

const vividCache = new Map<string, string>()

export function vivid(hex: string): string {
  const key = hex.replace('#', '').toLowerCase()
  const cached = vividCache.get(key)
  if (cached) {
    return cached
  }
  const [lightness, chroma, angle] = toLch(key)
  let color = `#${key}`
  if (chroma >= MIN_CHROMA) {
    const yellow = Math.max(0, 1 - Math.abs(angle - YELLOW) / (angle < YELLOW ? YELLOW_FROM : YELLOW_UNTIL))
    const hue = angle + (YELLOW - angle) * yellow * 0.5
    const pull = PULL + (YELLOW_PULL - PULL) * Math.min(1, yellow * 1.6)
    color = toHex([lightness * (1 - pull) + pureLightness(hue) * pull, clamp(chroma * 1.6 + 0.045, 0.1, 0.27), hue])
  }
  vividCache.set(key, color)
  return color
}

export function namedColor(name: string, hex: string): string {
  const anchor = NAMED_HUES[name]
  const [lightness, chroma, angle] = toLch(hex)
  if (anchor === undefined || chroma < MIN_CHROMA) {
    return vivid(hex)
  }
  const target = (anchor * Math.PI) / 180
  const away = Math.atan2(Math.sin(angle - target), Math.cos(angle - target))
  const hue = target + away * 0.35
  return toHex([lightness * 0.15 + pureLightness(hue) * 0.85, clamp(chroma * 1.6 + 0.08, 0.15, 0.27), hue])
}

export function vividAll(colors: readonly string[]): string[] {
  return colors.map((color) => vivid(color))
}

export function inkOn(hex: string): string {
  const [r, g, b] = channels(hex)
  const luminance = 0.2126 * r + 0.7152 * g + 0.0722 * b
  return luminance > 0.3 ? DARK_INK : LIGHT_INK
}

export function hueOf(hex: string): number | null {
  const [, chroma, hue] = toLch(hex)
  return chroma < MIN_CHROMA ? null : ((hue * 180) / Math.PI + 360) % 360
}

export function wave(at: number, low: number, high: number): number {
  return low + (high - low) * (0.5 + 0.32 * Math.sin(at * 9.5 + 0.6) + 0.18 * Math.sin(at * 31))
}

export function spread<T>(items: readonly T[], count: number): T[] {
  if (items.length === 0) {
    return []
  }
  return Array.from({ length: count }, (_, index) => items[Math.floor((index * items.length) / count)])
}

export function randomizer(seed: number): () => number {
  let state = (Math.abs(Math.floor(seed)) % 2147483646) + 1
  return () => {
    state = (state * 16807) % 2147483647
    return (state - 1) / 2147483646
  }
}

let sample: string[] | null = null

export function sampleStripes(count: number): string[] {
  if (!sample) {
    const random = randomizer(76)
    sample = SAMPLE_MONTHS.flatMap((photos, month) => {
      const colors = SAMPLE_COLORS[month].split(' ')
      return Array.from({ length: photos }, () => `#${colors[Math.floor(random() * colors.length)]}`)
    })
  }
  return spread(sample, count)
}

export function shares(values: readonly number[], total: number, minimum: number): number[] {
  if (values.length === 0) {
    return []
  }
  const floor = Math.min(minimum, total / values.length)
  const sum = values.reduce((all, value) => all + value, 0) || 1
  const room = total - floor * values.length
  return values.map((value) => floor + (value / sum) * room)
}

export function cardPhotos(card: YearReviewCard | undefined): YearReviewPhoto[] {
  switch (card?.type) {
    case 'color':
      return card.photos
    case 'top_photo':
      return [card.photo]
    case 'places':
      return card.places.flatMap((place) => place.photo ?? [])
    case 'stories':
      return card.photo ? [card.photo] : []
    case 'collections':
      return card.collections.flatMap((collection) => collection.photo ?? [])
    default:
      return []
  }
}

export function photoSource(photo: YearReviewPhoto): string {
  if (photo.type === 'story') {
    return photo.image_url
  }
  return (photo.type === 'image' ? photo.url : null) || photo.preview_url || photo.image_url
}

export function cardFocus(card: YearReviewCard): MediaFocus {
  switch (card.type) {
    case 'months':
    case 'hashtags':
      return { x: 0, y: 0 }
    case 'hours':
    case 'stories':
    case 'collections':
    case 'receipt':
      return { x: 0, y: 1 }
    default:
      return { x: 0, y: -1 }
  }
}

export function defaultPicks(cards: number, limit: number): number[] {
  if (cards <= limit) {
    return Array.from({ length: cards }, (_, index) => index)
  }
  const ends = [0, cards - 1, cards - 2, 1]
  return (limit === 1 ? [cards - 1] : ends.slice(0, Math.min(limit, ends.length))).toSorted((a, b) => a - b)
}

function groups(parts: string[], lines: number): string[][] {
  if (lines === 1) {
    return [[parts.join('')]]
  }
  return parts
    .slice(0, parts.length - lines + 1)
    .flatMap((_, index) =>
      groups(parts.slice(index + 1), lines - 1).map((rest) => [parts.slice(0, index + 1).join(''), ...rest]),
    )
}

export function posterName(name: string, room: number): string {
  const parts = name.match(/[^_.-]+[_.-]*|[_.-]+/g) ?? [name]
  const options = [1, 2, 3].filter((lines) => lines <= parts.length).flatMap((lines) => groups(parts, lines))
  const size = (lines: string[]) =>
    Math.min(
      1 / (LETTER_WIDTH * Math.max(...lines.map((line) => line.length))),
      room / (NAME_LEADING * (lines.length - 1) + NAME_HEIGHT),
    )
  return options.toSorted((a, b) => size(b) - size(a))[0].join('\n')
}
