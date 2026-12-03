import { reactive } from 'vue'
import type { MediaAttachment } from '@/types/pixelfed'
import { isVideo, knownAspect } from '@/utils/media'

const measured = reactive(new Map<string, number>())
const pending = new Set<string>()

export function measureMedia(item: MediaAttachment | undefined) {
  if (!item || knownAspect(item) !== null || measured.has(item.id) || pending.has(item.id)) {
    return
  }

  const src = isVideo(item) ? item.preview_url : item.url
  if (!src) {
    return
  }

  pending.add(item.id)
  const probe = new Image()
  probe.onload = () => {
    pending.delete(item.id)
    if (probe.naturalWidth > 0 && probe.naturalHeight > 0) {
      measured.set(item.id, probe.naturalWidth / probe.naturalHeight)
    }
  }
  probe.onerror = () => {
    pending.delete(item.id)
  }
  probe.src = src
}

export function mediaAspect(item: MediaAttachment | undefined): number {
  if (!item) {
    return 1
  }
  return knownAspect(item) ?? measured.get(item.id) ?? 1
}

export function hasAspect(item: MediaAttachment | undefined): boolean {
  return !!item && (knownAspect(item) !== null || measured.has(item.id))
}
