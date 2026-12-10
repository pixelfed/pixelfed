import { reactive } from 'vue'
import type { MediaAttachment } from '@/types/pixelfed'
import { isVideo, knownAspect, needsFrame, posterUrl } from '@/utils/media'

const measured = reactive(new Map<string, number>())
const pending = new Set<string>()

export function measureMedia(item: MediaAttachment | undefined) {
  if (!item || knownAspect(item) !== null || measured.has(item.id) || pending.has(item.id)) {
    return
  }

  if (needsFrame(item)) {
    measureVideo(item)
    return
  }

  const src = isVideo(item) ? posterUrl(item) : item.url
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

function measureVideo(item: MediaAttachment) {
  pending.add(item.id)
  const probe = document.createElement('video')
  const done = () => {
    pending.delete(item.id)
    probe.onloadedmetadata = null
    probe.onerror = null
    probe.removeAttribute('src')
    probe.load()
  }
  probe.preload = 'metadata'
  probe.muted = true
  probe.onloadedmetadata = () => {
    if (probe.videoWidth > 0 && probe.videoHeight > 0) {
      measured.set(item.id, probe.videoWidth / probe.videoHeight)
    }
    done()
  }
  probe.onerror = done
  probe.src = item.url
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
