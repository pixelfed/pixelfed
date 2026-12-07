import type { RouteLocationRaw } from 'vue-router'
import { appConfig } from '@/lib/config'
import type {
  Account,
  ProfileKitStyle,
  StarterKitCandidate,
  StarterKitLayout,
  StarterKitPreview,
} from '@/types/pixelfed'

export const KIT_NAME_LIMIT = 40
export const KIT_DESCRIPTION_LIMIT = 100
export const KIT_DEFAULT_MAX_ITEMS = 25

export const KIT_LAYOUTS: { key: StarterKitLayout; label: string; hint: string }[] = [
  { key: 'list', label: 'List', hint: 'Everyone in rows with their bio' },
  { key: 'cards', label: 'Photo cards', hint: 'Each person with three recent photos' },
  { key: 'faces', label: 'Faces', hint: "Everyone's avatar up top" },
]

export const KIT_STYLES: { key: ProfileKitStyle; label: string; hint: string }[] = [
  { key: 'faces', label: 'Faces', hint: 'Cards with a stack of faces' },
  { key: 'covers', label: 'Photo covers', hint: 'Covers from recent photos' },
  { key: 'rows', label: 'Rows', hint: 'A compact list' },
]

export function kitRoute(kit: {
  id: string | null
  remote_url?: string | null
  url?: string | null
}): RouteLocationRaw | null {
  if (kit.id) {
    return { name: 'starterKit', params: { id: kit.id } }
  }
  const url = kit.remote_url ?? kit.url
  return appConfig.remoteKits && url ? { name: 'openStarterKit', query: { url } } : null
}

export function accountDomain(account: Pick<Account, 'acct'>): string | null {
  const at = account.acct.indexOf('@')
  return at > 0 ? account.acct.slice(at + 1) : null
}

export function displayName(account: Pick<Account, 'display_name' | 'username'>): string {
  return account.display_name?.trim() || account.username
}

export function cantAddReason(candidate: StarterKitCandidate): string | null {
  const state = candidate.item?.state
  if (state === 'revoked') {
    return 'Removed themselves from this kit'
  }
  if (state === 'rejected') {
    return 'Their server said no'
  }
  switch (candidate.decision) {
    case 'automatic':
    case 'manual':
      return null
    case 'missing':
      return "Their server doesn't support starter kits"
    case 'unknown':
      return "Can't check their settings from here"
    default:
      return "Doesn't allow starter kits"
  }
}

export function previewHidden(
  preview: StarterKitPreview | null | undefined,
  kitHidden: boolean,
  blur: boolean,
): boolean {
  return kitHidden || (blur && !!preview?.sensitive)
}

export function languageCode(value: string | null | undefined): string | null {
  const code = (value ?? '').toLowerCase().split(/[-_]/)[0]
  return /^[a-z]{2,3}$/.test(code) ? code : null
}

export function topicFrom(value: string): string {
  return value.replace(/^#+/, '').replace(/\s+/g, '')
}

export function validTopic(value: string): boolean {
  return value === '' || /^[\p{L}\p{N}_]+$/u.test(value)
}
