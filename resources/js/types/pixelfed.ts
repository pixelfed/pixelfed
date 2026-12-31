import type { Group } from '@/types/groups'

export interface CustomEmoji {
  shortcode: string
  url: string
  static_url?: string
  visible_in_picker?: boolean
  category?: string | null
}

export interface Account {
  id: string
  username: string
  acct: string
  display_name: string
  avatar: string
  note?: string
  note_text?: string
  emojis?: CustomEmoji[]
  website?: string | null
  locked?: boolean
  followers_count: number
  following_count: number
  statuses_count: number
  pronouns?: string[]
  location?: string | null
  is_admin?: boolean
  is_staff?: boolean
  discover_in_nav?: boolean
  can_add_story_links?: boolean
  created_at?: string
  moved?: MovedAccount | null
  sensitive_profile?: SensitiveProfileLabels | null
  [key: string]: any
}

export type MovedAccount = Pick<Account, 'id' | 'acct' | 'avatar'>

export type SensitiveLabel = 'nudity' | 'sexual' | 'violence' | 'other'

export interface SensitiveProfileLabels {
  labels: SensitiveLabel[]
  note: string | null
}

export interface CameraDetails {
  camera?: string
  lens?: string
  focal_length?: number
  focal_length_35mm?: number
  aperture?: number
  shutter?: string
  iso?: number
  exposure_bias?: number
  flash?: boolean
  taken_at?: string
  software?: string
}

export interface MediaFocus {
  x: number
  y: number
}

export interface MediaAttachment {
  id: string
  type: string
  url: string
  preview_url?: string
  remote_url?: string | null
  blurhash?: string
  description?: string | null
  camera?: CameraDetails
  meta?: {
    original?: { width: number; height: number; aspect: number; duration?: number }
    focus?: MediaFocus
    [key: string]: any
  }
  [key: string]: any
}

export type CommentPolicy = 'anyone' | 'followers' | 'following' | 'mentioned' | 'circle' | 'open'

export type CommentState = 'pending' | 'declined' | 'removed' | 'withdrawn'

export interface ProtectedCommentsSummary {
  enabled: boolean
  policy: CommentPolicy
  locked: boolean
  comments_count: number
}

export interface StatusCircle {
  id: string
  name: string
  audience: 'members' | 'everyone'
  can_interact?: boolean
}

export interface Circle {
  id: string
  name: string
  owner: Account | null
  members_count: number
  avatars: string[]
  is_owner: boolean
  muted: boolean
  local: boolean
  last_status_at: string | null
  created_at: string | null
}

export interface Status {
  id: string
  content: string
  content_text?: string
  language?: string | null
  emojis?: CustomEmoji[]
  created_at: string
  favourited: boolean
  favourites_count: number
  reblogged: boolean
  reblogs_count: number
  bookmarked?: boolean
  pinned?: boolean
  archived_at?: string | null
  reply_count?: number
  sensitive?: boolean
  spoiler_text?: string
  visibility?: string
  local_only?: boolean
  pf_type?: string
  media_attachments?: MediaAttachment[]
  account: Account
  reblog?: Status | null
  in_reply_to_id?: string | null
  place?: Place | null
  mentions?: Account[]
  tags?: Hashtag[]
  edited_at?: string | null
  quote?: Quote | null
  quotes_count?: number
  filtered?: StatusFilterResult[] | null
  video?: RemoteVideo | null
  approval?: 'pending' | null
  protected_comments?: ProtectedCommentsSummary | null
  comment_state?: CommentState
  comment_state_at?: string | null
  circle?: StatusCircle | null
  [key: string]: any
}

export type RemoteVideoComments = 'open' | 'off' | 'approval'

export interface RemoteVideoAccountRef {
  id: string
  acct: string | null
  username: string | null
  display_name: string | null
  avatar: string | null
  url: string | null
}

export interface RemoteVideo {
  provider: string
  title: string
  host: string | null
  watch_url: string
  embed_url: string | null
  thumbnail: { url: string; width: number | null; height: number | null } | null
  aspect_ratio: number
  duration: number | null
  live: boolean
  views: number
  comments: RemoteVideoComments
  channel: RemoteVideoAccountRef | null
}

