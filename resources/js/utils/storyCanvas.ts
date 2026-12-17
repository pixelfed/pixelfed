import type { StoryOverlay } from '@/types/stories'

export const STORY_WIDTH = 1080
export const STORY_HEIGHT = 1920
export const MAX_STICKERS = 4
export const MAX_TEXT_LENGTH = 250
export const MAX_SOURCE_EDGE = 4096
export const MIN_STICKER_SCALE = 0.4
export const MAX_STICKER_SCALE = 3
export const MAX_PHOTO_ZOOM = 4

export type StickerType = 'text' | 'mention' | 'hashtag' | 'url'
export type StickerFont = 'default' | 'bold' | 'serif' | 'mono'
export type StickerBackground = string

export interface Sticker {
  id: string
  type: StickerType
  content: string
  x: number
  y: number
  scale: number
  rotation: number
  fontSize: number
  color: string
  background: StickerBackground
  font: StickerFont
}

export interface StoryPhoto {
  source: CanvasImageSource
  width: number
  height: number
  x: number
  y: number
  zoom: number
}

export interface StoryPostCard {
  photo: CanvasImageSource
  photoWidth: number
  photoHeight: number
  avatar: CanvasImageSource | null
  username: string
  group?: string | null
  x: number
  y: number
  scale: number
}

export interface StoryPollDraft {
  question: string
  options: string[]
  x: number
  y: number
  scale: number
  rotation: number
}

export interface StoryScene {
  photo: StoryPhoto | null
  background: string
  stickers: Sticker[]
  card?: StoryPostCard | null
  backdrop?: [string, string] | null
  poll?: StoryPollDraft | null
}

export const MAX_POLL_QUESTION = 60
export const MAX_POLL_OPTION = 30
export const MIN_POLL_OPTIONS = 2
export const MAX_POLL_OPTIONS = 4
export const MIN_POLL_SCALE = 0.6
export const MAX_POLL_SCALE = 1.4

const POLL_WIDTH = 760
const POLL_PAD = 40
const POLL_QUESTION = 52
const POLL_QUESTION_LINE = 62
const POLL_ROW = 104
const POLL_GAP = 20
const POLL_OPTION = 42

export const CARD_WIDTH = 720
export const MIN_CARD_SCALE = 0.55
export const MAX_CARD_SCALE = 1.35

export const CARD_BACKDROPS: { key: string; label: string; colors: [string, string] | null }[] = [
  { key: 'photo', label: 'Colors from the photo', colors: null },
  { key: 'dusk', label: 'Dusk', colors: ['#C9B8D9', '#3C4A6B'] },
  { key: 'sea', label: 'Sea', colors: ['#9FB4C7', '#4F6B7A'] },
  { key: 'charcoal', label: 'Charcoal', colors: ['#2C2C2E', '#111111'] },
  { key: 'paper', label: 'Paper', colors: ['#F5F1EA', '#E2DACB'] },
]

export interface StickerBox {
  lines: string[]
  width: number
  height: number
  lineHeight: number
  padX: number
  padY: number
  radius: number
  icon: number
}

export interface FrameEdges {
  left: boolean
  right: boolean
  top: boolean
  bottom: boolean
  centerX?: boolean
  centerY?: boolean
}

export const SNAP_DISTANCE = 18
export const ANGLE_SNAP = 4
export const ANGLE_STOPS = [-180, -90, 0, 90, 180]
export const WRAP_MARGIN = 48
const WRAP_CACHE_LIMIT = 64
const wrapCache = new Map<string, string[]>()
export const MAX_LINK_LENGTH = 250

const LINK_ICON_PATH = 'M208 352h-64a96 96 0 010-192h64M304 160h64a96 96 0 010 192h-64M163.29 256h187.42'
let linkIcon: Path2D | null = null
let measurer: CanvasRenderingContext2D | null = null

function measuringContext(): CanvasRenderingContext2D | null {
  measurer ??= document.createElement('canvas').getContext('2d')
  return measurer
}

function drawLinkIcon(ctx: CanvasRenderingContext2D, x: number, y: number, size: number, color: string) {
  linkIcon ??= new Path2D(LINK_ICON_PATH)
  ctx.save()
  ctx.translate(x, y - size / 2)
  ctx.scale(size / 512, size / 512)
  ctx.strokeStyle = color
  ctx.lineWidth = 40
  ctx.lineCap = 'round'
  ctx.lineJoin = 'round'
  ctx.stroke(linkIcon)
  ctx.restore()
}

export const STICKER_FONTS: Record<StickerFont, { label: string; weight: number; family: string }> = {
  default: { label: 'Classic', weight: 600, family: '"Inter Variable", Inter, system-ui, sans-serif' },
  bold: {
    label: 'Strong',
    weight: 800,
    family: '"Inter Tight Variable", "Inter Variable", Inter, system-ui, sans-serif',
  },
  serif: { label: 'Serif', weight: 500, family: 'Georgia, "Times New Roman", serif' },
  mono: { label: 'Mono', weight: 500, family: 'ui-monospace, "SF Mono", Menlo, Consolas, monospace' },
}

