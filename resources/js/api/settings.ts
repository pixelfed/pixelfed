import { deleteJson, getJson, http, postJson, putJson } from '@/lib/http'
import { getPaginated, type Paginated } from '@/lib/pagination'
import type { Account, ProfileDisplay, ProfileLayout } from '@/types/pixelfed'
import type {
  AccessibilitySettings,
  AccountLogEntry,
  AccountSettings,
  AliasSettings,
  CameraStyle,
  ChildPermissions,
  EmailSettings,
  ExportType,
  FeaturedCollection,
  LicenseView,
  LinksInput,
  LinksSettings,
  LoginActivity,
  ManagedChild,
  MediaSettings,
  MigrationSettings,
  NotificationPatch,
  NotificationSettings,
  ParentalControlsOverview,
  PrivacyCounts,
  PrivacyPatch,
  PrivacySettings,
  PrivateMode,
  QuoteApproval,
  RecoveryCodes,
  SecuritySettings,
  TimelineSettings,
  TwoFactorSetup,
} from '@/types/settings'

const BASE = '/api/v1.2/settings'

export interface ProfileInput {
  display_name: string
  note: string
  website?: string
  locked?: boolean
  avatar?: File | null
}

export async function updateProfile(input: ProfileInput): Promise<Account> {
  const body = new FormData()
  body.append('display_name', input.display_name)
  body.append('note', input.note)
  if (input.website !== undefined) {
    body.append('website', input.website)
  }
  if (input.locked !== undefined) {
    body.append('locked', input.locked ? '1' : '0')
  }
  if (input.avatar) {
    body.append('avatar', input.avatar)
  }

  const res = await http.post<Account>('/api/v1/accounts/update_credentials', body)
  return res.data
}

export function deleteAvatar(): Promise<Account> {
  return deleteJson<Account>('/api/v1.1/accounts/avatar')
}

export function fetchLinksSettings(): Promise<LinksSettings> {
  return getJson<LinksSettings>(`${BASE}/links`)
}

export function updateLinksSettings(input: LinksInput): Promise<LinksSettings> {
  return putJson<LinksSettings>(`${BASE}/links`, input)
}

export function fetchAccountSettings(): Promise<AccountSettings> {
  return getJson<AccountSettings>(`${BASE}/account`)
}

export function updateAccountSettings(input: {
  pronouns?: string[]
  language?: string
  post_language?: string | null
  profile_layout?: ProfileLayout
  profile_display?: Partial<ProfileDisplay>
}): Promise<AccountSettings> {
  return putJson<AccountSettings>(`${BASE}/account`, input)
}

export function fetchPrivacyCounts(): Promise<PrivacyCounts> {
  return getJson<PrivacyCounts>(`${BASE}/privacy/counts`)
}

export function deactivateAccount(password: string): Promise<unknown> {
  return postJson(`${BASE}/account/deactivate`, { password })
}

export function deleteAccount(password: string): Promise<unknown> {
  return postJson(`${BASE}/account/delete`, { password, confirm: true })
}

export function fetchEmailSettings(): Promise<EmailSettings> {
  return getJson<EmailSettings>(`${BASE}/email`)
}

export function updateEmail(input: { email: string; password: string }): Promise<EmailSettings> {
  return putJson<EmailSettings>(`${BASE}/email`, input)
}

export function resendVerification(): Promise<EmailSettings> {
  return postJson<EmailSettings>(`${BASE}/email/resend`)
}

export interface PasswordInput {
  current_password: string
  password: string
  password_confirmation: string
  revoke_other_sessions: boolean
}

export function updatePassword(input: PasswordInput): Promise<{ updated: boolean; revoked_sessions: number }> {
  return postJson(`${BASE}/password`, input)
}

export function fetchPrivacySettings(): Promise<PrivacySettings> {
  return getJson<PrivacySettings>(`${BASE}/privacy`)
}

export function updatePrivacySettings(patch: PrivacyPatch): Promise<PrivacySettings> {
  return putJson<PrivacySettings>(`${BASE}/privacy`, patch)
}

export function makeAccountPrivate(input: {
  mode: PrivateMode
  duration?: number
  password: string
}): Promise<PrivacySettings> {
  return postJson<PrivacySettings>(`${BASE}/privacy/private`, input)
}

export function fetchFeaturedCollections(pageUrl: string | null): Promise<Paginated<FeaturedCollection>> {
  return getPaginated<FeaturedCollection>(pageUrl ?? `${BASE}/privacy/featured`)
}

export function removeFeaturedCollection(id: string): Promise<unknown> {
  return deleteJson(`${BASE}/privacy/featured/${id}`)
}

export function fetchQuoteApprovals(pageUrl: string | null): Promise<Paginated<QuoteApproval>> {
  return getPaginated<QuoteApproval>(pageUrl ?? `${BASE}/privacy/quotes`)
}

export function revokeQuoteApproval(id: string): Promise<unknown> {
  return deleteJson(`${BASE}/privacy/quotes/${id}`)
}

export function fetchSecuritySettings(): Promise<SecuritySettings> {
  return getJson<SecuritySettings>(`${BASE}/security`)
}

