import { i18n } from '@/i18n'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { Collection, CollectionVisibility, Status } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'

export const COLLECTIBLE_TYPES = ['photo', 'photo:album', 'video', 'video:album', 'photo:video:album']

const VISIBILITY_KEYS: Record<CollectionVisibility, string> = {
  public: 'webui.common.public',
  private: 'webui.common.followers',
  draft: 'webui.collections.visibility_draft',
}
export const VISIBILITY_LABELS = Object.defineProperties(
  {},
  Object.fromEntries(
    Object.entries(VISIBILITY_KEYS).map(([name, key]) => [name, { enumerable: true, get: () => i18n.global.t(key) }]),
  ),
) as Readonly<Record<CollectionVisibility, string>>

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
