import type { Account, CustomEmoji, ProfileDisplay, ProfileLayout, Status } from '@/types/pixelfed'

export type SettingsPageKey =
  | 'Settings'
  | 'Account'
  | 'Email'
  | 'Password'
  | 'Language'
  | 'Account aliases'
  | 'Move account'
  | 'Profile'
  | 'Edit profile'
  | 'Links'
  | 'Profile layout'
  | 'Portfolio'
  | 'Privacy and safety'
  | 'Privacy'
  | 'Blocked and muted'
  | 'Blocked accounts'
  | 'Muted accounts'
  | 'Blocked servers'
  | 'Featured collections'
  | 'Quotes of your posts'
  | 'Blocked from commenting'
  | 'Filters'
  | 'Relationships'
  | 'Parental controls'
  | 'Security'
  | 'Two-factor authentication'
  | "Where you're signed in"
  | 'Account activity'
  | 'Notifications'
  | 'Group notifications'
  | 'Feeds and media'
  | 'Timelines'
  | 'Discover'
  | 'Media'
  | 'Accessibility'
  | 'Alt text'
  | 'Translation'
  | 'Apps and data'
  | 'Applications'
  | 'Developers'
  | 'Import'
  | 'Export'

export interface PrivacyCounts {
  blocked: number
  muted: number
  domains: number
  filters: number
}

export type InteractionPolicy = 'everyone' | 'followers' | 'nobody'

export type PrivateMode = 'keep-all' | 'mutual-only' | 'only-followers' | 'remove-all'

export interface LanguageOption {
  code: string
  name: string
  native_name: string
}

export type LinkCheckState = 'checking' | 'verified' | 'unverified'

export type LinkCheckError = 'no_link_back' | 'unreachable' | 'blocked'

export interface LinkSetting {
  value: string
  url: string | null
  state: LinkCheckState | null
  error: LinkCheckError | null
  verified_at: string | null
}

export interface LinkFieldSetting extends LinkSetting {
  name: string
}

export interface LinksSettings {
  website: LinkSetting
  fields: LinkFieldSetting[]
  limit: number
  name_max: number
  value_max: number
  profile_url: string
}

export interface LinksInput {
  website: string
  fields: { name: string; value: string }[]
}

export interface AccountSettings {
  username: string
  pronouns: string[]
  pronoun_options: string[]
  pronoun_limit: number
  language: string
  languages: LanguageOption[]
  post_language?: string | null
  profile_layout?: ProfileLayout
  profile_layouts?: ProfileLayout[]
  profile_display?: ProfileDisplay
  has_custom_avatar: boolean
  storage: { used: number; limit: number; percent: number } | null
  aliases_enabled: boolean
  migration_enabled: boolean
  can_delete: boolean
  parental_controls?: boolean
  developers?: boolean
  personal_tokens?: boolean
}

export interface EmailSettings {
  email: string
  verified: boolean
  verified_at: string | null
  verification_required: boolean
}

export interface PrivacySettings {
  is_private: boolean
  crawlable: boolean
  indexable: boolean
  is_suggestable: boolean
  public_dm: boolean
  show_profile_follower_count: boolean
  show_profile_following_count: boolean
  disable_embeds: boolean
  allow_story_shares: boolean
  show_counts_to_self: boolean
  show_atom: boolean
  atom_url: string | null
  require_signed_fetch: boolean
  signed_fetch_available: boolean
  signed_fetch_server: boolean
  can_feature: InteractionPolicy
  can_quote: InteractionPolicy
  can_collect: InteractionPolicy
  policies: InteractionPolicy[]
  private_modes: PrivateMode[]
}

export type PrivacyPatch = Partial<
  Omit<PrivacySettings, 'atom_url' | 'policies' | 'private_modes' | 'signed_fetch_available' | 'signed_fetch_server'>
>

export interface FeaturedCollection {
  id: string
  collection_name: string | null
  collection_url: string
  kit_id?: string | null
  account: Account | null
  created_at: string | null
}

export interface QuoteApproval {
  id: string
  quote_url: string
  account: Account | null
  status: Status | null
  created_at: string | null
}

export interface TwoFactorState {
  enabled: boolean
  setup_at: string | null
  recovery_codes_remaining: number
}

export interface SecuritySettings {
  two_factor: TwoFactorState
  can_deactivate: boolean
  can_delete: boolean
}

export interface TwoFactorSetup {
  secret: string
  otpauth_url: string
  qr_code: string
}

export interface RecoveryCodes {
  backup_codes: string[]
  two_factor: TwoFactorState
}

export interface AccountLogEntry {
  id: string
  action: string
  message: string | null
  ip_address: string | null
  browser: string | null
  platform: string | null
  is_mobile: boolean
  created_at: string | null
}

