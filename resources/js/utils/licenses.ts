import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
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

interface KnownLicense {
  chip: string
  title: string
  titleKey?: string
  nameKey: string
  terms: LicenseTerm[]
}
const KNOWN: Record<number, KnownLicense> = {
  5: {
    chip: 'PD',
    title: '',
    titleKey: 'webui.license.kinds.public_domain',
    nameKey: 'webui.license.names.public_domain_mark',
    terms: ['free'],
  },
  6: { chip: 'CC0', title: 'CC0 1.0', nameKey: 'webui.license.names.public_domain_dedication', terms: ['free'] },
  11: { chip: 'CC BY', title: 'CC BY 4.0', nameKey: 'webui.license.names.attribution', terms: ['by'] },
  12: {
    chip: 'CC BY-SA',
    title: 'CC BY-SA 4.0',
    nameKey: 'webui.license.names.attribution_share_alike',
    terms: ['by', 'sa'],
  },
  13: {
    chip: 'CC BY-NC',
    title: 'CC BY-NC 4.0',
    nameKey: 'webui.license.names.attribution_non_commercial',
    terms: ['by', 'nc'],
  },
  14: {
    chip: 'CC BY-NC-SA',
    title: 'CC BY-NC-SA 4.0',
    nameKey: 'webui.license.names.attribution_non_commercial_share_alike',
    terms: ['by', 'nc', 'sa'],
  },
  15: {
    chip: 'CC BY-ND',
    title: 'CC BY-ND 4.0',
    nameKey: 'webui.license.names.attribution_no_derivatives',
    terms: ['by', 'nd'],
  },
  16: {
    chip: 'CC BY-NC-ND',
    title: 'CC BY-NC-ND 4.0',
    nameKey: 'webui.license.names.attribution_non_commercial_no_derivatives',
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

function openLicense(item: MediaAttachment, t: Translate): LicenseInfo | null {
  const license: unknown = item.license
  if (!license || typeof license !== 'object') {
    return null
  }
  const { id, url } = license as { id?: unknown; url?: unknown }
  const known = typeof id === 'number' ? KNOWN[id] : undefined
  if (!known || typeof id !== 'number') {
    return null
  }
  return {
    id,
    chip: known.chip,
    title: known.titleKey ? t(known.titleKey) : known.title,
    name: t(known.nameKey),
    terms: known.terms,
    url: typeof url === 'string' && /^https?:\/\//.test(url) ? url : null,
    open: true,
  }
}

export function openLicenseOf(item: MediaAttachment | undefined, t: Translate = i18n.global.t): LicenseInfo | null {
  return item && !isKlipy(item) ? openLicense(item, t) : null
}

export function licenseOf(
  status: LicensedPost,
  item: MediaAttachment | undefined,
  t: Translate = i18n.global.t,
): LicenseInfo | null {
  if (!item || isKlipy(item)) {
    return null
  }
  const open = openLicense(item, t)
  if (open) {
    return open
  }
  const post = status.reblog ?? status
  return isLocalAccount(post.account)
    ? {
        id: RESERVED,
        chip: '©',
        title: t('webui.license.all_rights_reserved'),
        name: '',
        terms: [],
        url: null,
        open: false,
      }
    : null
}

export function termIcon(term: LicenseTerm): IconName {
  return TERM_ICONS[term]
}

export function termLabel(term: LicenseTerm, who: string, t: Translate = i18n.global.t): string {
  switch (term) {
    case 'by':
      return t('webui.license.terms.by', { who })
    case 'nc':
      return t('webui.license.terms.nc')
    case 'nd':
      return t('webui.license.terms.nd')
    case 'sa':
      return t('webui.license.terms.sa')
    default:
      return t('webui.license.terms.free')
  }
}
export function licenseSummary(info: LicenseInfo, who: string, t: Translate = i18n.global.t): string {
  if (!info.open) {
    return t('webui.license.summary.reserved', { who })
  }
  if (info.id === 5) {
    return t('webui.license.summary.public_domain')
  }
  if (info.id === 6) {
    return t('webui.license.summary.dedication', { who })
  }
  const action = info.terms.includes('nd') ? 'share_unchanged' : 'share_adapt'
  const commercial = info.terms.includes('nc') ? 'non_commercial' : 'commercial'
  const condition = info.terms.includes('sa') ? 'share_alike' : 'credit'
  return t(`webui.license.summary.${action}_${commercial}_${condition}`, { who })
}
function captionTitle(status: LicensedPost, t: Translate): string {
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
    return t('webui.common.untitled')
  }
  return line.length > 60 ? `${line.slice(0, 59).trimEnd()}…` : line
}

export function creditLine(
  status: LicensedPost,
  item: MediaAttachment,
  info: LicenseInfo,
  t: Translate = i18n.global.t,
): string {
  const post = status.reblog ?? status
  const media = post.media_attachments ?? []
  const position = media.findIndex((entry) => entry.id === item.id)
  const author = post.account.display_name?.trim() || post.account.username
  const source = String(post.url || post.uri || '')
  const params = {
    title: captionTitle(post, t),
    position: position + 1,
    total: media.length,
    author,
    handle: fullHandle(post.account),
    source,
    license: info.title,
  }
  const numbered = media.length > 1 && position >= 0
  const variant = numbered ? (source ? 'full' : 'no_source') : source ? 'no_position' : 'plain'
  return t(`webui.license.credit_line.${variant}`, params)
}
