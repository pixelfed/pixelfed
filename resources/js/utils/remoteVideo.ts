import type { MediaAttachment, RemoteVideo, Status } from '@/types/pixelfed'

const MIN_ASPECT = 4 / 5
const MAX_ASPECT = 1.91
const MASONRY_MIN_ASPECT = 9 / 16
const MASONRY_MAX_ASPECT = 2

export function videoOf(status: Status | null | undefined): RemoteVideo | null {
  return status?.video ?? null
}

export function durationLabel(seconds: number | null | undefined): string | null {
  if (seconds === null || seconds === undefined || !Number.isFinite(seconds) || seconds <= 0) {
    return null
  }
  const total = Math.floor(seconds)
  const hours = Math.floor(total / 3600)
  const minutes = Math.floor((total % 3600) / 60)
  const rest = String(total % 60).padStart(2, '0')
  return hours > 0 ? `${hours}:${String(minutes).padStart(2, '0')}:${rest}` : `${minutes}:${rest}`
}

export function videoBadge(video: RemoteVideo | null | undefined): string | null {
  if (!video) {
    return null
  }
  return video.live ? 'LIVE' : durationLabel(video.duration)
}

export function videoAspect(video: RemoteVideo, variant: 'feed' | 'masonry' = 'feed'): number {
  const raw = Number.isFinite(video.aspect_ratio) && video.aspect_ratio > 0 ? video.aspect_ratio : 16 / 9
  const [min, max] = variant === 'masonry' ? [MASONRY_MIN_ASPECT, MASONRY_MAX_ASPECT] : [MIN_ASPECT, MAX_ASPECT]
  return Math.min(max, Math.max(min, raw))
}

export function viewsLabel(views: number): string {
  if (views >= 1_000_000) {
    return `${trim(views / 1_000_000)}M views`
  }
  if (views >= 1_000) {
    return `${trim(views / 1_000)}K views`
  }
  return views === 1 ? '1 view' : `${views} views`
}

function trim(value: number): string {
  return value >= 10 ? String(Math.round(value)) : value.toFixed(1).replace(/\.0$/, '')
}

export function channelLabel(video: RemoteVideo | null | undefined): string | null {
  const channel = video?.channel
  if (!channel) {
    return null
  }
  return channel.display_name?.trim() || channel.username || channel.acct || null
}

export function videoSubline(video: RemoteVideo | null | undefined): string | null {
  if (!video) {
    return null
  }
  const channel = channelLabel(video)
  return [channel ? `on ${channel}` : null, video.host].filter(Boolean).join(' · ') || null
}

export function posterMedia(status: Status, video: RemoteVideo): MediaAttachment | null {
  const thumbnail = video.thumbnail
  if (!thumbnail?.url) {
    return null
  }
  const width = thumbnail.width ?? 0
  const height = thumbnail.height ?? 0
  return {
    id: `video-${status.id}`,
    type: 'image',
    url: thumbnail.url,
    preview_url: thumbnail.url,
    description: video.title,
    meta: width > 0 && height > 0 ? { original: { width, height, aspect: width / height } } : undefined,
  }
}
