import type { MediaAttachment } from '@/types/pixelfed'

export function isKlipyUrl(url?: string | null): boolean {
  if (!url) {
    return false
  }
  try {
    const parsed = new URL(url)
    const host = parsed.hostname.toLowerCase().replace(/\.$/, '')
    return parsed.protocol === 'https:' && !parsed.port && (host === 'klipy.com' || host.endsWith('.klipy.com'))
  } catch {
    return false
  }
}

export function isKlipy(media?: MediaAttachment | null): boolean {
  return !!media && (isKlipyUrl(media.url) || isKlipyUrl(media.preview_url))
}

export function klipyFallback(media?: MediaAttachment | null): string | null {
  const fallback = media?.remote_url
  return media && isKlipy(media) && isKlipyUrl(fallback) && fallback !== media.url ? (fallback ?? null) : null
}

export function fallBack(event: Event, fallback: string | null) {
  const img = event.currentTarget
  if (!(img instanceof HTMLImageElement) || !fallback || img.dataset.fallback !== undefined) {
    return
  }
  img.dataset.fallback = ''
  img.src = fallback
}
