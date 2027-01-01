import type { KlipyItem } from '@/api/klipy'
import type { Account, CustomEmoji, MediaAttachment } from '@/types/pixelfed'

export type GroupMembership = 'public' | 'local' | 'private'

export type GroupRole = 'founder' | 'admin' | 'moderator' | 'member'

export interface GroupCategory {
  id: string
  name: string
  slug: string
}

export interface GroupDiscoverTopic extends GroupCategory {
  count: number
}

export interface GroupStats {
  posts: number
  members: number
}

export type GroupScope = 'here' | 'elsewhere'

export type GroupRanking = 'posts' | 'members'

export interface GroupSelf {
  is_member: boolean
  role: GroupRole | null
  requested: boolean
  rejected: boolean
  can_post: boolean
  can_comment: boolean
  can_like?: boolean
  can_moderate: boolean
  can_manage: boolean
  notify_level?: GroupNotifyLevel | null
}

export type GroupMediaLayout = 'strip' | 'collage' | 'carousel' | 'thumbnails' | 'photo'

export type GroupFeedLayout = 'column' | 'sidebar' | 'compact' | 'cards'

export interface Group {
  id: string
  name: string
  handle?: string | null
  acct?: string | null
  federated?: boolean
  description: string | null
  url: string
  avatar: string | null
  header: string | null
  category: GroupCategory | null
  membership: GroupMembership
  member_count: number
  discoverable: boolean
  sensitive: boolean
  signed_in_only?: boolean
  members_hidden?: boolean
  media_layout?: GroupMediaLayout
  remote_posting?: GroupRemotePosting
  open_interactions?: boolean
  pinned_layout?: GroupPinnedLayout
  remote?: GroupRemote | null
  founder: Account | null
  created_at: string | null
  last_active_at: string | null
  self: GroupSelf | null
  members_preview?: {
    accounts: Account[]
    followed_count: number
  } | null
  stats?: GroupStats
}

export interface GroupNewPosts {
  new_posts: number
  more: boolean
  last_post_at: string | null
  last_account: Account | null
}

export interface YourGroup extends Group {
  activity: GroupNewPosts
}

export type GroupRemotePosting = 'members' | 'anyone'

export type GroupPinnedLayout = 'shelf' | 'full' | 'lines'

export type GroupRemoteStyle = 'thread' | 'wall' | 'boost'

export interface GroupRemote {
  host: string
  software: string | null
  url: string | null
  posting_restricted: boolean
  style?: GroupRemoteStyle
}

export interface GroupSearchResult {
  remote: Group | null
  groups: Group[]
}

export interface GroupPostOrigin {
  domain: string
  url: string | null
}

export interface GroupPostLink {
  url: string
  domain: string
  image: string | null
}

export type GroupSummary = Pick<Group, 'id' | 'name' | 'url' | 'avatar' | 'membership' | 'media_layout'>

export interface GroupComment {
  id: string
  post_id: string
  in_reply_to_id: string | null
  content_text: string
  content_html?: string | null
  emojis?: CustomEmoji[]
  created_at: string
  favourites_count: number
  favourited: boolean
  reply_count: number
  sensitive?: boolean
  spoiler_text?: string
  language?: string | null
  media_attachments?: MediaAttachment[]
  role?: GroupRole | null
  edited_at?: string | null
  remote?: boolean
  origin?: GroupPostOrigin | null
  account: Account
}

export type GroupCommentSort = 'top' | 'newest' | 'oldest'

export interface GroupCommentInput {
  content: string
  inReplyTo: string | null
  sensitive?: boolean
  spoilerText?: string
  media?: File | null
  gif?: KlipyItem | null
  alt?: string
  language?: string
}

export type GroupPollVoters = 'private' | 'author' | 'public'

export interface GroupPollOption {
  title: string
  votes_count: number
}

export interface GroupPoll {
  id: string
  options: GroupPollOption[]
  multiple: boolean
  voters: GroupPollVoters
  votes_count: number
  voters_count: number
  expires_at: string | null
  expired: boolean
  closed: boolean
  voted: boolean
  own_votes: number[]
  can_see_voters: boolean
  remote: boolean
}

export interface GroupPollVoter {
  id: string
  voted_at: string | null
  account: Account
}