export interface VideoChannelInfo {
  kind: 'channel' | 'account'
  provider: string
  host: string | null
  owner: RemoteVideoAccountRef | null
  channels: RemoteVideoAccountRef[]
}

export interface StatusFilterResult {
  filter: {
    id: string | number
    title: string
    context: string[]
    expires_at: string | null
    filter_action: 'warn' | 'blur' | 'hide'
  }
  keyword_matches: string[] | null
  status_matches: string[] | null
}

export type QuoteState =
  | 'pending'
  | 'accepted'
  | 'rejected'
  | 'revoked'
  | 'deleted'
  | 'unauthorized'
  | 'loading'
  | 'blocked_account'
  | 'blocked_domain'
  | 'muted_account'

export interface QuoteAccountRef {
  id: string
  acct: string
  username: string
}

export interface Quote {
  state: QuoteState
  quoted_status?: Status | null
  quoted_status_id: string | null
  quoted_account?: QuoteAccountRef | null
  quoted_url?: string
}

export type QuoteDecision = 'automatic' | 'manual' | 'denied'

export type QuoteDenial = 'off' | 'followers' | 'following' | 'unsupported' | 'blocked' | 'audience' | 'signed_out'

export interface QuoteApproval {
  current_user: QuoteDecision
  reason: QuoteDenial | null
  automatic: string[]
  manual: string[]
}

export interface StatusRevision {
  content: string
  spoiler_text: string | null
  sensitive: boolean
  created_at: string
  account: Account
  media_attachments: MediaAttachment[]
  emojis?: CustomEmoji[]
}

export interface Place {
  id: string | number
  slug?: string
  name: string
  state?: string | null
  country?: string | null
  country_code?: string | null
  admin1_code?: string | null
  url?: string
  lat?: number | null
  long?: number | null
  community?: boolean
  pending?: boolean
  approximate?: boolean
  merged_into?: Place | null
}

export interface PlaceCountry {
  code: string
  name: string
}

export interface PlaceRegion {
  code: string
  name: string
}

export interface PlaceInput {
  name: string
  country_code: string
  admin1_code: string | null
  lat?: number | null
  lng?: number | null
}

export interface PlaceSuggestionInput {
  name?: string | null
  country_code?: string | null
  admin1_code?: string | null
  note?: string | null
}

export interface Relationship {
  id: string
  following: boolean
  followed_by: boolean
  requested: boolean
  blocking?: boolean
  muting?: boolean
  domain_blocking?: boolean
  [key: string]: any
}

export type ProfileLayout = 'classic' | 'centered' | 'banner' | 'compact'

export type ProfilePostStyle = 'grid' | 'portrait' | 'masonry' | 'rows'
export type ProfileSpacing = 'none' | 'small' | 'large'
export type ProfileCorners = 'none' | 'light' | 'rounded'

export type ProfileCollectionStyle = 'square' | 'portrait' | 'circle' | 'mosaic' | 'stack' | 'overlay'

export type ProfileKitStyle = 'faces' | 'covers' | 'rows'

export interface ProfileDisplay {
  posts: ProfilePostStyle
  columns: 2 | 3 | 4
  spacing: ProfileSpacing
  corners: ProfileCorners
  start: 'posts' | 'collections'
  shares: boolean
  switch: boolean
  large_pin: boolean
  collection_style: ProfileCollectionStyle
  kit_style: ProfileKitStyle
  pinned_collections: string[]
}

export interface ProfileBannerPhoto {
  status_id: string
  url: string
  preview_url: string
  blurhash?: string | null
  focus?: MediaFocus | null
  width?: number | null
  height?: number | null
}

export interface ProfileMutuals {
  count: number
  accounts: Pick<Account, 'id' | 'username' | 'acct' | 'avatar'>[]
}

export interface HiddenStat {
  hidden: boolean
  count: number | null
}

export interface ProfileStatsVisibility {
  followers: HiddenStat
  following: HiddenStat
}

export interface ProfileLink {
  kind: 'website' | 'field'
  name: string
  value: string
  url: string | null
  verified_at: string | null
}

