import { mediaAspect } from '@/composables/useMediaAspect'
import type { MediaAttachment } from '@/types/pixelfed'

export const COMMENT_PHOTO_BOX = 240

const MIN_ASPECT = 0.8
const MAX_ASPECT = 1.91

export function commentPhotoAspect(item: MediaAttachment): number {
  return Math.min(MAX_ASPECT, Math.max(MIN_ASPECT, mediaAspect(item)))
}

export function commentPhotoWidth(item: MediaAttachment, box = COMMENT_PHOTO_BOX): number {
  const aspect = commentPhotoAspect(item)
  return aspect >= 1 ? box : Math.round(box * aspect)
}
