const HEIC_TYPES = ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence']
const WORKING_MAX = 2048

export const PHOTO_ACCEPT = 'image/jpeg,image/png,image/webp,image/avif,image/gif,image/heic,image/heif,.heic,.heif'

export interface WorkingPhoto {
  file: File
  url: string
  width: number
  height: number
}

export function isHeic(file: File): boolean {
  return HEIC_TYPES.includes(file.type.toLowerCase()) || /\.(heic|heif)$/i.test(file.name)
}

interface Decoded {
  source: CanvasImageSource
  width: number
  height: number
  release: () => void
}

async function decodeNative(file: Blob): Promise<Decoded> {
  const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' })
  return { source: bitmap, width: bitmap.width, height: bitmap.height, release: () => bitmap.close() }
}

async function decodeHeic(file: Blob): Promise<Decoded> {
  const { default: factory } = await import('libheif-js/libheif-wasm/libheif-bundle.mjs')
  const lib = await factory()
  const images = new lib.HeifDecoder().decode(new Uint8Array(await file.arrayBuffer()))
  const image = images[0]
  if (!image) {
    throw new Error('empty')
  }
  const width = image.get_width()
  const height = image.get_height()
  const canvas = document.createElement('canvas')
  canvas.width = width
  canvas.height = height
  const context = canvas.getContext('2d')
  if (!context) {
    throw new Error('canvas')
  }
  const data = context.createImageData(width, height)
  await new Promise<void>((resolve, reject) =>
    image.display(data, (result) => (result ? resolve() : reject(new Error('display')))),
  )
  context.putImageData(data, 0, 0)
  images.forEach((item) => item.free?.())
  return {
    source: canvas,
    width,
    height,
    release: () => {
      canvas.width = 0
      canvas.height = 0
    },
  }
}

async function decode(file: File): Promise<Decoded> {
  try {
    return await decodeNative(file)
  } catch {
    if (!isHeic(file)) {
      throw new Error('This photo could not be opened. Try a JPEG or PNG.')
    }
  }
  try {
    return await decodeHeic(file)
  } catch {
    throw new Error('This HEIC photo could not be opened. Try saving it as a JPEG first.')
  }
}

function hasTransparency(context: CanvasRenderingContext2D, width: number, height: number): boolean {
  const pixels = context.getImageData(0, 0, width, height).data
  for (let index = 3; index < pixels.length; index += 4) {
    if (pixels[index] < 255) {
      return true
    }
  }
  return false
}

function toBlob(canvas: HTMLCanvasElement, type: string, quality?: number): Promise<Blob> {
  return new Promise((resolve, reject) =>
    canvas.toBlob(
      (blob) => (blob ? resolve(blob) : reject(new Error('This photo could not be prepared.'))),
      type,
      quality,
    ),
  )
}

export async function workingPhoto(file: File): Promise<WorkingPhoto> {
  const decoded = await decode(file)
  try {
    const scale = Math.min(1, WORKING_MAX / Math.max(decoded.width, decoded.height))
    const width = Math.max(1, Math.round(decoded.width * scale))
    const height = Math.max(1, Math.round(decoded.height * scale))
    const canvas = document.createElement('canvas')
    canvas.width = width
    canvas.height = height
    const context = canvas.getContext('2d', { willReadFrequently: true })
    if (!context) {
      throw new Error('This photo could not be prepared.')
    }
    context.imageSmoothingEnabled = true
    context.imageSmoothingQuality = 'high'
    context.drawImage(decoded.source, 0, 0, width, height)
    const png = file.type !== 'image/jpeg' && hasTransparency(context, width, height)
    const blob = await toBlob(canvas, png ? 'image/png' : 'image/jpeg', 0.92)
    const base = file.name.replace(/\.[^.]+$/, '') || 'photo'
    const ready = new File([blob], `${base}.${png ? 'png' : 'jpg'}`, { type: blob.type, lastModified: Date.now() })
    return { file: ready, url: URL.createObjectURL(ready), width, height }
  } finally {
    decoded.release()
  }
}