export const STICKER_COLORS = [
  { value: '#FFFFFF', label: 'White' },
  { value: '#000000', label: 'Black' },
  { value: '#FF3B30', label: 'Red' },
  { value: '#FF9500', label: 'Orange' },
  { value: '#FFCC00', label: 'Yellow' },
  { value: '#34C759', label: 'Green' },
  { value: '#0A84FF', label: 'Blue' },
  { value: '#5E5CE6', label: 'Indigo' },
  { value: '#FF2D55', label: 'Pink' },
]

export const HEX_COLOR = /^#[0-9A-F]{6}$/

export function hexColor(value: string): string | null {
  const color = value.trim().toUpperCase()
  return HEX_COLOR.test(color) ? color : null
}

export const STICKER_BACKGROUNDS: { value: StickerBackground; label: string }[] = [
  { value: 'transparent', label: 'No background' },
  { value: '#FFFFFF', label: 'White background' },
  { value: '#000000', label: 'Black background' },
]

export const PHOTO_BACKGROUNDS = [
  { value: '#000000', label: 'Black' },
  { value: '#1C1C1E', label: 'Charcoal' },
  { value: '#FFFFFF', label: 'White' },
]

const TEXT_PATTERN = /^[a-zA-Z0-9\s\p{P}\p{S}]*$/u
const HASHTAG_PATTERN = /^[A-Za-z0-9_]{1,29}$/

export function textError(value: string): string | null {
  const text = value.trim()
  if (!text) {
    return 'Type something first.'
  }
  if (text.length > MAX_TEXT_LENGTH) {
    return `Keep it under ${MAX_TEXT_LENGTH} characters.`
  }
  if (!TEXT_PATTERN.test(text)) {
    return 'Use letters A to Z, numbers, punctuation and emoji.'
  }
  return null
}

