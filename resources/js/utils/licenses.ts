import type { MediaAttachment, Status } from '@/types/pixelfed'
import { fullHandle, isLocalAccount } from '@/utils/activityIntents'
import type { IconName } from '@/utils/ionicons'
import { isKlipy } from '@/utils/klipy'

export type LicenseTerm = 'by' | 'nc' | 'nd' | 'sa' | 'free'

export interface LicenseInfo {
  id: number
  chip: string
  title: string
  name: string
  terms: LicenseTerm[]
  url: string | null
  open: boolean
}

type LicensedPost = Pick<Status, 'account' | 'media_attachments'> &
  Partial<Pick<Status, 'content' | 'content_text' | 'url' | 'uri'>> & { reblog?: LicensedPost | null }

const RESERVED = 1

const KNOWN: Record<number, Omit<LicenseInfo, 'id' | 'url' | 'open'>> = {
  5: { chip: 'PD', title: 'Public Domain', name: 'Public Domain Mark', terms: ['free'] },
  6: { chip: 'CC0', title: 'CC0 1.0', name: 'Public Domain Dedication', terms: ['free'] },
  11: { chip: 'CC BY', title: 'CC BY 4.0', name: 'Attribution', terms: ['by'] },
  12: { chip: 'CC BY-SA', title: 'CC BY-SA 4.0', name: 'Attribution-ShareAlike', terms: ['by', 'sa'] },
  13: { chip: 'CC BY-NC', title: 'CC BY-NC 4.0', name: 'Attribution-NonCommercial', terms: ['by', 'nc'] },
  14: {
    chip: 'CC BY-NC-SA',
    title: 'CC BY-NC-SA 4.0',
    name: 'Attribution-NonCommercial-ShareAlike',
    terms: ['by', 'nc', 'sa'],
  },
  15: { chip: 'CC BY-ND', title: 'CC BY-ND 4.0', name: 'Attribution-NoDerivatives', terms: ['by', 'nd'] },
  16: {
    chip: 'CC BY-NC-ND',
    title: 'CC BY-NC-ND 4.0',
    name: 'Attribution-NonCommercial-NoDerivatives',
    terms: ['by', 'nc', 'nd'],
  },
}

const TERM_ICONS: Record<LicenseTerm, IconName> = {
  by: 'person-outline',
  nc: 'ban-outline',
  nd: 'remove-circle-outline',
  sa: 'refresh-outline',
  free: 'lock-open-outline',
}

function openLicense(item: MediaAttachment): LicenseInfo | null {
  const license: unknown = item.license
  if (!license || typeof license !== 'object') {
    return null
  }
  const { id, url } = license as { id?: unknown; url?: unknown }
  const known = typeof id === 'number' ? KNOWN[id] : undefined
  if (!known || typeof id !== 'number') {
    return null
  }
  return { id, ...known, url: typeof url === 'string' && /^https?:\/\//.test(url) ? url : null, open: true }
}

export function openLicenseOf(item: MediaAttachment | undefined): LicenseInfo | null {
  return item && !isKlipy(item) ? openLicense(item) : null
}

export function licenseIdOf(items: MediaAttachment[]): number | null {
  const ids = new Set(items.map((item) => openLicense(item)?.id ?? RESERVED))
  return ids.size > 1 ? null : ([...ids][0] ?? RESERVED)
}

export function licenseOf(status: LicensedPost, item: MediaAttachment | undefined): LicenseInfo | null {
  if (!item || isKlipy(item)) {
    return null
  }
  const open = openLicense(item)
  if (open) {
    return open
  }
  const post = status.reblog ?? status
  return isLocalAccount(post.account)
    ? { id: RESERVED, chip: '©', title: 'All rights reserved', name: '', terms: [], url: null, open: false }
    : null
}

export function termIcon(term: LicenseTerm): IconName {
  return TERM_ICONS[term]
}

export function termLabel(term: LicenseTerm, who: string): string {
  switch (term) {
    case 'by':
      return `Credit ${who}`
    case 'nc':
      return 'No commercial use'
    case 'nd':
      return 'No changes'
    case 'sa':
      return 'Share changes alike'
    default:
      return 'No conditions'
  }
}

export function licenseSummary(info: LicenseInfo, who: string): string {
  if (!info.open) {
    return `Ask ${who} before you reuse, edit or share this photo.`
  }
  if (info.id === 5) {
    return 'Not protected by copyright. Use it however you like.'
  }
  if (info.id === 6) {
    return `${who} gave up their rights to this photo. Use it however you like.`
  }
  const commercial = info.terms.includes('nc') ? 'for non-commercial use' : 'even commercially'
  const action = info.terms.includes('nd') ? 'Free to share unchanged' : 'Free to share and adapt'
  const condition = info.terms.includes('sa')
    ? `if you credit ${who} and share changes under the same license`
    : `as long as you credit ${who}`
  return `${action}, ${commercial}, ${condition}.`
}

export function licenseHint(id: number): string {
  if (id === RESERVED) {
    return 'People need to ask you before they reuse this.'
  }
  if (id === 5) {
    return 'Not protected by copyright. Anyone can use it however they like.'
  }
  if (id === 6) {
    return 'You give up your rights. Anyone can use it however they like.'
  }
  const terms = KNOWN[id]?.terms
  if (!terms) {
    return ''
  }
  const action = terms.includes('nd') ? 'share it unchanged' : 'share and adapt it'
  const commercial = terms.includes('nc') ? ' for non-commercial use' : ', even commercially,'
  const alike = terms.includes('sa') ? ' and use the same license' : ''
  return `People can ${action}${commercial} if they credit you${alike}.`
}

function captionTitle(status: LicensedPost): string {
  const text =
    status.content_text ??
    (typeof DOMParser === 'undefined'
      ? ''
      : (new DOMParser().parseFromString(status.content ?? '', 'text/html').body.textContent ?? ''))
  const line = (
    text
      .split('\n')
      .map((part) => part.trim())
      .find(Boolean) ?? ''
  ).replace(/\.+$/, '')
  if (!line) {
    return 'Untitled'
  }
  return line.length > 60 ? `${line.slice(0, 59).trimEnd()}…` : line
}

export function creditLine(status: LicensedPost, item: MediaAttachment, info: LicenseInfo): string {
  const post = status.reblog ?? status
  const media = post.media_attachments ?? []
  const position = media.findIndex((entry) => entry.id === item.id)
  const part = media.length > 1 && position >= 0 ? ` (photo ${position + 1} of ${media.length})` : ''
  const author = post.account.display_name?.trim() || post.account.username
  const source = String(post.url || post.uri || '')
  return `“${captionTitle(post)}”${part} by ${author} (@${fullHandle(post.account)})${source ? `, ${source}` : ''}, ${info.title}`
}
