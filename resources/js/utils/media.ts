import type { MediaAttachment } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'

const MIN_ASPECT = 4 / 5
const MAX_ASPECT = 1.91
const SHAPE_MIN_ASPECT = 1 / 4
const SHAPE_MAX_ASPECT = 3
const MASONRY_MIN_ASPECT = 9 / 16
const MASONRY_MAX_ASPECT = 2

export type MediaFit = 'crop' | 'fit' | 'shape'

export function knownAspect(media?: MediaAttachment): number | null {
  const original = media?.meta?.original
  const aspect = original?.aspect

  if (aspect && Number.isFinite(aspect) && aspect > 0) {
    return aspect
  }

  if (original?.width && original?.height && original.width > 0 && original.height > 0) {
    return original.width / original.height
  }

  return null
}

export function aspectFor(media?: MediaAttachment): number {
  return knownAspect(media) ?? 1
}

function clamp(value: number, min: number, max: number): number {
  return Math.min(max, Math.max(min, value))
}

export function feedAspect(media?: MediaAttachment): number {
  return clamp(aspectFor(media), MIN_ASPECT, MAX_ASPECT)
}

export function masonryAspect(media?: MediaAttachment): number {
  return clamp(aspectFor(media), MASONRY_MIN_ASPECT, MASONRY_MAX_ASPECT)
}

export function frameAspect(aspects: number[], fit: MediaFit): number {
  if (aspects.length === 0) {
    return 1
  }

  if (fit === 'shape') {
    return clamp(Math.min(...aspects), SHAPE_MIN_ASPECT, SHAPE_MAX_ASPECT)
  }

  return clamp(aspects[0] ?? 1, MIN_ASPECT, MAX_ASPECT)
}

export function markLoaded(event: Event) {
  const target = event.currentTarget

  if (target instanceof HTMLElement) {
    target.dataset.loaded = ''
  }
}

export function isVideo(media?: MediaAttachment | null): boolean {
  return media?.type === 'video' || media?.type === 'gifv'
}

export function isGif(media?: MediaAttachment | null): boolean {
  return media?.type === 'gifv' && !!media.url
}

export function isMixed(media?: MediaAttachment[] | null): boolean {
  const items = media ?? []
  const videos = items.filter((item) => isVideo(item) && !isGif(item)).length
  return videos > 0 && videos < items.length
}

export function videoRule(limit: number): string {
  return limit === 1 ? 'one can be a video' : `up to ${limit} can be videos`
}

export function postIcon(media: MediaAttachment[] | null | undefined, video: boolean): IconName {
  if (isMixed(media)) {
    return 'albums-play'
  }
  return video ? 'play' : 'albums-outline'
}

const MISSING_POSTER = /\/no-preview\.png(?:[?#].*)?$/
const VIDEO_FILE = /\.(?:mp4|m4v|mov|webm|ogv|m3u8)(?:[?#].*)?$/i

export function posterUrl(media?: MediaAttachment | null): string | undefined {
  const preview = media?.preview_url
  if (!preview || MISSING_POSTER.test(preview) || VIDEO_FILE.test(preview)) {
    return undefined
  }
  if (isVideo(media) && (preview === media?.url || preview === media?.remote_url)) {
    return undefined
  }
  return preview
}

export function needsFrame(media?: MediaAttachment | null): boolean {
  return isVideo(media) && !isGif(media) && !posterUrl(media) && !!media?.url
}

export function frameSrc(url: string): string {
  return url.includes('#') ? url : `${url}#t=0.1`
}

export function videoSrc(media: MediaAttachment): string {
  return needsFrame(media) ? frameSrc(media.url) : media.url
}