export type GroupDraftIssueKind =
  | 'unpaired'
  | 'fence'
  | 'link'
  | 'link_space'
  | 'list'
  | 'heading'
  | 'image'
  | 'mention'
  | 'remote_mention'
  | 'group'
  | 'remote_group'

export interface GroupDraftFix {
  start: number
  end: number
  text: string
}

export interface GroupDraftIssue {
  kind: GroupDraftIssueKind
  level: 'warning' | 'info'
  marker: string | null
  text: string
  start: number
  end: number
  fix: GroupDraftFix | null
}

export interface GroupDraftPreview {
  content_html: string
  issues: GroupDraftIssue[]
  notified: { id: string; username: string; acct: string }[]
  tags: string[]
}

export interface GroupPollDraft {
  options: string[]
  multiple: boolean
  expiresIn: number
  voters: GroupPollVoters
}

export interface GroupPost {
  id: string
  group_id: string
  url: string
  type: 'text' | 'photo'
  title?: string | null
  content_text: string
  content_html?: string | null
  emojis?: CustomEmoji[]
  created_at: string
  edited_at?: string | null
  sensitive: boolean
  spoiler_text: string
  language?: string | null
  media_attachments: MediaAttachment[]
  favourites_count: number
  favourited: boolean
  reply_count: number
  comments_disabled: boolean
  pinned?: boolean
  remote?: boolean
  origin?: GroupPostOrigin | null
  link?: GroupPostLink | null
  account: Account
  latest_comment: GroupComment | null
  top_comment: GroupComment | null
  top_level_count: number
  story_shareable?: boolean
  group?: GroupSummary | null
  poll?: GroupPoll | null
}

export interface GroupMember {
  account: Account
  role: GroupRole | null
  date: string | null
}

export interface GroupStaffMember {
  account: Account
  role: GroupRole
}

export interface GroupTopic {
  name: string
  count: number
}

export interface GroupsConfig {
  can_create: boolean
  limits: {
    groups: number | null
    owned: number
    name: number
    description: number
    avatar: number
    header: number
    comment?: number
    comment_warning?: number
    photo?: number
    alt?: number
    handle?: number
    media?: number
    videos?: number
  }
  media_types?: string[]
  categories: GroupCategory[]
  federation?: boolean
  domain?: string
  private_software?: GroupPrivateSoftware[]
}

export interface GroupPrivateSoftware {
  name: string
  version: string | null
}

export interface GroupLikeState {
  id: string
  favourited: boolean
  favourites_count: number
}

export interface GroupInput {
  name: string
  handle: string
  description: string
  membership: GroupMembership
  category: string | null
  discoverable: boolean
  sensitive: boolean
  avatar: File | null
  header: File | null
}

export interface GroupPostInput {
  content: string
  title: string
  media: File[]
  alt: string[]
  gif?: KlipyItem | null
  language?: string
  poll?: GroupPollDraft | null
  camera?: boolean
  onProgress?: (fraction: number) => void
}

export interface GroupPostEditInput {
  content: string
  title: string
  order: string[]
  files: File[]
  alt: Record<string, string>
  camera?: boolean
  onProgress?: (fraction: number) => void
}

export interface GroupCommentEditInput {
  content: string
  sensitive: boolean
  spoilerText: string
  alt?: string
}

export type GroupEditKind = 'post' | 'comment'

export interface GroupRevision {
  content_text: string
  title?: string | null
  spoiler_text: string
  sensitive: boolean
  media: { description: string | null }[]
  created_at: string
  account: Account
  emojis?: CustomEmoji[]
}

export type GroupNotificationType =
  | 'group:invite'
  | 'group:join:request'
  | 'group:join:approved'
  | 'group:like'
  | 'group:like:summary'
  | 'group:comment:like'
  | 'group:comment'
  | 'group:reply'
  | 'group:mention'
  | 'group:thread'
  | 'group:busy'
  | 'group:pin'
  | 'group:role'
  | 'group:post'
  | 'group:invite:accepted'
  | 'group:removed'
  | 'group:report'
  | 'group:milestone'
  | 'group:story'

export type GroupNotificationKind = 'replies' | 'likes' | 'busy' | 'requests'