export interface ProfilePage {
  account: Account
  layout: ProfileLayout
  display?: ProfileDisplay
  can_view_posts: boolean
  pinned: Status[]
  pinned_collections?: PinnedCollection[]
  pinned_collections_syncing?: boolean
  starter_kits_count?: number
  starter_kits_syncing?: boolean
  posts: Status[]
  banner: ProfileBannerPhoto[]
  relationship: Relationship | null
  mutuals: ProfileMutuals | null
  stats?: ProfileStatsVisibility | null
  group?: { id: string } | null
  story?: ProfileStory | null
  portfolio_url?: string | null
  links?: ProfileLink[]
  video_channel?: VideoChannelInfo | null
  posts_backfill?: BackfillState | null
}

export interface ProfileCard {
  account: Account
  mutuals: ProfileMutuals | null
  stats: ProfileStatsVisibility | null
}

export interface AccountDetails {
  local: boolean
  admin: boolean
  joined_at: string | null
  first_seen_at: string | null
  server: { domain: string; software: string | null }
  verified_links: { name: string; value: string; url: string }[]
  last_post_at: string | null
  moved_from: string[]
  handle: string
}

export interface BackfillState {
  state: 'checking' | 'done'
  host: string
  checked_at: string | null
  found: number
}

export interface ProfileStory {
  count: number
  seen: boolean
}

export interface Hashtag {
  name: string
  url: string
  count?: number
}

export interface SearchOpen {
  type: 'group' | 'group_post'
  group_id: string
  post_id: string | null
}

export interface SearchPlacePreview {
  id: string
  url: string
  blurhash: string | null
  description: string | null
}

export interface SearchPlace {
  id: string
  slug: string
  name: string
  state: string | null
  country: string | null
  country_code: string | null
  url: string
  community: boolean
  pending: boolean
  approximate: boolean
  posts_count: number
  previews: SearchPlacePreview[]
}

export interface SearchResults {
  accounts: Account[]
  hashtags: Hashtag[]
  statuses: Status[]
  collections?: CollectionWithPreviews[]
  groups?: Group[]
  starter_kits?: StarterKitLinkResult[]
  places?: SearchPlace[]
  open?: SearchOpen | null
  not_allowed?: string | null
}

export interface InstanceRule {
  id: string
  text: string
}

export interface Instance {
  uri: string
  title: string
  short_description?: string | null
  description?: string | null
  thumbnail?: string | null
  registrations?: boolean
  approval_required?: boolean
  email?: string | null
  version?: string
  languages?: string[]
  contact_account?: Account | null
  stats?: {
    user_count: number
    status_count: number
    domain_count: number
  }
  rules?: InstanceRule[]
  [key: string]: any
}

export type SitePageKey = 'terms' | 'privacy' | 'community-guidelines' | 'legal-notice'

export interface SitePage {
  page: SitePageKey
  title: string
  content: string
  custom: boolean
  updated_at: string | null
}

export interface Tag {
  name: string
  url: string
  following: boolean
  count?: number
  public?: boolean
}

export type CollectionVisibility = 'public' | 'private' | 'draft'

export type CollectionSort = 'oldest' | 'recent'

export interface CollectionThumbnail {
  status_id: string
  type: string | null
  url: string | null
  preview_url: string | null
  blurhash: string | null
  focus?: MediaFocus | null
  sensitive?: boolean
}

export type CollectionSyncState = 'idle' | 'checking' | 'updated' | 'unchanged' | 'failed' | 'filling'

export interface CollectionSync {
  state: CollectionSyncState
  new_posts: number
  resolved: number
  total: number
  synced_at: string | null
  post_count?: number
  total_items?: number | null
}

export interface Collection {
  id: string
  title: string | null
  description: string | null
  visibility: CollectionVisibility
  sort: CollectionSort
  sensitive: boolean
  post_count: number
  max_posts: number
  thumbnail: CollectionThumbnail | null
  url: string
  remote?: boolean
  remote_url?: string | null
  domain?: string | null
  total_items?: number | null
  sync?: CollectionSync | null
  is_owner: boolean
  pinned?: boolean
  account: Account
  published_at: string | null
  created_at: string | null
  updated_at: string | null
  contains?: boolean
  removed_by_author?: boolean
}