export interface LoginActivity {
  id: number
  action: string
  ip: string
  ip_current: boolean
  is_mobile: boolean
  device: string
  browser: string
  platform: string
  created_at: string
}

export interface NotificationSettings {
  push_available: boolean
  push_active: boolean
  notify_like: boolean
  notify_follow: boolean
  notify_mention: boolean
  notify_comment: boolean
  notify_collections: boolean
  notify_starter_kits: boolean
  notify_story_shares: boolean
  email_digest_available: boolean
  email_digest: boolean
  email_inactive_available: boolean
  email_inactive: boolean
}

export type NotificationPatch = Partial<
  Omit<NotificationSettings, 'push_available' | 'push_active' | 'email_digest_available' | 'email_inactive_available'>
>

export interface License {
  id: number
  title: string
  name: string
  description: string
  url: string
}

export type CameraMode = 'shown' | 'optin' | 'off'

export type CameraStyle = 'inline' | 'badge' | 'menu' | 'overlay'

export type LicenseView = 'photo' | 'viewer' | 'off'

export interface MediaSettings {
  default_license: number
  media_descriptions: boolean
  licenses: License[]
  syncs_remaining: number
  synced?: boolean
  license_view: LicenseView
  camera_mode: CameraMode
  camera_details: boolean
  camera_date: boolean
  camera_view: boolean
  camera_style: CameraStyle
}

export interface AccessibilitySettings {
  reduce_motion: boolean
  high_contrast_mode: boolean
  optimize_screen_reader: boolean
  disable_video_autoplay: boolean
  autoplay_gifs: boolean
}

export interface TimelineSettings {
  reblogs_enabled: boolean
  photo_reblogs_only: boolean
}

export interface AccountAlias {
  id: string
  acct: string
  uri: string
  created_at: string | null
}

export interface AliasSettings {
  enabled: boolean
  limit: number
  aliases: AccountAlias[]
}

export interface MigrationSettings {
  enabled: boolean
  activitypub_enabled: boolean
  recently_migrated: boolean
  moved_to: Account | null
  aliases_count: number
  profile_url: string
}

export type ExportType = 'account' | 'following' | 'followers' | 'statuses' | 'mutes-blocks'

export type AppStatus = 'active' | 'revoked' | 'expired'

export interface AuthorizedApp {
  id: string
  current_session: boolean
  name: string
  scopes: string[]
  revoked: boolean
  status: AppStatus
  created_at: string | null
  expires_at: string | null
}

export type FilterContext = 'home' | 'public' | 'tags'

export type FilterAction = 'warn' | 'blur' | 'hide'

export interface FilterKeyword {
  id: string | number
  keyword: string
  whole_word: boolean
}

export interface CustomFilter {
  id: string | number
  title: string
  context: FilterContext[]
  expires_at: string | null
  filter_action: FilterAction
  keywords: FilterKeyword[]
}

export interface FilterKeywordInput {
  id?: string | number
  keyword: string
  whole_word: boolean
  _destroy?: boolean
}

export interface FilterInput {
  title: string
  context: FilterContext[]
  filter_action: FilterAction
  expires_in: number | null
  keywords_attributes: FilterKeywordInput[]
}

export interface FollowedTag {
  name: string
  url: string
  following: boolean
}

export type ChildPermission =
  | 'post'
  | 'comment'
  | 'like'
  | 'share'
  | 'follow'
  | 'bookmark'
  | 'story'
  | 'collection'
  | 'discovery_feeds'
  | 'dms'
  | 'federation'
  | 'hide_network'
  | 'private'
  | 'hide_cw'

export type ChildPermissions = Record<ChildPermission, boolean>

export interface ChildAccountSummary {
  id: string
  username: string
  acct: string
  display_name: string
  emojis?: CustomEmoji[]
  avatar: string | null
  url: string | null
}

export interface ManagedChild {
  id: string
  email: string
  status: 'invited' | 'joined' | 'active'
  account: ChildAccountSummary | null
  permissions: ChildPermissions
  invited_at: string | null
  updated_at: string | null
}

export interface ParentalControlsOverview {
  limit: number
  can_add: boolean
  defaults: ChildPermissions
  children: ManagedChild[]
}

export interface OAuthClient {
  id: string
  name: string
  redirect_uris: string[]
  hold: 'review' | 'revoked' | null
  created_at: string | null
  plain_secret?: string | null
}

export interface OAuthScope {
  id: string
  description: string
}

export interface PersonalAccessToken {
  id: string
  name: string
  scopes: string[]
  revoked: boolean
  created_at: string | null
  expires_at: string | null
}