export interface GroupNotification {
  id: string
  type: GroupNotificationType
  kind?: GroupNotificationKind | null
  created_at: string
  read: boolean
  account: Account | null
  accounts?: Account[]
  count?: number
  group: GroupSummary
  post_id: string | null
  comment_id: string | null
  thread_id?: string | null
  excerpt: string | null
  emojis?: CustomEmoji[]
  role: GroupRole | null
  summary?: { likes: number; posts: number; groups: number } | null
  busy?: { own: boolean; comments: number; likes: number; minutes: number } | null
  removed?: { kind: 'post' | 'comment'; excerpt: string | null; reason: GroupReportReason | null } | null
  reasons?: GroupReportReason[] | null
  milestone?: number | null
  story?: GroupNotificationStory | null
}

export interface GroupNotificationStory {
  id: string
  story_profile_id: string
  live: boolean
  thumb: string | null
}

export type GroupNotifyLevel = 'everything' | 'default' | 'replies' | 'off' | 'custom'

export type GroupNotifyType =
  | 'likes'
  | 'comment_likes'
  | 'comments'
  | 'replies'
  | 'mentions'
  | 'stories'
  | 'busy'
  | 'threads'
  | 'pins'
  | 'invites'
  | 'approvals'
  | 'accepted'
  | 'removals'
  | 'requests'
  | 'reports'
  | 'milestones'

export type GroupNotifyGroupType = 'likes' | 'comments' | 'replies' | 'mentions' | 'threads' | 'busy' | 'pins' | 'posts'

export type GroupLikeMode = 'bundled' | 'daily'

export interface GroupNotificationGroup {
  group: GroupSummary
  unread: number
  level: GroupNotifyLevel
}

export interface GroupNotificationSummary {
  kinds: Record<'all' | GroupNotificationKind, number>
  staff: boolean
  groups: GroupNotificationGroup[]
}

export interface GroupNotifyState {
  level: GroupNotifyLevel
  types: Record<GroupNotifyGroupType, boolean>
  muted_posts: number
}

export interface GroupNotificationSettings {
  types: Record<GroupNotifyType, boolean>
  like_mode: GroupLikeMode
  staff: boolean
  groups: (GroupNotificationGroup & { types: Record<GroupNotifyGroupType, boolean> })[]
  muted_posts: number
}

export interface GroupNotificationSettingsInput {
  types?: Partial<Record<GroupNotifyType, boolean>>
  like_mode?: GroupLikeMode
}

export interface GroupNotificationMute {
  id: string
  post_id: string
  group: GroupSummary
  excerpt: string | null
  emojis?: CustomEmoji[]
  created_at: string
}

export interface GroupInvite {
  id: string
  group: Group
  account: Account
  created_at: string
}

export interface GroupInviteCandidate {
  account: Account
  status: 'available' | 'member' | 'requested' | 'invited'
}

export interface GroupCounts {
  notifications: number
  invites: number
}

export interface GroupAdminSummary {
  role: GroupRole | null
  requests: number
  reports: number
  handle_locked?: boolean
  remote_members?: number
}

export type GroupReportReason =
  | 'spam'
  | 'sensitive'
  | 'abusive'
  | 'underage'
  | 'violence'
  | 'copyright'
  | 'impersonation'
  | 'scam'
  | 'terrorism'
  | 'other'

export interface GroupReport {
  id: string
  item_type: 'post' | 'comment'
  item_id: string
  total: number
  reasons: { type: GroupReportReason; count: number }[]
  notes?: { domain: string | null; text: string }[]
  latest_at: string | null
  post: GroupPost | null
  comment: GroupComment | null
}

export interface GroupBlock {
  id: string
  account: Account
  reason: string | null
  created_at: string | null
}

export interface GroupLimits {
  can_post: boolean
  can_comment: boolean
  can_like: boolean
}

export interface GroupLimitEntry {
  account: Account
  limits: GroupLimits
  updated_at: string | null
}

export interface GroupActivity {
  id: string
  type: string
  account: Account
  target: Account | null
  role: GroupRole | null
  changed: string[] | null
  reason: string | null
  action: string | null
  created_at: string
}

export interface GroupSettingsInput {
  name?: string
  handle?: string
  federated?: boolean
  description?: string
  category?: string
  membership?: GroupMembership
  discoverable?: boolean
  sensitive?: boolean
  avatar?: File | null
  header?: File | null
  remove_avatar?: boolean
  remove_header?: boolean
  signed_in_only?: boolean
  hide_members?: boolean
  media_layout?: GroupMediaLayout
  remote_posting?: GroupRemotePosting
  open_interactions?: boolean
  pinned_layout?: GroupPinnedLayout
}