export interface CollectionWithPreviews extends Collection {
  previews: CollectionThumbnail[]
}

export type PinnedCollection = CollectionWithPreviews

export interface CollectionItem {
  id: string
  added_at: string | null
  status: Status
}

export interface CursorPage<T> {
  data: T[]
  meta: {
    next_cursor: string | null
    prev_cursor?: string | null
    [key: string]: unknown
  }
}

export type NotificationType =
  | 'favourite'
  | 'comment'
  | 'mention'
  | 'follow'
  | 'follow_request'
  | 'reblog'
  | 'share'
  | 'direct'
  | 'tagged'
  | 'story:react'
  | 'story:comment'
  | 'newsroom'
  | 'collection'
  | 'starter_kit'
  | 'starter_kit_staff'
  | 'story_share'
  | 'quote'
  | (string & {})

export interface Announcement {
  id: string
  content: string
  published_at: string | null
  read: boolean
  title?: string
  summary?: string
  url?: string | null
}

export interface Notification {
  id: string
  type: NotificationType
  created_at: string
  account?: Account
  status?: Status
  relationship?: Relationship
  direct?: { conversation_id: string; message_id: string; text?: string; media?: boolean }
  newsroom?: { id: string; title: string; url: string }
  collection?: NotificationCollection
  starter_kit?: NotificationStarterKit
  starter_kit_staff?: NotificationStarterKitStaff
  story_share?: NotificationStoryShare
  circle?: { id: string; name: string }
}

export interface NotificationStarterKitStaff {
  action: 'hidden' | 'sensitive' | 'removed' | 'picked'
  id: string | null
  name: string
  url: string | null
  current: boolean
  server: string
}

export interface NotificationStoryShare {
  id: string
  count: number
  story_profile_id: string
  live: boolean
  status_id: string
}

export interface NotificationStarterKit {
  id: string | null
  name: string
  url: string
  item_id: string | null
  faces: { id: string; avatar: string | null }[]
  remote?: boolean
  domain?: string | null
  remote_url?: string
  feature_id?: string
}

export interface NotificationCollection {
  id: string
  title: string | null
  url: string
  remote: boolean
  domain: string | null
  sensitive: boolean
  previews: CollectionThumbnail[]
}

export interface SiteConfig {
  uploader: {
    max_photo_size: number
    max_caption_length: number
    max_altext_length: number
    album_limit: number
    album_videos?: number
    media_types: string
    mime_types: string[]
  }
  account: {
    max_avatar_size: number
    max_bio_length: number
    max_name_length: number
  }
  features: {
    stories: boolean
    video: boolean
    starter_kits?: boolean
    remote_starter_kits?: boolean
    gifs?: boolean
    embeds?: {
      post?: boolean
      profile?: boolean
    }
    mobile_apis?: boolean
    import?: {
      instagram?: boolean
    }
    year_review?: {
      enabled: boolean
      year: number | null
      last_day: string | null
    }
    [key: string]: any
  }
  activitypub?: {
    enabled: boolean
  }
  announcements?: {
    style?: AnnouncementStyle
  }
  show_legal_notice_link?: boolean
  [key: string]: any
}

export type AnnouncementStyle = 'strip' | 'card' | 'raised' | 'blue' | 'ring'

export interface NewsroomPost {
  id: string
  title: string
  slug: string
  summary: string
  category: string | null
  header_photo_url: string | null
  path: string
  url: string
  has_body: boolean
  auth_only: boolean
  published_at: string | null
  updated_at: string | null
  body?: string
}

export type StarterKitLayout = 'list' | 'cards' | 'faces'

export type StarterKitItemState = 'pending' | 'accepted' | 'rejected' | 'revoked'

export type StarterKitDecision = 'automatic' | 'manual' | 'denied' | 'unknown' | 'missing'

export interface StarterKitPreview {
  status_id: string
  type: string | null
  url: string | null
  preview_url: string | null
  blurhash: string | null
  focus?: MediaFocus | null
  sensitive: boolean
}