export function normalizeHashtag(value: string): string | null {
  const name = value.trim().replace(/^#+/, '')
  return HASHTAG_PATTERN.test(name) ? `#${name}` : null
}

/**
 * Turns what someone typed into an https link, or explains why it can't be
 * one. A missing scheme gets https://.
 */
export function normalizeLink(value: string): { url: string } | { error: string } {
  const text = value.trim()
  if (!text) {
    return { error: 'Paste a link first.' }
  }
  const withScheme = /^[a-z][a-z0-9+.-]*:/i.test(text) ? text : `https://${text}`
  let parsed: URL
  try {
    parsed = new URL(withScheme)
  } catch {
    return { error: "That doesn't look like a link." }
  }
  if (parsed.protocol !== 'https:') {
    return { error: 'Use a link that starts with https://' }
  }
  if (!parsed.hostname.includes('.') || /\s/.test(text)) {
    return { error: "That doesn't look like a link." }
  }
  const url = parsed.toString()
  if (url.length > MAX_LINK_LENGTH) {
    return { error: `Keep the link under ${MAX_LINK_LENGTH} characters.` }
  }
  return { url }
}

/**
 * The short text a link sticker shows: the host, plus the path when it's short.
 */
export function linkLabel(url: string): string {
  try {
    const parsed = new URL(url)
    const host = parsed.hostname.replace(/^www\./i, '')
    const path = parsed.pathname === '/' ? '' : parsed.pathname.replace(/\/$/, '')
    return host.length + path.length <= 26 ? `${host}${path}` : host
  } catch {
    return url
  }
}

export function clamp(value: number, min: number, max: number): number {
  return Math.min(Math.max(value, min), max)
}

export function coverScale(photo: Pick<StoryPhoto, 'width' | 'height'>): number {
  return Math.max(STORY_WIDTH / photo.width, STORY_HEIGHT / photo.height)
}

export function minPhotoZoom(photo: Pick<StoryPhoto, 'width' | 'height'>): number {
  const contain = Math.min(STORY_WIDTH / photo.width, STORY_HEIGHT / photo.height)
  return Math.min(1, contain / coverScale(photo))
}

export function stickerFont(sticker: Pick<Sticker, 'font' | 'fontSize'>): string {
  const font = STICKER_FONTS[sticker.font]
  return `${font.weight} ${sticker.fontSize}px ${font.family}`
}

function breakWord(ctx: CanvasRenderingContext2D, word: string, room: number): string[] {
  const pieces: string[] = []
  let piece = ''
  for (const char of word) {
    if (piece && ctx.measureText(piece + char).width > room) {
      pieces.push(piece)
      piece = char
    } else {
      piece += char
    }
  }
  if (piece) {
    pieces.push(piece)
  }
  return pieces
}

export function wrapStickerText(ctx: CanvasRenderingContext2D, text: string, room: number): string[] {
  const key = `${ctx.font}|${Math.round(room)}|${text}`
  const cached = wrapCache.get(key)
  if (cached) {
    return cached
  }

  const lines: string[] = []
  for (const paragraph of text.split('\n')) {
    const words = paragraph.split(/\s+/).filter(Boolean)
    let line = ''
    for (const word of words) {
      const pieces = ctx.measureText(word).width > room ? breakWord(ctx, word, room) : [word]
      for (const piece of pieces) {
        const next = line ? `${line} ${piece}` : piece
        if (!line || ctx.measureText(next).width <= room) {
          line = next
        } else {
          lines.push(line)
          line = piece
        }
      }
    }
    lines.push(line)
  }

  if (wrapCache.size >= WRAP_CACHE_LIMIT) {
    wrapCache.delete(wrapCache.keys().next().value as string)
  }
  wrapCache.set(key, lines)
  return lines
}

export function snapAngle(value: number): number {
  const angle = ((((value + 180) % 360) + 360) % 360) - 180
  const stop = ANGLE_STOPS.find((target) => Math.abs(angle - target) <= ANGLE_SNAP)
  if (stop === undefined) {
    return Math.round(angle)
  }
  return stop === -180 ? 180 : stop
}

export function measureSticker(ctx: CanvasRenderingContext2D, sticker: Sticker, wrap = true): StickerBox {
  ctx.font = stickerFont(sticker)
  const boxed = sticker.background !== 'transparent'
  const padX = sticker.fontSize * (boxed ? 0.45 : 0.12)
  const padY = sticker.fontSize * (boxed ? 0.28 : 0.08)
  const lineHeight = sticker.fontSize * 1.22
  const icon = sticker.type === 'url' ? sticker.fontSize * 1.35 : 0
  const room = Math.max(sticker.fontSize * 1.5, (STORY_WIDTH - WRAP_MARGIN * 2) / sticker.scale - padX * 2 - icon)
  const lines =
    sticker.type === 'url'
      ? [linkLabel(sticker.content)]
      : wrap
        ? wrapStickerText(ctx, sticker.content, room)
        : sticker.content.split('\n')
  const widest = Math.max(...lines.map((line) => ctx.measureText(line).width), sticker.fontSize * 0.5)

  return {
    lines,
    width: widest + icon + padX * 2,
    height: lines.length * lineHeight + padY * 2,
    lineHeight,
    padX,
    padY,
    radius: sticker.fontSize * 0.36,
    icon,
  }
}

/**
 * Half the width and height of the area a sticker covers, after its scale
 * and rotation.
 */
export function stickerExtent(
  ctx: CanvasRenderingContext2D,
  sticker: Sticker,
): { halfWidth: number; halfHeight: number } {
  const box = measureSticker(ctx, sticker)
  const angle = (sticker.rotation * Math.PI) / 180
  const cos = Math.abs(Math.cos(angle))
  const sin = Math.abs(Math.sin(angle))
  const width = box.width * sticker.scale
  const height = box.height * sticker.scale
  return {
    halfWidth: (width * cos + height * sin) / 2,
    halfHeight: (width * sin + height * cos) / 2,
  }
}

function fitAxis(
  value: number,
  half: number,
  size: number,
  center: boolean,
): { value: number; low: boolean; high: boolean; mid: boolean } {
  if (half * 2 >= size) {
    return { value: size / 2, low: false, high: false, mid: false }
  }
  let next = clamp(value, half, size - half)
  if (center && Math.abs(next - size / 2) <= SNAP_DISTANCE) {
    return { value: size / 2, low: false, high: false, mid: true }
  }
  if (next - half <= SNAP_DISTANCE) {
    next = half
  } else if (size - half - next <= SNAP_DISTANCE) {
    next = size - half
  }
  return { value: next, low: next === half, high: next === size - half, mid: false }
}

/**
 * Keeps something of the given half size fully inside the story, snapping it
 * flush to an edge when it comes within SNAP_DISTANCE. Anything bigger than
 * the story is centered on that axis.
 */
export function fitToFrame(
  x: number,
  y: number,
  halfWidth: number,
  halfHeight: number,
  center = false,
): { x: number; y: number; edges: FrameEdges } {
  const across = fitAxis(x, halfWidth, STORY_WIDTH, center)
  const down = fitAxis(y, halfHeight, STORY_HEIGHT, center)
  return {
    x: across.value,
    y: down.value,
    edges: {
      left: across.low,
      right: across.high,
      top: down.low,
      bottom: down.high,
      centerX: across.mid,
      centerY: down.mid,
    },
  }
}

export function fitSticker(
  ctx: CanvasRenderingContext2D,
  sticker: Sticker,
  center = false,
): { sticker: Sticker; edges: FrameEdges } {
  const extent = stickerExtent(ctx, sticker)
  const fitted = fitToFrame(sticker.x, sticker.y, extent.halfWidth, extent.halfHeight, center)
  return { sticker: { ...sticker, x: fitted.x, y: fitted.y }, edges: fitted.edges }
}

function roundedRect(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  width: number,
  height: number,
  radius: number,
) {
  const r = Math.min(radius, width / 2, height / 2)
  ctx.beginPath()
  ctx.moveTo(x + r, y)
  ctx.arcTo(x + width, y, x + width, y + height, r)
  ctx.arcTo(x + width, y + height, x, y + height, r)
  ctx.arcTo(x, y + height, x, y, r)
  ctx.arcTo(x, y, x + width, y, r)
  ctx.closePath()
}

export function cardLayout(card: Pick<StoryPostCard, 'photoWidth' | 'photoHeight' | 'scale' | 'x' | 'y' | 'group'>) {
  const aspect = clamp(card.photoWidth / Math.max(1, card.photoHeight), 0.8, 1.91)
  const width = CARD_WIDTH * card.scale
  const header = (card.group ? 120 : 104) * card.scale
  const photoHeight = width / aspect
  const height = header + photoHeight
  return {
    left: card.x - width / 2,
    top: card.y - height / 2,
    width,
    height,
    header,
    photoHeight,
    radius: 36 * card.scale,
  }
}

export function fitCard(card: StoryPostCard, center = false): { x: number; y: number; edges: FrameEdges } {
  const box = cardLayout(card)
  return fitToFrame(card.x, card.y, box.width / 2, box.height / 2, center)
}

export function hitCard(card: StoryPostCard | null | undefined, x: number, y: number): boolean {
  if (!card) {
    return false
  }
  const box = cardLayout(card)
  return x >= box.left && x <= box.left + box.width && y >= box.top && y <= box.top + box.height
}

export function cardBox(card: StoryPostCard): { x: number; y: number; w: number; h: number } {
  const box = cardLayout(card)
  const x = clamp(box.left / STORY_WIDTH, 0, 1)
  const y = clamp(box.top / STORY_HEIGHT, 0, 1)
  return {
    x: round(x, 4),
    y: round(y, 4),
    w: round(clamp(box.width / STORY_WIDTH, 0.05, 1 - x), 4),
    h: round(clamp(box.height / STORY_HEIGHT, 0.05, 1 - y), 4),
  }
}

function fitText(ctx: CanvasRenderingContext2D, text: string, room: number): string {
  if (ctx.measureText(text).width <= room) {
    return text
  }
  let cut = text
  while (cut.length > 1 && ctx.measureText(`${cut}…`).width > room) {
    cut = cut.slice(0, -1)
  }
  return `${cut.trimEnd()}…`
}

function wrapLines(ctx: CanvasRenderingContext2D, text: string, room: number, limit: number): string[] {
  const words = text.trim().split(/\s+/)
  const lines: string[] = []
  let line = ''
  for (const word of words) {
    const next = line ? `${line} ${word}` : word
    if (!line || ctx.measureText(next).width <= room) {
      line = next
    } else {
      lines.push(line)
      line = word
    }
  }
  if (line) {
    lines.push(line)
  }
  if (lines.length > limit) {
    const kept = lines.slice(0, limit)
    kept[limit - 1] = fitText(ctx, `${kept[limit - 1]} ${lines.slice(limit).join(' ')}`, room)
    return kept
  }
  return lines.map((value) => fitText(ctx, value, room))
}

/**
 * The poll card's layout before scaling, with the card's top left at 0, 0.
 */
export function pollLayout(ctx: CanvasRenderingContext2D, poll: Pick<StoryPollDraft, 'question' | 'options'>) {
  ctx.font = `800 ${POLL_QUESTION}px ${STICKER_FONTS.bold.family}`
  const lines = wrapLines(ctx, poll.question || 'Ask a question', POLL_WIDTH - POLL_PAD * 2, 2)
  const top = POLL_PAD + lines.length * POLL_QUESTION_LINE + 24
  const rows = poll.options.map((_, index) => ({ top: top + index * (POLL_ROW + POLL_GAP), height: POLL_ROW }))
  const height = top + poll.options.length * POLL_ROW + Math.max(0, poll.options.length - 1) * POLL_GAP + POLL_PAD
  return { width: POLL_WIDTH, height, lines, rows }
}

export function pollExtent(
  ctx: CanvasRenderingContext2D,
  poll: StoryPollDraft,
): { halfWidth: number; halfHeight: number } {
  const layout = pollLayout(ctx, poll)
  const angle = (poll.rotation * Math.PI) / 180
  const cos = Math.abs(Math.cos(angle))
  const sin = Math.abs(Math.sin(angle))
  const width = layout.width * poll.scale
  const height = layout.height * poll.scale
  return { halfWidth: (width * cos + height * sin) / 2, halfHeight: (width * sin + height * cos) / 2 }
}

export function fitPoll(
  ctx: CanvasRenderingContext2D,
  poll: StoryPollDraft,
  center = false,
): { poll: StoryPollDraft; edges: FrameEdges } {
  const extent = pollExtent(ctx, poll)
  const fitted = fitToFrame(poll.x, poll.y, extent.halfWidth, extent.halfHeight, center)
  return { poll: { ...poll, x: fitted.x, y: fitted.y }, edges: fitted.edges }
}

export function hitPoll(
  ctx: CanvasRenderingContext2D,
  poll: StoryPollDraft | null | undefined,
  x: number,
  y: number,
): boolean {
  if (!poll) {
    return false
  }
  const layout = pollLayout(ctx, poll)
  const angle = (-poll.rotation * Math.PI) / 180
  const dx = x - poll.x
  const dy = y - poll.y
  const localX = (dx * Math.cos(angle) - dy * Math.sin(angle)) / poll.scale
  const localY = (dx * Math.sin(angle) + dy * Math.cos(angle)) / poll.scale
  return Math.abs(localX) <= layout.width / 2 + 20 && Math.abs(localY) <= layout.height / 2 + 20
}

/**
 * The poll fields sent when publishing: the question, the options and the
 * card's center and unrotated size as fractions of the story.
 */
export function pollFields(poll: StoryPollDraft): Record<string, string | number | string[]> {
  const ctx = measuringContext()
  const layout = ctx ? pollLayout(ctx, poll) : { width: POLL_WIDTH, height: 520 }
  return {
    question: poll.question.trim(),
    options: poll.options.map((option) => option.trim()),
    x: round(clamp(poll.x / STORY_WIDTH, 0, 1), 4),
    y: round(clamp(poll.y / STORY_HEIGHT, 0, 1), 4),
    w: round(clamp((layout.width * poll.scale) / STORY_WIDTH, 0.05, 1), 4),
    h: round(clamp((layout.height * poll.scale) / STORY_HEIGHT, 0.02, 1), 4),
    rotation: normalizeAngle(poll.rotation),
  }
}

/**
 * What's wrong with a poll before it can be added, or null when it's fine.
 */
export function pollError(question: string, options: string[]): string | null {
  const ask = question.trim()
  const answers = options.map((option) => option.trim())
  if (!ask) {
    return 'Ask a question first.'
  }
  if (answers.filter(Boolean).length < MIN_POLL_OPTIONS) {
    return `Add at least ${MIN_POLL_OPTIONS} options.`
  }
  if (answers.some((option) => !option)) {
    return 'Fill in or remove the empty option.'
  }
  if (new Set(answers.map((option) => option.toLowerCase())).size !== answers.length) {
    return 'Each option needs to be different.'
  }
  if (![ask, ...answers].every((value) => TEXT_PATTERN.test(value))) {
    return 'Use letters A to Z, numbers, punctuation and emoji.'
  }
  return null
}

function drawPoll(ctx: CanvasRenderingContext2D, poll: StoryPollDraft, selected: boolean, scale: number) {
  const layout = pollLayout(ctx, poll)
  const left = -layout.width / 2
  const top = -layout.height / 2
  ctx.save()
  ctx.translate(poll.x, poll.y)
  ctx.rotate((poll.rotation * Math.PI) / 180)
  ctx.scale(poll.scale, poll.scale)

  ctx.save()
  ctx.shadowColor = 'rgba(0, 0, 0, 0.3)'
  ctx.shadowBlur = 50
  ctx.shadowOffsetY = 18
  roundedRect(ctx, left, top, layout.width, layout.height, 48)
  ctx.fillStyle = '#FFFFFF'
  ctx.fill()
  ctx.restore()

  ctx.fillStyle = '#111111'
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.font = `800 ${POLL_QUESTION}px ${STICKER_FONTS.bold.family}`
  layout.lines.forEach((line, index) => {
    ctx.fillText(line, 0, top + POLL_PAD + POLL_QUESTION_LINE * (index + 0.5))
  })

  ctx.font = `700 ${POLL_OPTION}px ${STICKER_FONTS.bold.family}`
  poll.options.forEach((option, index) => {
    const row = layout.rows[index]
    roundedRect(ctx, left + POLL_PAD, top + row.top, layout.width - POLL_PAD * 2, row.height, 26)
    ctx.fillStyle = '#F2F2F7'
    ctx.fill()
    ctx.fillStyle = '#111111'
    ctx.fillText(
      fitText(ctx, option || `Option ${index + 1}`, layout.width - POLL_PAD * 4),
      0,
      top + row.top + row.height / 2,
    )
  })

  if (selected) {
    const line = 1 / (poll.scale * scale)
    roundedRect(ctx, left - 14, top - 14, layout.width + 28, layout.height + 28, 62)
    ctx.lineWidth = line * 6
    ctx.strokeStyle = 'rgba(0, 0, 0, 0.55)'
    ctx.stroke()
    ctx.lineWidth = line * 3
    ctx.strokeStyle = '#FFFFFF'
    ctx.setLineDash([line * 10, line * 8])
    ctx.stroke()
    ctx.setLineDash([])
  }
  ctx.restore()
}

function drawGroupIcon(ctx: CanvasRenderingContext2D, x: number, y: number, size: number) {
  const unit = size / 24
  ctx.save()
  ctx.translate(x, y)
  ctx.scale(unit, unit)
  ctx.strokeStyle = '#6E6E73'
  ctx.lineWidth = 2
  ctx.lineCap = 'round'
  ctx.beginPath()
  ctx.arc(9, 8, 3.2, 0, Math.PI * 2)
  ctx.moveTo(3, 19)
  ctx.bezierCurveTo(3.6, 15.8, 6, 14, 9, 14)
  ctx.bezierCurveTo(12, 14, 14.4, 15.8, 15, 19)
  ctx.moveTo(19.5, 9)
  ctx.arc(17, 9, 2.5, 0, Math.PI * 2)
  ctx.moveTo(16, 14)
  ctx.bezierCurveTo(18.6, 14.2, 20.4, 15.8, 21, 18.5)
  ctx.stroke()
  ctx.restore()
}

function drawCard(ctx: CanvasRenderingContext2D, card: StoryPostCard, selected: boolean, scale: number) {
  const box = cardLayout(card)
  ctx.save()
  ctx.shadowColor = 'rgba(0, 0, 0, 0.35)'
  ctx.shadowBlur = 60 * card.scale
  ctx.shadowOffsetY = 24 * card.scale
  roundedRect(ctx, box.left, box.top, box.width, box.height, box.radius)
  ctx.fillStyle = '#FFFFFF'
  ctx.fill()
  ctx.restore()

  ctx.save()
  roundedRect(ctx, box.left, box.top, box.width, box.height, box.radius)
  ctx.clip()

  const avatarSize = 60 * card.scale
  const avatarX = box.left + 26 * card.scale
  const avatarY = box.top + (box.header - avatarSize) / 2
  ctx.save()
  ctx.beginPath()
  ctx.arc(avatarX + avatarSize / 2, avatarY + avatarSize / 2, avatarSize / 2, 0, Math.PI * 2)
  ctx.closePath()
  ctx.fillStyle = '#D2D2D7'
  ctx.fill()
  if (card.avatar) {
    ctx.clip()
    ctx.drawImage(card.avatar, avatarX, avatarY, avatarSize, avatarSize)
  }
  ctx.restore()

  ctx.fillStyle = '#111111'
  ctx.font = `600 ${Math.round(34 * card.scale)}px ${STICKER_FONTS.bold.family}`
  ctx.textAlign = 'left'
  ctx.textBaseline = 'middle'
  const nameX = avatarX + avatarSize + 20 * card.scale
  const room = box.left + box.width - 26 * card.scale - nameX
  const middle = box.top + box.header / 2
  ctx.fillText(fitText(ctx, card.username, room), nameX, card.group ? middle - 19 * card.scale : middle)

  if (card.group) {
    const iconSize = 26 * card.scale
    const lineY = middle + 21 * card.scale
    drawGroupIcon(ctx, nameX, lineY - iconSize / 2, iconSize)
    ctx.fillStyle = '#6E6E73'
    ctx.font = `500 ${Math.round(26 * card.scale)}px ${STICKER_FONTS.default.family}`
    const groupX = nameX + iconSize + 8 * card.scale
    ctx.fillText(fitText(ctx, card.group, room - iconSize - 8 * card.scale), groupX, lineY)
  }

  const photoTop = box.top + box.header
  const cover = Math.max(box.width / card.photoWidth, box.photoHeight / card.photoHeight)
  const drawWidth = card.photoWidth * cover
  const drawHeight = card.photoHeight * cover
  ctx.beginPath()
  ctx.rect(box.left, photoTop, box.width, box.photoHeight)
  ctx.clip()
  ctx.imageSmoothingEnabled = true
  ctx.imageSmoothingQuality = 'high'
  ctx.drawImage(
    card.photo,
    box.left + (box.width - drawWidth) / 2,
    photoTop + (box.photoHeight - drawHeight) / 2,
    drawWidth,
    drawHeight,
  )
  ctx.restore()

  if (selected) {
    const line = 1 / scale
    roundedRect(ctx, box.left - 14, box.top - 14, box.width + 28, box.height + 28, box.radius + 14)
    ctx.lineWidth = line * 6
    ctx.strokeStyle = 'rgba(0, 0, 0, 0.55)'
    ctx.stroke()
    ctx.lineWidth = line * 3
    ctx.strokeStyle = '#FFFFFF'
    ctx.setLineDash([line * 10, line * 8])
    ctx.stroke()
    ctx.setLineDash([])
  }
}

export function sampleBackdrop(source: CanvasImageSource): [string, string] {
  const canvas = document.createElement('canvas')
  canvas.width = 1
  canvas.height = 2
  const ctx = canvas.getContext('2d', { willReadFrequently: true })
  if (!ctx) {
    return ['#3C4A6B', '#1C1C1E']
  }
  ctx.imageSmoothingQuality = 'high'
  ctx.drawImage(source, 0, 0, 1, 2)
  const data = ctx.getImageData(0, 0, 1, 2).data
  const tone = (offset: number, shade: number) => {
    const channel = (value: number) =>
      Math.round(value * shade)
        .toString(16)
        .padStart(2, '0')
    return `#${channel(data[offset])}${channel(data[offset + 1])}${channel(data[offset + 2])}`.toUpperCase()
  }
  return [tone(0, 0.92), tone(4, 0.62)]
}

export function drawScene(
  ctx: CanvasRenderingContext2D,
  scene: StoryScene,
  options: { scale: number; selectedId?: string | null; guides?: FrameEdges | null } = { scale: 1 },
) {
  ctx.setTransform(options.scale, 0, 0, options.scale, 0, 0)
  ctx.clearRect(0, 0, STORY_WIDTH, STORY_HEIGHT)
  if (scene.backdrop) {
    const gradient = ctx.createLinearGradient(0, 0, STORY_WIDTH * 0.35, STORY_HEIGHT)
    gradient.addColorStop(0, scene.backdrop[0])
    gradient.addColorStop(1, scene.backdrop[1])
    ctx.fillStyle = gradient
  } else {
    ctx.fillStyle = scene.background
  }
  ctx.fillRect(0, 0, STORY_WIDTH, STORY_HEIGHT)

  if (scene.card) {
    drawCard(ctx, scene.card, options.selectedId === 'card', options.scale)
  }

  const photo = scene.photo
  if (photo) {
    const size = coverScale(photo) * photo.zoom
    const width = photo.width * size
    const height = photo.height * size
    ctx.imageSmoothingEnabled = true
    ctx.imageSmoothingQuality = 'high'
    ctx.drawImage(photo.source, photo.x - width / 2, photo.y - height / 2, width, height)
  }

  if (scene.poll) {
    drawPoll(ctx, scene.poll, options.selectedId === 'poll', options.scale)
  }

  for (const sticker of scene.stickers) {
    const box = measureSticker(ctx, sticker)
    ctx.save()
    ctx.translate(sticker.x, sticker.y)
    ctx.rotate((sticker.rotation * Math.PI) / 180)
    ctx.scale(sticker.scale, sticker.scale)

    if (sticker.background !== 'transparent') {
      ctx.fillStyle = sticker.background
      roundedRect(ctx, -box.width / 2, -box.height / 2, box.width, box.height, box.radius)
      ctx.fill()
    } else {
      ctx.shadowColor = 'rgba(0, 0, 0, 0.35)'
      ctx.shadowBlur = sticker.fontSize * 0.12
      ctx.shadowOffsetY = sticker.fontSize * 0.03
    }

    ctx.font = stickerFont(sticker)
    ctx.fillStyle = sticker.color
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    const textX = box.icon / 2
    if (box.icon) {
      const size = sticker.fontSize * 1.05
      drawLinkIcon(ctx, -box.width / 2 + box.padX, 0, size, sticker.color)
    }
    box.lines.forEach((line, index) => {
      ctx.fillText(line, textX, -box.height / 2 + box.padY + box.lineHeight * (index + 0.5))
    })
    ctx.shadowColor = 'transparent'

    if (sticker.id === options.selectedId) {
      const inset = 14 / sticker.scale
      const line = 1 / (sticker.scale * options.scale)
      roundedRect(
        ctx,
        -box.width / 2 - inset,
        -box.height / 2 - inset,
        box.width + inset * 2,
        box.height + inset * 2,
        box.radius + inset,
      )
      ctx.lineWidth = line * 6
      ctx.strokeStyle = 'rgba(0, 0, 0, 0.55)'
      ctx.stroke()
      ctx.lineWidth = line * 3
      ctx.strokeStyle = '#FFFFFF'
      ctx.setLineDash([line * 10, line * 8])
      ctx.stroke()
      ctx.setLineDash([])
    }

    ctx.restore()
  }

  const guides = options.guides
  if (guides && (guides.left || guides.right || guides.top || guides.bottom || guides.centerX || guides.centerY)) {
    const width = 3 / options.scale
    ctx.save()
    ctx.fillStyle = '#4DA3FF'
    ctx.shadowColor = 'rgba(77, 163, 255, 0.8)'
    ctx.shadowBlur = 8 / options.scale
    if (guides.centerX) {
      ctx.fillRect(STORY_WIDTH / 2 - width / 2, 0, width, STORY_HEIGHT)
    }
    if (guides.centerY) {
      ctx.fillRect(0, STORY_HEIGHT / 2 - width / 2, STORY_WIDTH, width)
    }
    if (guides.left) {
      ctx.fillRect(0, 0, width, STORY_HEIGHT)
    }
    if (guides.right) {
      ctx.fillRect(STORY_WIDTH - width, 0, width, STORY_HEIGHT)
    }
    if (guides.top) {
      ctx.fillRect(0, 0, STORY_WIDTH, width)
    }
    if (guides.bottom) {
      ctx.fillRect(0, STORY_HEIGHT - width, STORY_WIDTH, width)
    }
    ctx.restore()
  }
}

export function hitSticker(ctx: CanvasRenderingContext2D, stickers: Sticker[], x: number, y: number): Sticker | null {
  for (let index = stickers.length - 1; index >= 0; index -= 1) {
    const sticker = stickers[index]
    const box = measureSticker(ctx, sticker)
    const angle = (-sticker.rotation * Math.PI) / 180
    const dx = x - sticker.x
    const dy = y - sticker.y
    const localX = (dx * Math.cos(angle) - dy * Math.sin(angle)) / sticker.scale
    const localY = (dx * Math.sin(angle) + dy * Math.cos(angle)) / sticker.scale
    const slop = 24 / sticker.scale
    if (Math.abs(localX) <= box.width / 2 + slop && Math.abs(localY) <= box.height / 2 + slop) {
      return sticker
    }
  }
  return null
}

function round(value: number, places: number): number {
  const factor = 10 ** places
  return Math.round(value * factor) / factor
}

function normalizeAngle(value: number): number {
  const angle = ((((value + 180) % 360) + 360) % 360) - 180
  return Math.round(angle)
}

export function overlayFields(sticker: Sticker): Record<string, string | number> {
  const scale = round(clamp(sticker.scale, 0.1, 5), 2)
  const ctx = measuringContext()
  const box = ctx ? measureSticker(ctx, sticker) : null
  const size: Record<string, number> = box
    ? {
        width: round(clamp((box.width * sticker.scale) / STORY_WIDTH, 0, 2), 4),
        height: round(clamp((box.height * sticker.scale) / STORY_HEIGHT, 0, 2), 4),
      }
    : {}

  return {
    type: sticker.type,
    content: sticker.content,
    x: round(clamp(sticker.x / STORY_WIDTH, 0, 1), 4),
    y: round(clamp(sticker.y / STORY_HEIGHT, 0, 1), 4),
    absoluteX: Math.round(sticker.x),
    absoluteY: Math.round(sticker.y),
    scale,
    absoluteScale: scale,
    rotation: normalizeAngle(sticker.rotation),
    fontSize: Math.round(clamp(sticker.fontSize, 10, 180)),
    color: sticker.color,
    backgroundColor: sticker.background,
    fontFamily: sticker.font,
    ...size,
  }
}

const OVERLAY_FONTS: Record<string, StickerFont> = {
  default: 'default',
  bold: 'bold',
  serif: 'serif',
  mono: 'mono',
  rounded: 'default',
}

function asNumber(value: unknown, fallback: number): number {
  const number = Number(value)
  return Number.isFinite(number) ? number : fallback
}

/**
 * Where a published sticker sits on the story, in story pixels: its center,
 * its size after scaling (before rotation) and its rotation. Uses the size the
 * composer sent, or measures one for stories from older apps.
 */
export function overlayBox(overlay: StoryOverlay): {
  x: number
  y: number
  width: number
  height: number
  rotation: number
} {
  const x = asNumber(overlay.absoluteX, asNumber(overlay.x, 0.5) * STORY_WIDTH)
  const y = asNumber(overlay.absoluteY, asNumber(overlay.y, 0.5) * STORY_HEIGHT)
  const rotation = asNumber(overlay.rotation, 0)
  const width = asNumber(overlay.width, 0)
  const height = asNumber(overlay.height, 0)
  if (width > 0 && height > 0) {
    return { x, y, width: width * STORY_WIDTH, height: height * STORY_HEIGHT, rotation }
  }
  const scale = asNumber(overlay.absoluteScale ?? overlay.scale, 1)
  const type = (['text', 'mention', 'hashtag', 'url'] as const).find((value) => value === overlay.type) ?? 'text'
  const sticker: Sticker = {
    id: 'measure',
    type,
    content: overlay.content ?? '',
    x,
    y,
    scale,
    rotation,
    fontSize: asNumber(overlay.fontSize, type === 'text' ? 84 : 64),
    color: '#FFFFFF',
    background:
      type === 'text' && (!overlay.backgroundColor || overlay.backgroundColor === 'transparent')
        ? 'transparent'
        : '#FFFFFF',
    font: OVERLAY_FONTS[overlay.fontFamily ?? ''] ?? 'bold',
  }
  const ctx = measuringContext()
  const box = ctx
    ? measureSticker(ctx, sticker, false)
    : { width: sticker.fontSize * 4, height: sticker.fontSize * 1.8 }
  return { x, y, width: box.width * scale, height: box.height * scale, rotation }
}

export async function loadStoryPhoto(file: File): Promise<StoryPhoto> {
  const url = URL.createObjectURL(file)
  try {
    const image = new Image()
    image.decoding = 'async'
    image.src = url
    await image.decode()

    const width = image.naturalWidth
    const height = image.naturalHeight
    if (!width || !height) {
      throw new Error('This photo could not be opened.')
    }

    const shrink = Math.min(1, MAX_SOURCE_EDGE / Math.max(width, height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.max(1, Math.round(width * shrink))
    canvas.height = Math.max(1, Math.round(height * shrink))
    const ctx = canvas.getContext('2d')
    if (!ctx) {
      throw new Error('This photo could not be opened.')
    }
    ctx.imageSmoothingQuality = 'high'
    ctx.drawImage(image, 0, 0, canvas.width, canvas.height)

    return {
      source: canvas,
      width: canvas.width,
      height: canvas.height,
      x: STORY_WIDTH / 2,
      y: STORY_HEIGHT / 2,
      zoom: 1,
    }
  } catch {
    throw new Error('This photo could not be opened.')
  } finally {
    URL.revokeObjectURL(url)
  }
}

function toBlob(canvas: HTMLCanvasElement, quality: number): Promise<Blob | null> {
  return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality))
}

export async function renderStory(scene: StoryScene, maxBytes: number): Promise<Blob> {
  const canvas = document.createElement('canvas')
  canvas.width = STORY_WIDTH
  canvas.height = STORY_HEIGHT
  const ctx = canvas.getContext('2d')
  if (!ctx) {
    throw new Error('Your browser could not prepare this story.')
  }

  drawScene(ctx, scene, { scale: 1 })

  for (const quality of [0.92, 0.85, 0.75, 0.65]) {
    const blob = await toBlob(canvas, quality)
    if (blob && blob.size <= maxBytes) {
      return blob
    }
  }

  throw new Error('This story is too large to share. Try a simpler photo.')
}

export async function loadStickerFonts(): Promise<void> {
  if (!('fonts' in document)) {
    return
  }
  await Promise.all(
    Object.values(STICKER_FONTS).map((font) =>
      document.fonts.load(`${font.weight} 64px ${font.family}`).catch(() => []),
    ),
  )
}

export async function loadShareImage(
  url: string,
): Promise<{ source: CanvasImageSource; width: number; height: number }> {
  const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'image/*' } })
  if (!response.ok) {
    throw new Error('This photo could not be loaded.')
  }
  const blob = await response.blob()
  const objectUrl = URL.createObjectURL(blob)
  try {
    const image = new Image()
    image.decoding = 'async'
    image.src = objectUrl
    await image.decode()
    const shrink = Math.min(1, MAX_SOURCE_EDGE / Math.max(image.naturalWidth, image.naturalHeight))
    const canvas = document.createElement('canvas')
    canvas.width = Math.max(1, Math.round(image.naturalWidth * shrink))
    canvas.height = Math.max(1, Math.round(image.naturalHeight * shrink))
    const ctx = canvas.getContext('2d')
    if (!ctx) {
      throw new Error('This photo could not be loaded.')
    }
    ctx.imageSmoothingQuality = 'high'
    ctx.drawImage(image, 0, 0, canvas.width, canvas.height)
    return { source: canvas, width: canvas.width, height: canvas.height }
  } catch {
    throw new Error('This photo could not be loaded.')
  } finally {
    URL.revokeObjectURL(objectUrl)
  }
}
