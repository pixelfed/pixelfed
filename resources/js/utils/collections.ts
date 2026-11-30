import type { Collection, CollectionVisibility, Status } from '@/types/pixelfed'

export const COLLECTIBLE_TYPES = ['photo', 'photo:album', 'video', 'video:album', 'photo:video:album']

export const VISIBILITY_LABELS: Record<CollectionVisibility, string> = {
  public: 'Public',
  private: 'Followers',
  draft: 'Draft',
}

export function collectionCover(collection: Collection): string | null {
  return collection.thumbnail?.preview_url || collection.thumbnail?.url || null
}

export function canCollect(status: Status, viewerId: string | null | undefined): boolean {
  if (!viewerId || status.reblog || !status.media_attachments?.length) {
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
