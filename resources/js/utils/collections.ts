import { cropSrc, cropStyle } from '@/lib/focus'
import type { Collection, CollectionThumbnail, CollectionVisibility, Status } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'
import { needsFrame } from '@/utils/media'

export const COLLECTIBLE_TYPES = ['photo', 'photo:album', 'video', 'video:album', 'photo:video:album']

export const VISIBILITY_LABELS: Record<CollectionVisibility, string> = {
  public: 'Public',
  private: 'Followers',
  draft: 'Draft',
}

/**
 * A video cover with no poster image (preview_url is the no-preview
 * placeholder, or the video file itself) cannot be shown with an <img>.
 * Return the video URL so callers can render a frame from it instead,
 * the same way post grids handle poster-less videos.
 */
export function collectionCoverVideo(thumb: CollectionThumbnail | null | undefined): string | null {
  if (!thumb?.url || !thumb.type) {
    return null
  }
  const media = {
    id: thumb.status_id,
    type: thumb.type,
    url: thumb.url,
    preview_url: thumb.preview_url ?? undefined,
  }
  return needsFrame(media) ? thumb.url : null
}

export function collectionCover(collection: Collection): string | null {
  if (!collection.thumbnail || collectionCoverVideo(collection.thumbnail)) {
    return null
  }
  return cropSrc(collection.thumbnail) || null
}

export function collectionCoverStyle(collection: Collection): { objectPosition: string } | undefined {
  return cropStyle(collection.thumbnail)
}

export function collectionHidden(collection: Collection, blurSensitive = true): boolean {
  return collection.sensitive || (blurSensitive && !!collection.thumbnail?.sensitive)
}

export function collectionVeil(collection: Collection, aspect = 1): string | null {
  return blurhashUrl(collection.thumbnail?.blurhash, aspect)
}

export function canCollect(status: Status, viewerId: string | null | undefined): boolean {
  if (!viewerId || status.reblog || status.circle || !status.media_attachments?.length) {
    return false
  }
  if (status.pf_type && !COLLECTIBLE_TYPES.includes(status.pf_type)) {
    return false
  }
  if (status.account.id === viewerId) {
    return status.visibility === 'public' || status.visibility === 'unlisted'
  }
  return status.visibility === 'public'
}
