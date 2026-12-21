import type { RouteLocationRaw } from 'vue-router'
import { appConfig } from '@/lib/config'
import type { Place, Status } from '@/types/pixelfed'

export const EDITABLE_TYPES = ['photo', 'photo:album', 'photo:video:album', 'reply', 'text', 'video', 'video:album']

export const EDITABLE_VISIBILITIES = ['public', 'unlisted', 'private']

export const SPOILER_LIMIT = 140

export const ARCHIVABLE_VISIBILITIES = ['public', 'unlisted', 'private']

export function isArchived(status: Pick<Status, 'visibility'>): boolean {
  return status.visibility === 'archived'
}

export function canArchive(status: Status, viewerId: string | null | undefined): boolean {
  return (
    !!viewerId &&
    !status.reblog &&
    !status.circle &&
    !status.in_reply_to_id &&
    status.local !== false &&
    status.account.id === viewerId &&
    !!status.visibility &&
    ARCHIVABLE_VISIBILITIES.includes(status.visibility)
  )
}

export function canEdit(status: Status, viewerId: string | null | undefined): boolean {
  if (!viewerId || status.reblog || status.account.id !== viewerId || status.local === false) {
    return false
  }
  if (status.visibility && !EDITABLE_VISIBILITIES.includes(status.visibility)) {
    return false
  }
  return !status.pf_type || EDITABLE_TYPES.includes(status.pf_type)
}

export function decodeEntities(value: string | null | undefined): string {
  if (!value) {
    return ''
  }
  if (!value.includes('&')) {
    return value
  }
  const area = document.createElement('textarea')
  area.innerHTML = value
  return area.value
}

export function plainText(status: Pick<Status, 'content' | 'content_text'>): string {
  if (status.content_text) {
    return status.content_text
  }
  if (!status.content) {
    return ''
  }
  return new DOMParser().parseFromString(status.content, 'text/html').body.textContent?.trim() ?? ''
}

export function contentWarning(
  status: Pick<Status, 'sensitive' | 'spoiler_text' | 'media_attachments'>,
): string | null {
  const text = status.spoiler_text?.trim() ?? ''
  if (text) {
    return text
  }
  return status.sensitive && !status.media_attachments?.length ? 'Sensitive content' : null
}

export const MAX_EDITS = 10

export function placeRoute(place: Place | null | undefined): RouteLocationRaw | null {
  if (!place?.id || !place.slug || appConfig.guest) {
    return null
  }
  return { name: 'place', params: { id: String(place.id), slug: place.slug } }
}
