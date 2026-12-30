import { cropSrc, cropStyle } from '@/lib/focus'
import type { Collection, CollectionVisibility, Status } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'

export const COLLECTIBLE_TYPES = ['photo', 'photo:album', 'video', 'video:album', 'photo:video:album']

export const VISIBILITY_LABELS: Record<CollectionVisibility, string> = {
  public: 'Public',
  private: 'Followers',
  draft: 'Draft',
}

export function collectionCover(collection: Collection): string | null {
  return collection.thumbnail ? cropSrc(collection.thumbnail) || null : null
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
