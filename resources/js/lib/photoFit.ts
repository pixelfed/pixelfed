import { withExif } from '@/lib/exif'
import { loadImage } from '@/lib/photoRender'
import { formatBytes } from '@/lib/videoTools'

export interface FitRules {
  maxBytes: number
  allowedTypes: string[]
}

export interface FitOptions {
  exif?: Uint8Array | null
  signal?: AbortSignal
  onProgress?: (fraction: number) => void
}

export interface FittedPhoto {
  file: File
  width: number
  height: number
  from: number
  to: number
  fullSize: boolean
}

export class PhotoFitError extends Error {}

const LOSSY_QUALITY = [0.92, 0.86, 0.8]
const SEARCH_QUALITY = 0.86
const MAX_SIDE = 16384
const MIN_SIDE = 320
const MAX_STEPS = 12
const CLOSE_ENOUGH = 0.01
const EXPECTED_STEPS = 6

export function needsFit(file: File, maxBytes: number): boolean {
  return file.type.startsWith('image/') && file.size > maxBytes
}

export function canFit(file: File, allowedTypes: string[]): boolean {
  return file.type !== 'image/gif' && outputType(file, allowedTypes) !== null
}

export function tooLargeMessage(file: File, maxBytes: number): string {
  if (file.type === 'image/gif') {
    return `This GIF is ${formatBytes(file.size)} and the limit is ${formatBytes(maxBytes)}. Animated GIFs can’t be shrunk here, so pick a smaller one.`
  }
  return `This photo is ${formatBytes(file.size)} and the limit is ${formatBytes(maxBytes)}.`
}

export function fittedNotice(fitted: FittedPhoto, maxBytes: number): string {
  const result = fitted.fullSize ? `${formatBytes(fitted.to)} at full size` : `${fitted.width}×${fitted.height}`
  return `Your photo was ${formatBytes(fitted.from)}, so it was optimized to ${result} to fit the ${formatBytes(maxBytes)} limit.`
}

function outputType(file: File, allowed: string[]): string | null {
  if (allowed.includes('image/jpeg')) {
    return 'image/jpeg'
  }
  if (['image/png', 'image/webp'].includes(file.type) && allowed.includes(file.type)) {
    return file.type
  }
  return null
}

function renamed(name: string, type: string): string {
  const base = name.replace(/\.[^./]+$/, '') || 'photo'
  return `${base}.${type === 'image/jpeg' ? 'jpg' : type.split('/')[1]}`
}

function prepare(canvas: HTMLCanvasElement, width: number, height: number): CanvasRenderingContext2D | null {
  canvas.width = width
  canvas.height = height
  const ctx = canvas.getContext('2d')
  if (!ctx) {
    return null
  }
  ctx.fillStyle = '#000'
  ctx.fillRect(width - 1, height - 1, 1, 1)
  const ok = ctx.getImageData(width - 1, height - 1, 1, 1).data[3] === 255
  ctx.clearRect(0, 0, width, height)
  return ok ? ctx : null
}

function toBlob(canvas: HTMLCanvasElement, type: string, quality: number): Promise<Blob | null> {
  return new Promise((resolve) => canvas.toBlob(resolve, type, quality))
}

export async function fitPhoto(file: File, rules: FitRules, options: FitOptions = {}): Promise<FittedPhoto> {
  const type = outputType(file, rules.allowedTypes)
  if (!type || file.type === 'image/gif') {
    throw new PhotoFitError(tooLargeMessage(file, rules.maxBytes))
  }

  const url = URL.createObjectURL(file)
  const canvas = document.createElement('canvas')
  let steps = 0

  const stop = () => {
    if (options.signal?.aborted) {
      throw new DOMException('Aborted', 'AbortError')
    }
  }

  try {
    const image = await loadImage(url)
    const natural = { width: image.naturalWidth, height: image.naturalHeight }
    const longest = Math.max(natural.width, natural.height)
    const qualities = type === 'image/png' ? [1] : LOSSY_QUALITY
    const searchQuality = type === 'image/png' ? 1 : SEARCH_QUALITY
    const sized = (scale: number) => ({
      width: Math.max(1, Math.round(natural.width * scale)),
      height: Math.max(1, Math.round(natural.height * scale)),
    })

    let top = Math.min(1, MAX_SIDE / longest)
    for (let tries = 0; tries < 24; tries++) {
      const { width, height } = sized(top)
      if (prepare(canvas, width, height)) {
        break
      }
      top *= 0.9
    }

    const encode = async (scale: number, quality: number) => {
      stop()
      const { width, height } = sized(scale)
      const ctx = prepare(canvas, width, height)
      if (!ctx) {
        return null
      }
      if (type === 'image/jpeg') {
        ctx.fillStyle = '#fff'
        ctx.fillRect(0, 0, width, height)
      }
      ctx.imageSmoothingEnabled = true
      ctx.imageSmoothingQuality = 'high'
      ctx.drawImage(image, 0, 0, width, height)
      let blob = await toBlob(canvas, type, quality)
      stop()
      if (!blob || blob.type !== type) {
        return null
      }
      if (type === 'image/jpeg' && options.exif) {
        blob = await withExif(blob, options.exif)
      }
      steps++
      options.onProgress?.(Math.min(0.95, steps / EXPECTED_STEPS))
      return { blob, width, height, fits: blob.size <= rules.maxBytes }
    }

    const done = (result: { blob: Blob; width: number; height: number }): FittedPhoto => ({
      file: new File([result.blob], renamed(file.name, type), { type, lastModified: Date.now() }),
      width: result.width,
      height: result.height,
      from: file.size,
      to: result.blob.size,
      fullSize: result.width === natural.width && result.height === natural.height,
    })

    let atSearch: number | null = null
    for (const quality of qualities) {
      const result = await encode(top, quality)
      if (!result) {
        throw new PhotoFitError('This photo is too large for this browser to optimize.')
      }
      if (result.fits) {
        return done(result)
      }
      if (quality === searchQuality) {
        atSearch = result.blob.size
      }
    }

    let best: { blob: Blob; width: number; height: number } | null = null
    let low = 0
    let high = top
    let scale = top * Math.sqrt(rules.maxBytes / (atSearch ?? rules.maxBytes * 2)) * 0.97

    for (let step = 0; step < MAX_STEPS; step++) {
      if (longest * scale < MIN_SIDE) {
        break
      }
      const result = await encode(scale, searchQuality)
      if (!result) {
        high = scale
      } else if (result.fits) {
        best = result
        low = scale
      } else {
        high = scale
      }
      if (best && (high - low) / top < CLOSE_ENOUGH) {
        break
      }
      const guess = result
        ? scale * Math.sqrt(rules.maxBytes / result.blob.size) * (result.fits ? 0.995 : 0.98)
        : scale * 0.9
      const margin = (high - low) * 0.1
      scale = guess > low + margin && guess < high - margin ? guess : (low + high) / 2
    }

    if (!best) {
      throw new PhotoFitError(`${tooLargeMessage(file, rules.maxBytes)} It couldn’t be optimized to fit.`)
    }
    return done(best)
  } finally {
    canvas.width = 0
    canvas.height = 0
    URL.revokeObjectURL(url)
  }
}
