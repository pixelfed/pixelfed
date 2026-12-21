import type { RouteLocationRaw } from 'vue-router'
import { appConfig } from '@/lib/config'
import type {
  Account,
  ProfileKitStyle,
  StarterKitCandidate,
  StarterKitConsentReason,
  StarterKitLayout,
  StarterKitPicker,
  StarterKitPickerKit,
  StarterKitPickerReason,
  StarterKitPreview,
} from '@/types/pixelfed'

export const KIT_NAME_LIMIT = 40
export const KIT_DESCRIPTION_LIMIT = 100
export const KIT_DEFAULT_MAX_ITEMS = 25
export const KIT_ESTABLISHED_DAYS = 7

export const KIT_PICKER_REASONS: Record<StarterKitPickerReason, string> = {
  nobody: "Doesn't allow starter kits",
  followers: 'Only their followers can add them',
  following: 'Only people they follow can add them',
  missing: "Their server doesn't support starter kits",
  unknown: "Can't check their settings from here",
  new_account: `You can make starter kits once your account is ${KIT_ESTABLISHED_DAYS} days old`,
  staff: 'Only staff can make starter kits here',
  full: 'All your starter kits are full',
}

export const KIT_LAYOUTS: { key: StarterKitLayout; label: string; hint: string }[] = [
  { key: 'list', label: 'List', hint: 'Everyone in rows with their bio' },
  { key: 'cards', label: 'Photo cards', hint: 'Each person with three recent photos' },
  { key: 'faces', label: 'Faces', hint: "Everyone's avatar up top" },
]

export const KIT_STYLES: { key: ProfileKitStyle; labelKey: string; hintKey: string }[] = [
  {
    key: 'faces',
    labelKey: 'webui.settings.kit_style_picker.faces',
    hintKey: 'webui.settings.kit_style_picker.faces_hint',
  },
  {
    key: 'covers',
    labelKey: 'webui.settings.kit_style_picker.covers',
    hintKey: 'webui.settings.kit_style_picker.covers_hint',
  },
  {
    key: 'rows',
    labelKey: 'webui.settings.kit_style_picker.rows',
    hintKey: 'webui.settings.kit_style_picker.rows_hint',
  },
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
      return KIT_PICKER_REASONS.missing
    case 'unknown':
      return KIT_PICKER_REASONS.unknown
    default:
      return consentText(candidate.reason)
  }
}

export function consentText(reason: StarterKitConsentReason | null | undefined): string {
  return reason && reason !== 'hidden' ? KIT_PICKER_REASONS[reason] : KIT_PICKER_REASONS.nobody
}

export type KitPickerRowState = 'add' | 'added' | 'waiting' | 'full' | 'no'

export interface KitPickerRowInfo {
  state: KitPickerRowState
  sub: string
}

export function kitPickerRow(
  kit: StarterKitPickerKit,
  picker: Pick<StarterKitPicker, 'consent' | 'max_items'>,
  domain: string | null,
): KitPickerRowInfo {
  const max = picker.max_items ?? KIT_DEFAULT_MAX_ITEMS
  const count = `${kit.item_count} of ${max} people`
  switch (kit.item?.state) {
    case 'accepted':
      return { state: 'added', sub: count }
    case 'pending':
      return { state: 'waiting', sub: domain ? `Waiting for ${domain} to confirm` : 'Waiting to confirm' }
    case 'revoked':
      return { state: 'no', sub: 'Removed themselves from this kit' }
    case 'rejected':
      return { state: 'no', sub: 'Their server said no' }
  }
  if (picker.consent) {
    return { state: 'no', sub: consentText(picker.consent) }
  }
  if (kit.item_count >= max) {
    return { state: 'full', sub: count }
  }
  return { state: 'add', sub: count }
}

export interface KitPickerSlot {
  id: string
  inside: boolean
}

const PICKER_RANK: Record<KitPickerRowState, number> = { add: 0, full: 1, no: 1, waiting: 2, added: 2 }

export function kitPickerOrder(
  kits: StarterKitPickerKit[],
  picker: Pick<StarterKitPicker, 'consent' | 'max_items'>,
): KitPickerSlot[] {
  return kits
    .map((kit, index) => ({ id: kit.id, rank: PICKER_RANK[kitPickerRow(kit, picker, null).state], index }))
    .toSorted((a, b) => a.rank - b.rank || a.index - b.index)
    .map((entry) => ({ id: entry.id, inside: entry.rank === 2 }))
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
