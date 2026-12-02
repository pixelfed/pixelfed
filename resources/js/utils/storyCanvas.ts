export const STORY_WIDTH = 1080
export const STORY_HEIGHT = 1920
export const MAX_STICKERS = 4
export const MAX_TEXT_LENGTH = 250
export const MAX_SOURCE_EDGE = 4096
export const MIN_STICKER_SCALE = 0.4
export const MAX_STICKER_SCALE = 3
export const MAX_PHOTO_ZOOM = 4

export type StickerType = 'text' | 'mention' | 'hashtag'
export type StickerFont = 'default' | 'bold' | 'serif' | 'mono'
export type StickerBackground = 'transparent' | '#FFFFFF' | '#000000'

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

export interface StoryScene {
  photo: StoryPhoto | null
  background: string
  stickers: Sticker[]
}

export interface StickerBox {
  lines: string[]
  width: number
  height: number
  lineHeight: number
  padY: number
  radius: number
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

export function measureSticker(ctx: CanvasRenderingContext2D, sticker: Sticker): StickerBox {
  ctx.font = stickerFont(sticker)
  const lines = sticker.content.split('\n')
  const widest = Math.max(...lines.map((line) => ctx.measureText(line).width), sticker.fontSize * 0.5)
  const boxed = sticker.background !== 'transparent'
  const padX = sticker.fontSize * (boxed ? 0.45 : 0.12)
  const padY = sticker.fontSize * (boxed ? 0.28 : 0.08)
  const lineHeight = sticker.fontSize * 1.22

  return {
    lines,
    width: widest + padX * 2,
    height: lines.length * lineHeight + padY * 2,
    lineHeight,
    padY,
    radius: sticker.fontSize * 0.36,
  }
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

export function drawScene(
  ctx: CanvasRenderingContext2D,
  scene: StoryScene,
  options: { scale: number; selectedId?: string | null } = { scale: 1 },
) {
  ctx.setTransform(options.scale, 0, 0, options.scale, 0, 0)
  ctx.clearRect(0, 0, STORY_WIDTH, STORY_HEIGHT)
  ctx.fillStyle = scene.background
  ctx.fillRect(0, 0, STORY_WIDTH, STORY_HEIGHT)

  const photo = scene.photo
  if (photo) {
    const size = coverScale(photo) * photo.zoom
    const width = photo.width * size
    const height = photo.height * size
    ctx.imageSmoothingEnabled = true
    ctx.imageSmoothingQuality = 'high'
    ctx.drawImage(photo.source, photo.x - width / 2, photo.y - height / 2, width, height)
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
    box.lines.forEach((line, index) => {
      ctx.fillText(line, 0, -box.height / 2 + box.padY + box.lineHeight * (index + 0.5))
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
    fontSize: Math.round(clamp(sticker.fontSize * sticker.scale, 10, 180)),
    color: sticker.color,
    backgroundColor: sticker.background,
    fontFamily: sticker.font,
  }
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