export function fetchAccountLog(pageUrl: string | null): Promise<Paginated<AccountLogEntry>> {
  return getPaginated<AccountLogEntry>(pageUrl ?? `${BASE}/security/activity`)
}

export function fetchLoginActivity(): Promise<LoginActivity[]> {
  return getJson<LoginActivity[]>('/api/v1.1/accounts/login-activity')
}

export function startTwoFactorSetup(password: string): Promise<TwoFactorSetup> {
  return postJson<TwoFactorSetup>(`${BASE}/security/two-factor/setup`, { password })
}

export function confirmTwoFactor(code: string): Promise<RecoveryCodes> {
  return postJson<RecoveryCodes>(`${BASE}/security/two-factor/confirm`, { code })
}

export function fetchRecoveryCodes(input: { password: string; regenerate: boolean }): Promise<RecoveryCodes> {
  return postJson<RecoveryCodes>(`${BASE}/security/two-factor/recovery-codes`, input)
}

export function disableTwoFactor(code: string): Promise<SecuritySettings> {
  return deleteJson<SecuritySettings>(`${BASE}/security/two-factor`, { data: { code } })
}

export function fetchNotificationSettings(): Promise<NotificationSettings> {
  return getJson<NotificationSettings>(`${BASE}/notifications`)
}

export function updateNotificationSettings(patch: NotificationPatch): Promise<NotificationSettings> {
  return putJson<NotificationSettings>(`${BASE}/notifications`, patch)
}

export function fetchMediaSettings(): Promise<MediaSettings> {
  return getJson<MediaSettings>(`${BASE}/media`)
}

export function updateMediaSettings(patch: {
  default_license?: number
  media_descriptions?: boolean
  sync_licenses?: boolean
  camera_details?: boolean
  camera_date?: boolean
  camera_view?: boolean
  camera_style?: CameraStyle
  license_view?: LicenseView
}): Promise<MediaSettings> {
  return putJson<MediaSettings>(`${BASE}/media`, patch)
}

export function fetchAccessibilitySettings(): Promise<AccessibilitySettings> {
  return getJson<AccessibilitySettings>(`${BASE}/accessibility`)
}

export function updateAccessibilitySettings(patch: Partial<AccessibilitySettings>): Promise<AccessibilitySettings> {
  return putJson<AccessibilitySettings>(`${BASE}/accessibility`, patch)
}

export function fetchTimelineSettings(): Promise<TimelineSettings> {
  return getJson<TimelineSettings>('/api/v2.1/account/timeline/settings')
}

export function updateTimelineSettings(patch: Partial<TimelineSettings>): Promise<TimelineSettings> {
  return postJson<TimelineSettings>('/api/v2.1/account/timeline/settings', patch)
}

export function fetchAliases(): Promise<AliasSettings> {
  return getJson<AliasSettings>(`${BASE}/aliases`)
}

export function addAlias(acct: string): Promise<AliasSettings> {
  return postJson<AliasSettings>(`${BASE}/aliases`, { acct })
}

export function removeAlias(id: string): Promise<AliasSettings> {
  return deleteJson<AliasSettings>(`${BASE}/aliases/${id}`)
}

export function fetchMigration(): Promise<MigrationSettings> {
  return getJson<MigrationSettings>(`${BASE}/migration`)
}

export function startMigration(input: { acct: string; password: string }): Promise<MigrationSettings> {
  return postJson<MigrationSettings>(`${BASE}/migration`, input)
}

export async function downloadExport(input: {
  type: ExportType
  password: string
}): Promise<{ blob: Blob; filename: string }> {
  const { type, password } = input
  const res = await http.post<Blob>(`${BASE}/export/${type}`, { password }, { responseType: 'blob', timeout: 0 })
  const disposition = String(res.headers['content-disposition'] ?? '')
  const match = disposition.match(/filename\*?=(?:UTF-8'')?"?([^";]+)"?/i)
  return {
    blob: res.data,
    filename: match ? decodeURIComponent(match[1]) : `pixelfed-${type}.json`,
  }
}

export function fetchParentalControls(): Promise<ParentalControlsOverview> {
  return getJson<ParentalControlsOverview>(`${BASE}/parental-controls`)
}

export function fetchManagedChild(id: string): Promise<ManagedChild> {
  return getJson<ManagedChild>(`${BASE}/parental-controls/${encodeURIComponent(id)}`)
}

export function inviteChild(input: {
  email: string
  permissions: ChildPermissions
  password: string
}): Promise<ManagedChild> {
  return postJson<ManagedChild>(`${BASE}/parental-controls`, input)
}

export function updateChildPermissions(input: {
  id: string
  permissions: ChildPermissions
  password: string
}): Promise<ManagedChild> {
  return putJson<ManagedChild>(`${BASE}/parental-controls/${encodeURIComponent(input.id)}`, {
    permissions: input.permissions,
    password: input.password,
  })
}

export function cancelChildInvite(id: string): Promise<unknown> {
  return deleteJson(`${BASE}/parental-controls/${encodeURIComponent(id)}/invite`)
}

export function stopManagingChild(input: { id: string; password: string }): Promise<unknown> {
  return postJson(`${BASE}/parental-controls/${encodeURIComponent(input.id)}/stop`, { password: input.password })
}
