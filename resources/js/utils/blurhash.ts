import { decode, isBlurhashValid } from 'blurhash'

const SIZE = 32
const cache = new Map<string, string | null>()

export function blurhashUrl(hash: string | null | undefined, aspect = 1): string | null {
  if (!hash) {
    return null
  }

  const ratio = Number.isFinite(aspect) && aspect > 0 ? aspect : 1
  const width = ratio >= 1 ? SIZE : Math.max(4, Math.round(SIZE * ratio))
  const height = ratio >= 1 ? Math.max(4, Math.round(SIZE / ratio)) : SIZE
  const key = `${hash}:${width}x${height}`
  const cached = cache.get(key)
  if (cached !== undefined) {
    return cached
  }

  let url: string | null = null
  try {
    if (isBlurhashValid(hash).result) {
      const canvas = document.createElement('canvas')
      canvas.width = width
      canvas.height = height
      const context = canvas.getContext('2d')
      if (context) {
        const image = context.createImageData(width, height)
        image.data.set(decode(hash, width, height))
        context.putImageData(image, 0, 0)
        url = canvas.toDataURL()
      }
    }
  } catch {
    url = null
  }

  if (cache.size > 300) {
    cache.clear()
  }
  cache.set(key, url)
  return url
}
