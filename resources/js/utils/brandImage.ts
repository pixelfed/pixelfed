import { MARK_PATH } from '@/lib/brand'

export const BRAND_ACCEPT = 'image/png,image/jpeg,image/webp,image/svg+xml'
export const BRAND_MAX_BYTES = 10 * 1024 * 1024

const LOGO_SIZE = 1024
const SAMPLE = 64

function luminance(r: number, g: number, b: number): number {
  const [x, y, z] = [r, g, b].map((value) => {
    const v = value / 255
    return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4
  })
  return 0.2126 * x + 0.7152 * y + 0.0722 * z
}

function hexLuminance(hex: string): number {
  return luminance(...([1, 3, 5].map((at) => parseInt(hex.slice(at, at + 2), 16)) as [number, number, number]))
}

function contrast(a: number, b: number): number {
  return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)
}

export function readsOn(tones: Record<string, number>, background: string): boolean {
  const behind = hexLuminance(background)
  const all = Object.entries(tones)
  const seen = all.filter(([tone]) => contrast(hexLuminance(tone), behind) >= 2)
  const total = (list: [string, number][]) => list.reduce((sum, [, count]) => sum + count, 0)
  return total(seen) >= total(all) * 0.75
}

function context(width: number, height: number): CanvasRenderingContext2D {
  const canvas = document.createElement('canvas')
  canvas.width = width
  canvas.height = height
  const ctx = canvas.getContext('2d', { willReadFrequently: true })
  if (!ctx) {
    throw new Error('This browser cannot edit images.')
  }
  return ctx
}

function size(image: HTMLImageElement): { width: number; height: number } {
  return { width: image.naturalWidth || LOGO_SIZE, height: image.naturalHeight || LOGO_SIZE }
}

function toFile(canvas: HTMLCanvasElement, name: string): Promise<File> {
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => {
      if (blob) {
        resolve(new File([blob], `${name}.png`, { type: 'image/png' }))
      } else {
        reject(new Error('That image could not be saved.'))
      }
    }, 'image/png')
  })
}

export function loadImage(url: string): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const image = new Image()
    image.onload = () => resolve(image)
    image.onerror = () => reject(new Error('That file could not be opened as an image.'))
    image.src = url
  })
}

export async function rasterize(file: File): Promise<File> {
  if (file.type !== 'image/svg+xml') {
    return file
  }
  const url = URL.createObjectURL(file)
  try {
    const image = await loadImage(url)
    const { width, height } = size(image)
    const scale = LOGO_SIZE / Math.max(width, height)
    const ctx = context(Math.round(width * scale), Math.round(height * scale))
    ctx.drawImage(image, 0, 0, ctx.canvas.width, ctx.canvas.height)
    return await toFile(ctx.canvas, 'image')
  } finally {
    URL.revokeObjectURL(url)
  }
}

function fit(ctx: CanvasRenderingContext2D, image: HTMLImageElement, zoom: number, background: string | null) {
  const edge = ctx.canvas.width
  const { width, height } = size(image)
  const scale = (edge / Math.max(width, height)) * zoom
  if (background) {
    ctx.fillStyle = background
    ctx.fillRect(0, 0, edge, edge)
  }
  ctx.imageSmoothingQuality = 'high'
  ctx.drawImage(image, (edge - width * scale) / 2, (edge - height * scale) / 2, width * scale, height * scale)
}

export function logoFile(image: HTMLImageElement, zoom: number, background: string | null): Promise<File> {
  const ctx = context(LOGO_SIZE, LOGO_SIZE)
  fit(ctx, image, zoom, background)
  return toFile(ctx.canvas, 'logo')
}

export function hasClearEdges(image: HTMLImageElement): boolean {
  const { width, height } = size(image)
  if (width !== height) {
    return true
  }
  const ctx = context(SAMPLE, SAMPLE)
  fit(ctx, image, 1, null)
  return ctx.getImageData(0, 0, 1, 1).data[3] < 128
}

export function visibleShare(image: HTMLImageElement, background: string): number {
  const ctx = context(SAMPLE, SAMPLE)
  fit(ctx, image, 1, null)
  const { data } = ctx.getImageData(0, 0, SAMPLE, SAMPLE)
  const behind = hexLuminance(background)
  let drawn = 0
  let seen = 0
  for (let at = 0; at < data.length; at += 4) {
    if (data[at + 3] < 128) {
      continue
    }
    drawn++
    const front = luminance(data[at], data[at + 1], data[at + 2])
    if (contrast(front, behind) >= 1.8) {
      seen++
    }
  }
  return drawn ? seen / drawn : 0
}

function drawMark(ctx: CanvasRenderingContext2D, mark: Path2D) {
  ctx.fill(mark, 'evenodd')
}

export async function drawIcon(style: 'tint' | 'letter', letter: string, fill: string, text: string): Promise<File> {
  const ctx = context(LOGO_SIZE, LOGO_SIZE)
  ctx.scale(LOGO_SIZE / 50, LOGO_SIZE / 50)
  ctx.fillStyle = fill
  if (style === 'tint') {
    drawMark(ctx, new Path2D(MARK_PATH))
  } else {
    ctx.beginPath()
    ctx.arc(25, 25, 25, 0, Math.PI * 2)
    ctx.fill()
    ctx.fillStyle = text
    ctx.font = `700 28px ${getComputedStyle(document.documentElement).getPropertyValue('--font-display') || 'sans-serif'}`
    ctx.textAlign = 'center'
    await document.fonts.ready
    ctx.fillText(letter, 25, 35)
  }
  return toFile(ctx.canvas, 'icon')
}