export interface StarterKitItemRef {
  id: string
  state: StarterKitItemState
  account_id?: string
  created_at?: string | null
}

export interface StarterKit {
  id: string
  uri: string
  name: string
  description: string | null
  language: string | null
  account_id: string
  local: boolean
  sensitive: boolean
  discoverable: boolean
  url: string
  item_count: number
  created_at: string | null
  updated_at: string | null
  tag: { name: string; url: string } | null
  items: StarterKitItemRef[]
  layout: StarterKitLayout
  hidden_by_staff?: boolean
  sensitive_by_staff?: boolean
  remote?: boolean
  domain?: string | null
  remote_url?: string | null
}

export interface StarterKitSync {
  state: 'idle' | 'checking' | 'updated' | 'unchanged' | 'failed' | 'filling'
  resolved: number
  total: number
  synced_at: string | null
}

export interface StarterKitFace {
  id: string
  acct: string | null
  avatar: string | null
}

export interface StarterKitSummary extends StarterKit {
  faces: StarterKitFace[]
  covers: StarterKitPreview[]
}

export interface StarterKitCard extends StarterKitSummary {
  account: Account | null
}

export type StarterKitScope = 'local' | 'remote'

export type StarterKitSort = 'popular' | 'new'

export interface StarterKitMember {
  item_id: string
  state: StarterKitItemState
  account: Account
  following: boolean
  requested: boolean
  previews: StarterKitPreview[]
}

export interface StarterKitDetail extends StarterKit {
  account: Account
  is_owner: boolean
  members: StarterKitMember[]
  follow_all_count: number
  max_items?: number
  sync?: StarterKitSync | null
  feature_id?: string | null
}

export interface StarterKitLinkResult extends StarterKitSummary {
  account: Account | null
  sync: StarterKitSync | null
}

export type StarterKitConsentReason = 'nobody' | 'followers' | 'following' | 'missing' | 'unknown' | 'hidden'

export type StarterKitPickerReason = Exclude<StarterKitConsentReason, 'hidden'> | 'new_account' | 'staff' | 'full'

export interface StarterKitCandidate {
  account: Account
  decision: StarterKitDecision
  reason?: StarterKitConsentReason | null
  item: { id: string; state: StarterKitItemState } | null
}

export interface StarterKitPickerKit {
  id: string
  name: string
  url: string
  item_count: number
  faces: { id: string; acct: string | null; avatar: string | null }[]
  item: { id: string; state: StarterKitItemState } | null
}

export interface StarterKitPicker {
  available: boolean
  decision?: StarterKitDecision
  consent?: StarterKitConsentReason | null
  reason?: StarterKitPickerReason | null
  can_create?: boolean
  max_items?: number
  kits?: StarterKitPickerKit[]
}

export type DiscoverState = 'popular' | 'learning' | 'personal' | 'off'

export type DiscoverLayout = 'grid' | 'masonry'

export type DiscoverHideKind = 'post' | 'author'

export interface DiscoverCategory {
  slug: string
  name: string
}

export interface DiscoverSettings {
  personalized: boolean
  show_own_posts: boolean
  in_navigation: boolean
  intro_seen: boolean
  available: boolean
}

export type SiteAnnouncementAction = 'dismiss' | 'discover.show' | 'discover.hide' | 'link'

export interface SiteAnnouncementButton {
  label: string
  action: SiteAnnouncementAction
  url: string | null
  style: 'primary' | 'plain'
}

export interface SiteAnnouncement {
  id: string
  key: string
  title: string
  body: string
  image: { url: string; dark_url: string | null; alt: string } | null
  buttons: SiteAnnouncementButton[]
}

export interface SiteAnnouncementResult {
  action: SiteAnnouncementAction
  url: string | null
  discover_in_nav: boolean
}

export interface DiscoverHome {
  feeds: string[]
  categories: DiscoverCategory[]
  state: DiscoverState
  settings: DiscoverSettings | null
}

export interface DiscoverPage {
  data: Status[]
  meta: {
    next_cursor: string | null
    feed: string
    state: DiscoverState
  }
}
