import type { Brand, BrandLogoStyle } from '@/lib/brand'
import type { LandingLayoutKey, LandingLayouts } from '@/lib/landingLayouts'
import type {
  Account,
  AnnouncementStyle,
  CustomEmoji,
  SensitiveLabel,
  SensitiveProfileLabels,
  Status,
} from '@/types/pixelfed'

export type StaffArea =
  | 'reports'
  | 'autospam'
  | 'appeals'
  | 'messages'
  | 'users.view'
  | 'users.act'
  | 'onboarding'
  | 'signups'
  | 'ip_data'
  | 'posts'
  | 'stories'
  | 'groups'
  | 'kits'
  | 'hashtags'
  | 'places'
  | 'discover'
  | 'emoji'
  | 'servers'
  | 'delivery'
  | 'directory'
  | 'pages'
  | 'newsroom'
  | 'apps'
  | 'queues'

export type AdminArea = StaffArea | 'settings' | 'roles' | 'diagnostics'

export type AdminCountKey = 'reports' | 'autospam' | 'appeals' | 'messages' | 'onboarding' | 'email' | 'apps' | 'places'

export type AdminCounts = Partial<Record<AdminCountKey, number>>

export type RegistrationMode = 'open' | 'filtered' | 'closed'

export interface AdminSession {
  is_admin: boolean
  areas: AdminArea[]
  roles: { id: string; name: string }[]
  counts: AdminCounts
  links: {
    horizon: string
    pulse: string
  }
}

export interface AdminOverview {
  counts: AdminCounts
  updated_at?: string | null
  refreshing?: boolean
  people?: {
    total: number
    today: number
    week: number
    active: number
    series: { date: string; count: number }[]
  } | null
  posts?: {
    total: number
    today: number
  } | null
  servers?: {
    known: number
    paused: number
  } | null
  networks?: {
    total: number
    items: { asn: number; label: string | null; count: number; share: number }[]
  } | null
  signups?: {
    stopped: number
    rules: { id: string; type: string; match_type: string; pattern: string; hits: number }[]
  } | null
  queues?: {
    per_minute: number | null
    failed: number
    failed_capped?: boolean
  } | null
  storage?: {
    local: number
    remote: number
    updated_at: string | null
  } | null
  server?: {
    version: string
    registration: RegistrationMode
  }
}

export interface StaffMember {
  id: string
  profile_id: string
  acct: string
  display_name: string
  avatar: string | null
}

export interface StaffRole {
  id: string
  slug: string
  name: string
  description: string | null
  permissions: StaffArea[]
  is_system: boolean
  member_count: number
  members: StaffMember[]
}

export type MemberCapability =
  | 'post'
  | 'stories'
  | 'links'
  | 'public'
  | 'comment'
  | 'like'
  | 'follow'
  | 'dm'
  | 'discover'
  | 'trending'

export type MemberRoleSlug = 'member' | 'new' | 'limited'

export interface MemberRole {
  slug: MemberRoleSlug
  name: string
  description: string | null
  permissions: MemberCapability[]
  member_count: number
  assignable: boolean
}

export interface StaffRoles {
  roles: StaffRole[]
  admins: StaffMember[]
  areas: StaffArea[]
  admin_areas: AdminArea[]
  member_roles: MemberRole[]
  capabilities: MemberCapability[]
  new_days: number
}

export interface StaffRoleInput {
  name?: string
  description?: string | null
  permissions?: StaffArea[]
}

export interface AdminSearchResults {
  accounts: {
    id: string
    user_id?: string | null
    acct: string
    display_name: string
    emojis?: CustomEmoji[]
    avatar: string | null
    local: boolean
    url: string | null
    state?: string | null
  }[]
  posts: {
    id: string
    acct: string
    text: string
    emojis?: CustomEmoji[]
    preview: string | null
    url: string | null
  }[]
  servers: {
    id: string
    domain: string
    software: string | null
    user_count: number | null
  }[]
  networks?: {
    asn: number
    label: string | null
    signups: number
  }[]
}

export interface AdminPageMeta {
  page: number
  per_page: number
  has_more: boolean
}

export interface AdminAccount {
  id: string
  acct: string
  username: string
  display_name: string
  emojis?: CustomEmoji[]
  avatar: string | null
  url: string | null
  local: boolean
  created_at: string | null
  followers_count: number
  statuses_count: number
  note: string | null
}

export interface AdminNetwork {
  country: string | null
  country_code: string | null
  asn: number | null
  asn_name: string | null
}

export interface AdminStatusMedia {
  id: string
  type: string
  url: string | null
  preview_url: string | null
  description: string | null
}

export interface AdminStatus {
  id: string
  url: string | null
  text: string | null
  spoiler_text: string
  emojis?: CustomEmoji[]
  sensitive: boolean
  visibility: string
  in_reply_to_id: string | null
  media: AdminStatusMedia[]
  created_at: string | null
  account_id: string | null
}

export type ReportStatusFilter = 'open' | 'closed' | 'all'

export type ReportSource = 'local' | 'remote'

export type ReportKind = 'post' | 'comment' | 'account' | 'story' | 'message' | 'other'

export type ReportAction =
  | 'dismiss'
  | 'dismiss-domain'
  | 'dismiss-account'
  | 'post.cw'
  | 'post.unlist'
  | 'post.private'
  | 'post.delete'
  | 'story.delete'
  | 'story.delete-all'
  | 'account.cw'
  | 'account.unlist'
  | 'account.private'
  | 'account.delete'
  | 'account.block-delete'
  | 'account.block-username-delete'

export interface ReportRow {
  id: string
  source: ReportSource
  kind: ReportKind
  object_id: string
  reports: number
  open: number
  reason: string | null
  reasons: Record<string, number>
  message: string | null
  first_at: string | null
  last_at: string | null
  account: AdminAccount | null
  instance: string | null
  preview: { text: string | null; emojis?: CustomEmoji[]; image: string | null; sensitive: boolean }
  gone: boolean
  posts?: number
}

export interface ReportEntry {
  id: string
  reporter: AdminAccount | null
  reason: string
  message: string | null
  created_at: string | null
  closed_at: string | null
}

export interface ReportHistory {
  reports: number
  remote: number
  held: number
  warnings: number
}

export interface ReportDetail extends ReportRow {
  status?: AdminStatus | null
  story?: { id: number; media_src: string | null; type: string | null; mime: string | null } | null
  direct_message?: {
    id: string
    text: string | null
    emojis?: CustomEmoji[]
    media: { url?: string; preview_url?: string }[]
  } | null
  reports_list?: ReportEntry[]
  statuses?: AdminStatus[]
  uri?: string | null
  closed_at?: string | null
  network: AdminNetwork | null
  history: ReportHistory | null
  actions: ReportAction[]
  protected: boolean
  account_deletion: boolean
}

export interface ReportsSummary {
  open_reports: number
  open_items: number
  oldest_at: string | null
  remote: number
  remote_open: number
  reasons: Record<string, number>
}

export interface ReportsPage {
  data: ReportRow[]
  meta: AdminPageMeta
  summary: ReportsSummary
}

export interface ReportFilters {
  status: ReportStatusFilter
  source: ReportSource
  reason: string | null
}

export interface ReportActionResult {
  ok: boolean
  closed?: number
}

export type AutospamStatus = 'held' | 'spam' | 'released'

export type AutospamKind = 'all' | 'post' | 'comment'

export type AutospamAction =
  | 'spam'
  | 'not_spam'
  | 'spam_account'
  | 'not_spam_account'
  | 'delete_account'
  | 'block_delete_account'

export interface AutospamSignal {
  key: 'link' | 'new_account' | 'website' | 'repeat'
  value?: string | number
}

export interface AutospamItem {
  id: string
  kind: 'post' | 'comment'
  held_at: string | null
  decided_at: string | null
  verdict: 'spam' | 'not_spam' | null
  appealed: boolean
  status: AdminStatus | null
  text: string | null
  url: string | null
  gone: boolean
  account: AdminAccount | null
  signals: AutospamSignal[]
}

export interface AutospamPage {
  data: AutospamItem[]
  meta: AdminPageMeta
  kinds: Record<AutospamKind, number>
}

export interface AutospamSettings {
  enabled: boolean
  filter: boolean
  filter_ready: boolean
  filter_active: boolean
  account_deletion: boolean
}

export interface AutospamStats {
  held: number
  held_day: number
  confirmed_month: number
  released_month: number
  accuracy: number | null
  training: {
    examples: number
    minimum: number
    last_run_at: string | null
    cooling_down: boolean
  }
  settings: AutospamSettings
}

export type AppealStatus = 'open' | 'decided'

export type AppealType = 'post.cw' | 'post.unlist' | 'post.autospam' | 'post.removed' | 'account.suspended'

export interface Appeal {
  id: string
  kind?: 'post' | 'account'
  type: AppealType | string
  decided_at: string | null
  appealed_at: string | null
  handled_at: string | null
  message: string | null
  status: AdminStatus | null
  text: string | null
  url: string | null
  gone: boolean
  account: AdminAccount | null
  member_since: string | null
  history: { decisions: number; appeals: number }
  outcome: 'approved' | 'dismissed' | null
  can_approve: boolean
  suspension?: {
    user_id: string | null
    reason: string | null
    by: string | null
    ends_at: string | null
  }
}

export interface AppealsPage {
  data: Appeal[]
  meta: AdminPageMeta
  stats: {
    open: number
    decided_month: number
    overturned_month: number
  }
}

export type MessageStatus = 'open' | 'closed' | 'all'

export interface ContactMessage {
  id: string
  account: AdminAccount | null
  email: string | null
  message: string
  wants_reply: boolean
  response: string | null
  created_at: string | null
  read_at: string | null
  responded_at: string | null
  gone: boolean
}

export interface MessagesPage {
  data: ContactMessage[]
  meta: AdminPageMeta
  stats: {
    open: number
    waiting: number
  }
  reply_from: string | null
  reply_max: number
}

export type UserFilter = 'all' | 'new' | 'staff' | 'limited' | 'suspended' | 'unverified'

export type UserSort = 'newest' | 'oldest' | 'most_posts' | 'fewest_posts' | 'most_followers' | 'fewest_followers'

export type UserSortColumn = 'posts' | 'followers' | 'joined'

export type AccountScope = 'local' | 'remote'

export type AccountContentType = 'all' | 'posts' | 'comments' | 'shares' | 'groups' | 'stories' | 'collections' | 'kits'

export type AccountContentTab = AccountContentType | 'messages'

export type AccountContentFilter = 'media' | 'reported' | 'sensitive'

export type AccountContentSince = 'day' | 'week' | 'month'

export type AccountContentKind =
  | 'post'
  | 'comment'
  | 'share'
  | 'group_post'
  | 'group_comment'
  | 'story'
  | 'collection'
  | 'kit'

export type AccountContentAction = 'remove' | 'cw' | 'uncw'

export interface AccountContentItem {
  key: string
  kind: AccountContentKind
  id: string
  text: string | null
  spoiler_text: string | null
  context: string | null
  preview: string | null
  blurhash: string | null
  media_count: number
  video: boolean
  where: string
  visibility: string
  likes: number | null
  comments: number | null
  created_at: string | null
  expires_at: string | null
  sensitive: boolean
  reports: number
  held: boolean
  removing: boolean
  actions: AccountContentAction[]
  admin_post_id: string | null
  url: string | null
  media: AdminStatusMedia[]
}

export interface AccountContentAccount {
  id: string
  user_id: string | null
  acct: string
  display_name: string
  emojis?: CustomEmoji[]
  avatar: string | null
  local: boolean
  domain: string | null
  created_at: string | null
  suspended: boolean
  open_reports: number
  protected: boolean
}

export interface AccountContentPage {
  account: AccountContentAccount
  counts: Record<AccountContentTab, number>
  data: AccountContentItem[]
  meta: { next_cursor: string | null; per_page: number }
}

export interface AccountContentParams {
  type: AccountContentType
  filters: AccountContentFilter[]
  q: string
  since: AccountContentSince | ''
}

export interface AccountContentBulkResult {
  done: number
  skipped: number
}

export interface AccountMessagePerson {
  id: string
  acct: string
  display_name: string
  emojis?: CustomEmoji[]
  avatar: string | null
  local: boolean
}

export interface AccountConversationReport {
  id: string
  reporter: string | null
  reason: string
  about_message: boolean
  created_at: string | null
}

export interface AccountConversation {
  id: string
  type: 'dm' | 'group'
  name: string | null
  participants: AccountMessagePerson[]
  participant_count: number
  messages: number
  from_account: number
  last_message_at: string | null
  state: string
  reports: AccountConversationReport[]
  unlocked_until: string | null
}

export type AccountMessageReason = 'report' | 'investigation' | 'legal'

export interface AccountMessageOpening {
  id: string
  action: 'open' | 'remove'
  actor: string | null
  reason: AccountMessageReason | null
  note: string | null
  conversation_id: string | null
  created_at: string | null
}

export interface AccountMessagesPage {
  data: AccountConversation[]
  meta: { page: number; per_page: number; has_more: boolean }
  can_read: boolean
  grant_minutes: number
  opened: AccountMessageOpening[]
}

export interface AccountDirectMessage {
  id: string
  sender_id: string
  is_author: boolean
  type: string
  text: string | null
  emojis?: CustomEmoji[]
  media: AdminStatusMedia[]
  sensitive: boolean
  created_at: string | null
  edited_at: string | null
  sender: AccountMessagePerson | null
}

export interface AccountConversationPage {
  conversation: AccountConversation
  messages: AccountDirectMessage[]
  meta: { before: string | null }
  unlocked_until: string
}

export interface AccountMessageUnlockInput {
  reason: AccountMessageReason
  report_id?: string
  note?: string
}

export type UserStatus =
  | 'active'
  | 'new'
  | 'unverified'
  | 'flagged'
  | 'limited'
  | 'suspended'
  | 'deactivated'
  | 'deleting'

export type UserAction =
  | 'suspend'
  | 'unsuspend'
  | 'update_suspension'
  | 'limit'
  | 'unlimit'
  | 'make_member'
  | 'verify_email'
  | 'password_reset'
  | 'cw'
  | 'uncw'
  | 'autolink_off'
  | 'autolink_on'
  | 'unlist'
  | 'relist'
  | 'feed_hide'
  | 'feed_show'
  | 'delete'
  | 'block_delete'

export type UserBulkAction = 'verify_email' | 'limit' | 'unlimit' | 'suspend' | 'unsuspend' | 'delete' | 'block_delete'

export interface UserBulkResult {
  done: number
  skipped: { id: string; username: string; reason: string }[]
  unblocked?: number
}

export interface SuspendInput {
  reason?: string
  note?: string
  ends_at?: string | null
  appealable?: boolean
}

export interface AdminUserRow {
  id: string
  profile_id: string | null
  username: string
  display_name: string
  emojis?: CustomEmoji[]
  avatar: string | null
  url: string | null
  posts: number
  followers: number
  following: number
  created_at: string | null
  last_active_at: string | null
  email_verified: boolean
  is_admin: boolean
  staff_roles: string[]
  member_role: MemberRoleSlug | 'parental'
  role: string
  status: UserStatus
  held: number
  open_reports: number
  network: AdminNetwork | null
}

export interface UserListParams {
  filter: UserFilter
  q: string
  page: number
  perPage?: number
  network?: string
  country?: string
  sort?: UserSort
}

export interface UserNetworkFilters {
  network: { asn: number; label: string | null } | null
  country: { code: string; name: string | null } | null
}

export type NetworkRange = '7' | '30' | '90' | 'all'

export interface NetworkRuleState {
  id: string
  status: SignupRuleStatus
  block_logins: boolean
}

export interface AdminNetworkInfo {
  asn: number
  name: string | null
  org: string | null
  label: string | null
  domain: string | null
  country_code: string | null
}

export interface AdminNetworkRow extends AdminNetworkInfo {
  total: number
  active: number
  removed: number
  last_signup_at: string | null
  rule: NetworkRuleState | null
}

export interface NetworksPage {
  data: AdminNetworkRow[]
  meta: AdminPageMeta & { total: number }
  summary: { range: NetworkRange; signups: number; unknown: number; networks: number; ip_data: boolean }
  can: { block: boolean }
}

export interface NetworkCountry {
  code: string
  name: string | null
  total: number
}

export interface AdminNetworkDetail extends AdminNetworkInfo {
  country: { code: string; name: string } | null
  known: boolean
  signups: {
    total: number
    active: number
    removed: number
    week: number
    month: number
    first_at: string | null
    last_at: string | null
  }
  series: { date: string; count: number }[]
  stopped: { signups: number; logins: number }
  countries: NetworkCountry[]
  rule: SignupRule | NetworkRuleState | null
  ip_data: boolean
  can: { block: boolean }
}

export interface UsersPage {
  data: AdminUserRow[]
  meta: AdminPageMeta & { total: number }
  filters?: UserNetworkFilters
  can?: { delete: boolean }
  stats: {
    total: number
    new_today: number
    active_month: number
    limited: number
    suspended: number
    waiting?: number
  }
}

export interface AdminUserEvent {
  type: 'created' | 'verified' | 'warning' | 'staff' | 'report' | 'appeal'
  text: string
  reason?: string
  detail?: string | null
  at: string
  actor: string | null
}

export interface AdminUserSuspension {
  since: string | null
  ends_at: string | null
  reason: string | null
  note: string | null
  appealable: boolean
  by: string | null
  deletion_requested_at: string | null
  appeal: {
    id: string
    status: 'open' | 'approved' | 'dismissed' | 'closed'
    message: string
    created_at: string | null
    handled_at: string | null
  } | null
  next_appeal_at: string | null
}

export interface AdminUserNote {
  id: string
  message: string
  author: string | null
  mine: boolean
  created_at: string | null
}

export interface AdminUserDetail extends AdminUserRow {
  email: string | null
  email_verified_at: string | null
  two_factor: boolean
  stats: { posts: number; followers: number; following: number; reports: number }
  signup: {
    ip: string | null
    country: string | null
    country_code?: string | null
    network: string | null
    asn?: number | null
    source: string
  }
  similar: { asn: number; week: number; held: number } | null
  posts_preview: {
    id: string
    url: string | null
    image: string | null
    text: string | null
    emojis?: CustomEmoji[]
    sensitive: boolean
    held: boolean
  }[]
  reports_list: {
    id: string
    reason: string
    reporter: string | null
    object: 'post' | 'account' | 'story' | 'other'
    open: boolean
    created_at: string | null
  }[]
  history: AdminUserEvent[]
  suspension: AdminUserSuspension | null
  notes: AdminUserNote[]
  flags: {
    cw: boolean
    no_autolink: boolean
    unlisted: boolean
    feed_hidden: boolean
    sensitive_profile?: SensitiveProfileLabels | null
  }
  details: { name: string; bio: string; website: string }
  roles: {
    member: MemberRoleSlug | 'parental'
    new_until: string | null
    staff: { id: string; name: string }[]
    available: { id: string; name: string }[] | null
  }
  protected: string | null
  self: boolean
  can: {
    act: boolean
    roles: boolean
    message: boolean
    delete: boolean
    block_delete: boolean
    suspend: boolean
    limit: boolean
    edit: boolean
  }
}

export type ApplicationStatus = 'open' | 'asked' | 'decided' | 'unverified'

export type ApplicationState = 'waiting' | 'replied' | 'asked' | 'approved' | 'rejected' | 'closed' | 'unverified'

export interface Application {
  id: string
  username: string | null
  email: string | null
  answer: string | null
  created_at: string | null
  email_verified: boolean
  state: ApplicationState
  decided_at: string | null
}

export interface ApplicationMessage {
  id: string
  from: 'applicant' | 'staff'
  author: string | null
  message: string
  created_at: string | null
}

export interface ApplicationDetail extends Application {
  country: string | null
  network: string | null
  invited_by: string | null
  decided_by: string | null
  thread: ApplicationMessage[]
}

export interface OnboardingStats {
  open: number
  asked: number
  unverified: number
  expired: number
  approved_month: number
  rejected_month: number
  average_wait: number | null
}

export interface ApplicationsPage {
  data: Application[]
  meta: AdminPageMeta
  stats: OnboardingStats
}

export interface OnboardingTemplate {
  id: string
  name: string
  content: string
  description?: string | null
  active?: boolean
  order?: number
}

export interface OnboardingTemplateInput {
  name: string
  description: string | null
  content: string
  active: boolean
}

export type SignupRuleType = 'ip' | 'email' | 'email_domain' | 'username' | 'asn' | 'country'

export type SignupMatchType = 'exact' | 'wildcard' | 'regex'

export type SignupRuleStatus = 'active' | 'expired' | 'disabled'

export type SignupExpiry = 'never' | '1h' | '24h' | '7d' | '30d' | '90d'

export interface SignupRule {
  id: string
  type: SignupRuleType
  match_type: SignupMatchType
  pattern: string
  label: string | null
  note: string | null
  status: SignupRuleStatus
  is_active: boolean
  block_logins: boolean
  can_block_logins: boolean
  expires_at: string | null
  hits: number
  hits_week: number
  last_hit_at: string | null
  created_by: string | null
  created_at: string | null
}

export interface SignupSummary {
  stopped_week: number
  series: { date: string; count: number }[]
  active_rules: number
  networks: { asn: number; label: string | null; allowed: number; stopped: number }[]
  ip_data: { available: boolean; updated_at: string | null; running: boolean }
  waiting?: number
  types: SignupRuleType[]
  login_types: SignupRuleType[]
  exact_types: SignupRuleType[]
  formats: ('json' | 'csv')[]
}

export interface SignupRulesPage {
  data: SignupRule[]
  meta: AdminPageMeta & { total: number }
  summary: SignupSummary
}

export interface SignupRuleFilters {
  type: SignupRuleType | 'all'
  status: SignupRuleStatus | 'all'
  q: string
}

export interface SignupRuleInput {
  type: SignupRuleType
  match_type: SignupMatchType
  patterns: string
  note: string
  expires: SignupExpiry
  block_logins: boolean
}

export interface SignupRuleCreated {
  added: number
  rules: SignupRule[]
  rejected: { pattern: string; error: string }[]
}

export interface SignupTestResult {
  blocked: boolean
  rule: SignupRule | null
  login_blocked: boolean
  network: { country: string | null; asn: number | null; asn_name: string | null } | null
}

export interface SignupImportInput {
  contents: string
  format: 'json' | 'csv' | null
  types: SignupRuleType[]
  expires: SignupExpiry | 'file'
  note: string
  dry_run: boolean
}

export interface SignupImportResult {
  added: number
  existing: number
  expired: number
  filtered: number
  invalid: string[]
  broad: string[]
  dry_run: boolean
}

export type PostFilter = 'all' | 'local' | 'remote' | 'photos' | 'videos' | 'sensitive'

export type PostAction = 'cw' | 'uncw' | 'unlist' | 'delete'

export interface AdminPostTile {
  id: string
  preview: string | null
  blurhash: string | null
  media_count: number
  video: boolean
  sensitive: boolean
  local: boolean
  acct: string | null
}

export interface AdminPostDetail {
  id: string
  url: string | null
  text: string | null
  spoiler_text: string
  emojis?: CustomEmoji[]
  sensitive: boolean
  visibility: string
  created_at: string | null
  media: AdminStatusMedia[]
  video: boolean
  local: boolean
  server: string | null
  account: AdminAccount | null
  user_id: string | null
  likes: number
  comments: number
  shares: number
  reports: number
  protected: string | null
  media_hashes: { total: number; blocked: number }
}

export interface PostsStats {
  local: number
  today: number
  remote: number | null
  sensitive_share: number | null
  caption_days: number
}

export interface PostsPage {
  data: AdminPostTile[]
  meta: { next_max_id: string | null; search: { kind: string; text: string } | null }
  stats: PostsStats
}

export type HashtagFilter = 'all' | 'trending' | 'kept' | 'sensitive' | 'hidden'

export type HashtagSort = 'posts' | 'newest' | 'name'

export interface AdminHashtag {
  id: string
  name: string
  slug: string
  url: string
  posts: number
  week: number[]
  created_at: string | null
  can_trend: boolean
  can_search: boolean
  is_nsfw: boolean
  is_banned: boolean
}

export interface HashtagsPage {
  data: AdminHashtag[]
  meta: AdminPageMeta
  stats: { total: number; week: number; kept: number; sensitive: number; hidden: number }
  trending: { id: string; name: string; posts: number; url: string }[]
}

export type HashtagFlags = Partial<Pick<AdminHashtag, 'can_trend' | 'can_search' | 'is_nsfw' | 'is_banned'>>

export type EmojiFilter = 'all' | 'hidden' | 'remote'

export interface AdminEmoji {
  id: string
  shortcode: string
  url: string | null
  local: boolean
  domain: string | null
  enabled: boolean
  category: { id: string; name: string } | null
  copied_from: string | null
  created_at: string | null
  file: EmojiFile | null
}

export interface EmojiFile {
  cloud: boolean
  size: number | null
  width: number | null
  height: number | null
  original_size: number | null
  type: string | null
  shared_with: string[]
}

export interface EmojiLimits {
  limit: number
  ceiling: number
  intake: number
  limits: number[]
  shrink: boolean
  shrink_remote: boolean
  shrink_size: number
  sizes: number[]
  webp_local: boolean
}

export type EmojiStorageAction = 'scan' | 'move' | 'merge' | 'clear' | 'remove' | 'webp'

export interface EmojiStorageSide {
  files: number
  files_here: number
  emoji: number
}

export interface EmojiStorageServer {
  domain: string
  emoji: number
  bytes: number
}

export interface EmojiStorageRun {
  action: EmojiStorageAction
  params: { to?: 'cloud' | 'local'; scope?: 'local' | 'all' | 'remote'; domains?: string[] }
  state: 'running' | 'done' | 'failed'
  total: number
  done: number
  failed: number
  kept: number
  failed_names: string[]
  started_at: string
  finished_at: string | null
  delete_at: string | null
}

export interface EmojiStorage {
  summary: {
    emoji: number
    files: number
    bytes: number
    local: EmojiStorageSide
    cloud: EmojiStorageSide
    unscanned: number
    duplicates: { groups: number; files: number; bytes: number }
    not_webp: { remote: number; all: number }
    remote: { emoji: number; servers: number; list: EmojiStorageServer[] }
  }
  run: EmojiStorageRun | null
  settings: EmojiLimits
  cloud_ready: boolean
  target: 'cloud' | 'local'
  can_edit_limits: boolean
  grace_hours: number
}

export interface EmojiCategory {
  id: string
  name: string
  count: number
}

export interface EmojiPage {
  data: AdminEmoji[]
  meta: AdminPageMeta
  stats: { local: number; hidden: number; remote: number; servers: number }
  categories: EmojiCategory[]
  settings: { enabled: boolean; can_toggle: boolean; max_size: number; types: string[]; storage: EmojiLimits }
}

export interface RemoteEmoji {
  shortcode: string
  url: string
  category: string | null
  exists: boolean
}

export interface RemoteEmojiList {
  domain: string
  total: number
  data: RemoteEmoji[]
}

export type StoryFilter = 'all' | 'local' | 'remote'

export interface AdminStory {
  id: string
  type: 'photo' | 'video'
  src: string | null
  local: boolean
  account: { id: string; acct: string | null; avatar: string | null; user_id: string | null }
  views: number
  position: number
  count: number
  created_at: string | null
  expires_at: string | null
}

export interface StorySettings {
  enabled: boolean
  federation: boolean
  replies: boolean
  max_video_seconds: number
  max_per_day: number
  video_limits: number[]
}

export interface StoriesPage {
  data: AdminStory[]
  meta: AdminPageMeta
  stats: {
    live: number
    accounts: number
    posted_today: number
    video_share: number | null
    views_today: number
    storage: number
  }
  settings: StorySettings
}

export type GroupFilter = 'all' | 'public' | 'local' | 'private' | 'federated' | 'flagged' | 'reported'

export type RemoteGroupFilter = 'all' | 'lemmy' | 'piefed' | 'mbin' | 'other' | 'flagged'

export type GroupScope = 'local' | 'remote'

export type GroupAction = 'hide' | 'show' | 'suspend' | 'unsuspend' | 'sync' | 'remove' | 'images'

export type GroupImageStorage = 'off' | 'local' | 'cloud'

export type GroupImageKeepDays = 0 | 30 | 90 | 365

export interface GroupImageStats {
  count: number
  bytes: number
  failed: number
  state: 'copying' | 'clearing' | null
}

export type GroupBusyLevel = 'fewer' | 'normal' | 'more'

export type GroupCreateMode = 'everyone' | 'established' | 'staff' | 'nobody'

export interface AdminGroup {
  id: string
  name: string
  url: string
  avatar: string | null
  founder: { acct: string | null; user_id: string | null } | null
  membership: 'public' | 'local' | 'private'
  members: number
  week: number
  reports: number
  status: 'active' | 'hidden' | 'suspended' | 'removing'
  created_at: string | null
  remote?: {
    acct: string | null
    host: string
    software: string | null
    url: string | null
    members_there: number | null
    synced_at: string | null
  } | null
  handle?: string | null
}

export interface GroupSettings {
  enabled: boolean
  federation: boolean
  federation_remote: boolean
  activitypub: boolean
  create_mode: GroupCreateMode
  create_max: number
  member_max: number
  established_days: number
  private_software: string[]
  busy_level: GroupBusyLevel
  milestones: boolean
  images_storage: GroupImageStorage
  images_avatars: boolean
  images_photos: boolean
  images_links: boolean
  images_keep_days: GroupImageKeepDays
  cloud_ready: boolean
  images: GroupImageStats
}

export type GroupSettingsInput = Omit<GroupSettings, 'established_days' | 'activitypub' | 'cloud_ready' | 'images'>

export interface GroupsPage {
  data: AdminGroup[]
  meta: AdminPageMeta
  stats: {
    total: number
    week: number
    active: number
    interactions: number
    closed: number
    closed_share: number
    reported: number
    remote: number
    remote_people: number
  }
  settings: GroupSettings
}

export type StarterKitFilter = 'all' | 'remote' | 'picked' | 'sensitive' | 'hidden' | 'reported'

export type StarterKitAction =
  | 'hide'
  | 'show'
  | 'sensitive'
  | 'unsensitive'
  | 'remove'
  | 'pick'
  | 'unpick'
  | 'block_server'

export type StarterKitCreateMode = 'everyone' | 'established' | 'staff' | 'nobody'

export interface AdminStarterKit {
  id: string
  name: string
  url: string
  owner: { id: string; acct: string | null; avatar: string | null; user_id: string | null } | null
  language: string | null
  topic: string | null
  people: number
  declined: number
  follows: number
  reports: number
  picked: boolean
  sensitive: boolean
  sensitive_by_staff: boolean
  hidden: boolean
  hidden_at: string | null
  discoverable: boolean
  remote: boolean
  domain: string | null
  remote_url: string | null
  opens: number
  server_blocked: boolean
  created_at: string | null
}

export interface StarterKitSettings {
  enabled: boolean
  remote: boolean
  blocked_servers: string[]
  create_mode: StarterKitCreateMode
  established_days: number
  max_per_account: number
  max_items: number
  items_ceiling: number
}

export type StarterKitSettingsInput = Pick<
  StarterKitSettings,
  'enabled' | 'remote' | 'create_mode' | 'max_per_account' | 'max_items'
>

export interface StarterKitPick {
  id: string
  name: string
  owner: string | null
  people: number
  blocked: string | null
}

export interface StarterKitReportEntry {
  id: string
  type: string
  label: string
  note: string | null
  created_at: string | null
  reporter: { id: string; acct: string | null; avatar: string | null; user_id: string | null } | null
}

export interface StarterKitReports {
  kit: AdminStarterKit
  reasons: { type: string; label: string; count: number }[]
  reports: StarterKitReportEntry[]
}

export interface StarterKitsPage {
  data: AdminStarterKit[]
  picks: StarterKitPick[]
  meta: AdminPageMeta
  stats: {
    total: number
    week: number
    people: number
    declined: number
    follows: number
    follows_week: number
    hidden: number
    sensitive: number
    reported: number
    open_reports: number
    remote: number
  }
  settings: StarterKitSettings
}

export type ServerFilter = 'all' | 'healthy' | 'paused' | 'limited' | 'blocked' | 'allowed'

export type ServerState = 'healthy' | 'failing' | 'retrying' | 'paused' | 'stopped' | 'limited' | 'blocked'

export type DeliveryState = 'closed' | 'failing' | 'open' | 'half_open' | 'failed'

export interface ServerDelivery {
  state: DeliveryState
  failures: number
  down_since: string | null
  next_attempt_at: string | null
  failed_at: string | null
}

export interface AdminServer {
  id: string
  domain: string
  software: string | null
  known: number
  follows: number
  last_seen_at: string | null
  blocked: boolean
  unlisted: boolean
  sensitive: boolean
  allowed: boolean
  allow_subdomains: boolean
  state: ServerState
  delivery: ServerDelivery
}

export interface BreakerSettings {
  threshold: number
  max_backoff: number
  fail_after_days: number
}

export interface ServerDetail extends AdminServer {
  name: string | null
  url: string
  notes: string
  first_seen_at: string | null
  nodeinfo_at: string | null
  manually_added: boolean
  followers: number
  moderated: number
  breaker: BreakerSettings
  last_error: string | null
}

export interface ServersPage {
  data: AdminServer[]
  meta: AdminPageMeta
  stats: {
    known: number
    week: number
    active: number
    healthy: number
    paused: number
    limited: number
    blocked: number
    allowed: number
    software: { name: string; count: number }[]
    software_total: number
  }
  backlog: { queue: string; size: number | null; oldest_at: string | null }
  breaker: BreakerSettings
}

export interface ServerRestrictions {
  blocked: boolean
  unlisted: boolean
  sensitive: boolean
}

export interface ServerAccess {
  allowed: boolean
  subdomains: boolean
}

export interface ServerUpdate extends Partial<ServerRestrictions>, Partial<ServerAccess> {
  notes?: string | null
}

export interface IslandState {
  enabled: boolean
  federating: boolean
  managed: boolean
  allowed: number
  followers: { accounts: number; servers: number }
  following: { accounts: number; servers: number }
  seed: { servers: number; sample: { domain: string; accounts: number }[] }
  seeded?: number
}

export interface AllowServersResult {
  allowed: string[]
  updated: string[]
  already: string[]
  blocked: string[]
  local: string[]
  invalid: string[]
}

export interface BlocklistEntry extends ServerRestrictions {
  domain: string
  note: string | null
  status: 'new' | 'changed' | 'same'
}

export interface BlocklistPreview {
  format: 'pixelfed' | 'mastodon' | 'list'
  total: number
  skipped: number
  truncated: boolean
  counts: { new: number; changed: number; same: number }
  entries: BlocklistEntry[]
}

export interface BlocklistImportResult {
  created: number
  updated: number
  skipped: number
}

export type ModeratedFilter = 'all' | 'blocked' | 'sensitive' | 'unlisted'

export interface ModeratedProfile {
  id: string
  url: string | null
  domain: string | null
  acct: string | null
  name: string | null
  emojis?: CustomEmoji[]
  avatar: string | null
  profile_id: string | null
  removed: boolean
  note: string | null
  blocked: boolean
  sensitive: boolean
  unlisted: boolean
  sensitive_profile?: SensitiveProfileLabels | null
  created_at: string | null
}

export interface ModeratedProfileRules {
  blocked: boolean
  sensitive: boolean
  unlisted: boolean
  note?: string | null
  sensitive_profile?: boolean
  labels?: SensitiveLabel[]
  label_note?: string | null
}

export interface ModeratedProfilesPage {
  data: ModeratedProfile[]
  meta: AdminPageMeta
  counts: Record<ModeratedFilter, number>
}

export type DeliveryReason = 'timeout' | 'refused' | 'dns' | 'tls' | 'gone' | 'server' | 'rejected' | 'other'

export interface DeliverySettings extends BreakerSettings {
  options: { max_backoff: number[]; fail_after_days: number[] }
}

export interface PausedServer {
  id: string
  domain: string
  state: DeliveryState
  failures: number
  last_error: string | null
  down_since: string | null
  next_attempt_at: string | null
  gives_up_at: string | null
  failed_at: string | null
}

export interface DeliveryPage {
  hour: {
    steps: { at: string; delivered: number; failed: number }[]
    delivered: number
    failed: number
    reasons: Record<DeliveryReason, number>
  }
  backlog: ServersPage['backlog']
  settings: DeliverySettings
  paused: PausedServer[]
  paused_total: number
  meta: AdminPageMeta
}

export type DirectoryState = 'not_listed' | 'submitted' | 'pending' | 'listed' | 'updating' | 'removing'

export type DirectorySignups = 'open' | 'approval' | 'closed'

export interface DirectoryListing {
  summary: string
  topics: string[]
  languages: string[]
  location: string | null
  contact_email: string | null
  admin: string | null
  privacy_pledge: boolean
  show_users: boolean
  show_registration: boolean
  posts: string[]
}

export interface DirectoryPost {
  id: string
  preview: string | null
  acct: string | null
  likes: number
  url: string | null
}

export interface DirectoryTestimonial {
  profile_id: string
  username: string
  name: string | null
  emojis?: CustomEmoji[]
  avatar: string | null
  body: string
}

export interface DirectoryCheck {
  key: string
  label: string
  ok: boolean
  value: string
}

export interface DirectoryPage {
  domain: string
  version: string
  listing: DirectoryListing
  banner: string | null
  posts: DirectoryPost[]
  testimonials: DirectoryTestimonial[]
  options: {
    topics: string[]
    max_topics: number
    max_languages: number
    min_posts: number
    max_posts: number
    max_testimonials: number
    languages: { code: string; name: string }[]
    countries: string[]
    admins: { id: string; username: string; avatar: string | null }[]
  }
  facts: { people: number; signups: DirectorySignups; rules: number }
  checks: DirectoryCheck[]
  eligible: boolean
  status: { state: DirectoryState; submitted: boolean; synced_at: string | null }
}

export type RegistrationModeSetting = 'open' | 'approval' | 'closed'

export type CaptchaDriver = 'hcaptcha' | 'turnstile' | 'cap'

export type CaptchaPlace =
  | 'login'
  | 'register'
  | 'forgot_password'
  | 'password_reset'
  | 'forgot_email'
  | 'curated_register'

export interface SettingsGeneral {
  name: string
  short_description: string
  description: string
  contact_email: string
  admin: string | null
  show_directory: boolean
  restricted: boolean
  rules: string[]
}

export interface SettingsCaptcha {
  enabled: boolean
  driver: CaptchaDriver
  places: CaptchaPlace[]
  hcaptcha_sitekey: string
  hcaptcha_secret: string
  turnstile_sitekey: string
  turnstile_secret: string
  cap_endpoint: string
  cap_sitekey: string
  cap_secret: string
}

export interface SettingsRegistration {
  mode: RegistrationModeSetting
  email_verification: boolean
  min_age: number
  app_signup: boolean
  app_signup_attempts: number
  app_signup_decay: number
  app_confirm_attempts: number
  app_confirm_decay: number
  captcha: SettingsCaptcha
}

export interface SettingsMedia {
  max_photo_size: number
  max_album_length: number
  max_album_videos: number
  max_caption_length: number
  max_altext_length: number
  media_types: string[]
  image_quality: number
  optimize_image: boolean
  camera_details: 'shown' | 'optin' | 'off'
  optimize_video: boolean
  post_embeds: boolean
  profile_embeds: boolean
  gifs: boolean
  klipy_key: string
}

export interface SettingsAppearance {
  static_header: boolean
  static_header_locked: boolean
}

export interface SettingsFederation {
  activitypub: boolean
  authorized_fetch: boolean
  island?: boolean
  backfill_replies: boolean
  backfill_profiles: boolean
  migration: boolean
  alt_text: boolean
  translation: boolean
  translation_source: 'server' | 'mozilla'
}

export interface SettingsModeration {
  max_user_blocks: number
  max_user_mutes: number
  max_domain_blocks: number
  autofollow: boolean
  autofollow_accounts: string[]
}

export interface SettingsEmail {
  mailer: string
  host: string
  port: number | null
  encryption: string
  from_address: string
  from_name: string
}

export interface SettingsCloud {
  key: string
  secret: string
  region: string
  bucket: string
  visibility: 'public' | 'private'
  endpoint: string
  url: string
  path_style: boolean
}

export interface SettingsStorage {
  primary: 'local' | 'cloud'
  cloud_disk: string
  cloud_ready: boolean
  source: 'env' | 'settings' | null
  env_ready: boolean
  cloud: SettingsCloud
  enforce_limit: boolean
  max_account_size: number
}

export interface SettingsAdvanced {
  oauth: boolean
  instagram_import: boolean
  year_review: boolean
  custom_css: string
  show_custom_css: boolean
}

export interface SettingsLanding {
  layout: LandingLayoutKey
  layouts: LandingLayouts
  min_likes: number
  creators: string[]
}

export interface LandingCreatorRow {
  id: string
  username: string
  display_name: string
  emojis?: CustomEmoji[]
  avatar: string | null
  posts: number
  problem: string | null
}

export interface SettingsEmails {
  digest: boolean
  inactive: boolean
  daily_limit: number
}

export type BrandLevel = 'buttons' | 'panels' | 'full'

export type BrandTile = 'favicon' | 'app' | 'link' | 'email' | 'wide' | 'banner' | 'login' | 'avatar'

export type BrandSlot = 'logo' | 'logo_dark' | 'icon' | 'icon_dark' | BrandTile

export interface SettingsBranding {
  logo: BrandLogoStyle
  color: string
  level: BrandLevel
  login_layout: 'side' | 'behind'
}

export interface AdminBrand {
  images: Record<Exclude<BrandSlot, 'icon' | 'icon_dark'>, string | null>
  round: { logo: boolean; logo_dark: boolean }
  tones: Record<string, number>
  icon_key: string | null
  icon_stale: boolean
  cloud: { ready: boolean; on: boolean; host: string | null; slots: BrandSlot[] }
  css: string
  page: Brand
}

export interface BrandUpdate {
  brand: AdminBrand
  banner: string | null
  warning: string | null
}

interface BrandScheme {
  page: Record<string, string>
  bar: Record<string, string> | null
}

export interface BrandColorPreview {
  color: string
  levels: Record<BrandLevel, { light: BrandScheme; dark: BrandScheme }>
  text: 'light' | 'dark'
  outlined: boolean
  red: boolean
}

export interface AdminSettings {
  banner: string | null
  branding: SettingsBranding
  brand: AdminBrand
  general: SettingsGeneral
  appearance: SettingsAppearance
  landing: SettingsLanding
  registration: SettingsRegistration
  media: SettingsMedia
  federation: SettingsFederation
  moderation: SettingsModeration
  email: SettingsEmail
  emails: SettingsEmails
  storage: SettingsStorage
  advanced: SettingsAdvanced
  options: {
    admins: { profile_id: string; username: string; avatar: string | null }[]
    suggested_rules: string[]
    media_types: string[]
    captcha_drivers: CaptchaDriver[]
    captcha_places: CaptchaPlace[]
    max_rules: number
    max_autofollow: number
    domain: string
    creators: LandingCreatorRow[]
    max_creators: number
    mosaic_minimum: number
  }
  changed?: number
}

export type SettingsSection =
  | 'general'
  | 'landing'
  | 'branding'
  | 'appearance'
  | 'registration'
  | 'media'
  | 'federation'
  | 'moderation'
  | 'email'
  | 'storage'
  | 'advanced'

export type SettingsUpdate = Partial<{
  general: Partial<SettingsGeneral>
  branding: Partial<SettingsBranding>
  appearance: Partial<SettingsAppearance>
  landing: Partial<SettingsLanding>
  registration: Partial<SettingsRegistration>
  media: Partial<SettingsMedia>
  federation: Partial<SettingsFederation>
  moderation: Partial<SettingsModeration>
  emails: Partial<SettingsEmails>
  storage: Partial<Omit<SettingsStorage, 'cloud_disk' | 'cloud_ready' | 'env_ready'>>
  advanced: Partial<SettingsAdvanced>
}>

export type SitePageKey = 'terms' | 'privacy' | 'community-guidelines' | 'legal-notice'

export type SitePageStatus = 'custom' | 'off' | 'default' | 'none'

export interface AdminSitePage {
  key: SitePageKey
  path: string
  url: string
  default_title: string
  title: string
  content: string
  status: SitePageStatus
  has_default: boolean
  updated_at: string | null
}

export type NewsroomState = 'draft' | 'scheduled' | 'live' | 'archived'

export interface NewsroomPost {
  id: string
  title: string
  summary: string
  body?: string
  state: NewsroomState
  show_timeline: boolean
  notify: boolean
  notified_at: string | null
  auth_only: boolean
  published_at: string | null
  updated_at: string | null
  url: string | null
  seen: number
}

export interface NewsroomPage {
  data: NewsroomPost[]
  meta: AdminPageMeta
  stats: {
    live: NewsroomPost | null
    active: number
    drafts: number
    last_draft_at: string | null
    scheduled: number
    next_at: string | null
  }
  domain: string
  banner_style?: AnnouncementStyle
}

export interface NewsroomInput {
  title: string
  summary: string
  body: string
  show_timeline: boolean
  notify: boolean
  auth_only: boolean
  state: 'draft' | 'publish'
  publish_at: string | null
}

export type NewsroomAction = 'unpublish' | 'archive' | 'unarchive'

export type AdminAppStatus = 'approved' | 'pending' | 'revoked' | 'builtin'

export type AdminAppFilter = 'all' | 'week' | 'unused' | 'pending' | 'revoked'

export type AdminAppAction = 'approve' | 'revoke' | 'restore'

export interface AdminApp {
  id: string
  name: string
  website: string | null
  redirects: string[]
  status: AdminAppStatus
  scopes: string[]
  people: number
  week_people: number
  clients: number
  last_used_at: string | null
  created_at: string | null
  reviewed_at: string | null
  owner: { id: string; username: string } | null
}

export interface AdminAppSettings {
  open: boolean
  review: boolean
}

export interface AdminAppsPage {
  data: AdminApp[]
  meta: AdminPageMeta
  stats: {
    registered: number
    new_week: number
    sessions: number | null
    sessions_at: string | null
    active_week: number
    pending: number
    top: { id: string; name: string; people: number; share: number }[]
  }
  settings: AdminAppSettings
}

export type QueueState = 'ok' | 'slow' | 'failing'

export interface AdminQueue {
  name: string
  waiting: number
  per_minute: number
  wait: number | null
  processes: number | null
  failed_hour: number
  state: QueueState
}

export interface AdminFailedJob {
  id: string
  uuid: string | null
  job: string
  queue: string
  error: string
  trace: string
  attempts: number | null
  failed_at: string
}

export interface AdminQueuesPage {
  series: { at: string; done: number; failed: number }[]
  per_minute: number | null
  failed_hour: number
  failed_total: number
  failed_queues: Record<string, number>
  workers: {
    horizon: boolean
    status: 'running' | 'paused' | 'stopped' | 'unknown'
    processes: number
    supervisors: number
    paused: number
  }
  queues: AdminQueue[]
  failed: {
    data: AdminFailedJob[]
    meta: AdminPageMeta & { queue: string | null }
  }
}

export type DiagnosticState = 'ok' | 'warn' | 'bad' | 'info'

export interface DiagnosticCheck {
  key: string
  label: string
  value: string
  state: DiagnosticState
  hint: string | null
  action: string | null
}

export interface AdminDiagnostics {
  checked_at: string
  groups: { key: string; name: string; checks: DiagnosticCheck[] }[]
  version: {
    current: string
    commit: string | null
    latest: string | null
    latest_url: string | null
    latest_at: string | null
    running_latest: boolean | null
  }
  deploy: { at: string | null }
  config: [string, string, string][]
}

export interface EmailCheck {
  id: string
  profile_id: string
  username: string
  avatar: string | null
  email: string | null
  posts: number
  created_at: string | null
}

export interface EmailChecksPage {
  data: EmailCheck[]
  ignored: number
}

export interface FeedFilter {
  id: string
  profile_id: string
  user_id: string | null
  acct: string
  avatar: string | null
  local: boolean
  note: string | null
  created_at: string | null
}

export interface UserDetailsInput {
  name: string
  email: string | null
  bio: string
  website: string
}

export interface AdminInvite {
  id: string
  name: string
  message: string | null
  url: string
  uses: number
  max_uses: number | null
  skip_email_verification: boolean
  expires_at: string | null
  active: boolean
  created_at: string | null
  used_by: { user_id: string | null; username: string }[]
  emailed?: boolean
}

export interface AdminInvitesPage {
  data: AdminInvite[]
  meta: AdminPageMeta
  enabled: boolean
  registration_open: boolean
}

export interface InviteInput {
  name: string
  message: string | null
  max_uses: number
  expires_in: number
  skip_email_verification: boolean
  email: string | null
}

export interface IpDataset {
  id: string
  type: 'country' | 'asn'
  label: string
  status: 'pending' | 'importing' | 'active' | 'replaced' | 'failed' | 'cancelled'
  source_name: string | null
  source_size: number | null
  progress: number
  rows_imported: number | null
  rows_estimated: number | null
  networks_v4: number | null
  networks_v6: number | null
  entities: number | null
  error: string | null
  duration: number | null
  started_at: string | null
  finished_at: string | null
  activated_at: string | null
  created_at: string | null
  by?: string | null
}

export interface IpDataPage {
  datasets: { type: 'country' | 'asn'; active: IpDataset | null; running: IpDataset | null }[]
  available: boolean
  history: IpDataset[]
  top_networks: { value: number; label: string | null; total: number; removed: number }[]
  chunk_size: number
  chunk_min: number
  max_upload: number
  zip: boolean
  columns: string
  attribution: string
}

export interface IpLookup {
  ip: string
  result: {
    ip: string
    country: { code: string; name: string; continent: string | null; network: string } | null
    asn: {
      number: number
      name: string | null
      org: string | null
      domain: string | null
      country: string | null
      network: string
    } | null
  } | null
  signups: number
}

export interface AutospamWord {
  id: string
  token: string
  category: 'spam' | 'ham'
  weight: number
  note: string | null
  active: boolean
  created_at: string | null
}

export type AutospamWordInput = Omit<AutospamWord, 'id' | 'created_at'>

export interface DiscoverCategory {
  id: string
  name: string
  slug: string
  active: boolean
  order: number
  cover: string | null
  cover_post_id: string | null
  hashtags: string[]
  url: string
}

export interface DiscoverCategoryInput {
  name: string
  active: boolean
  cover: string | null
  hashtags: string[]
}

export interface BlockedMedia {
  id: string
  hash: string
  name: string | null
  note: string | null
  active: boolean
  by: string | null
  post_id: string | null
  created_at: string | null
}

export interface BlockedMediaPage {
  data: BlockedMedia[]
  meta: AdminPageMeta
  total: number
}

export interface BlockedMediaInput {
  hash: string
  name: string | null
  note: string | null
}

export type RemoteAccountFilter = 'all' | 'rules' | 'filtered' | 'reported' | 'new'

export type RemoteAccountAction = 'feed_hide' | 'feed_show' | 'refresh' | 'remove'

export interface RemoteAccountRule {
  id: string
  blocked: boolean
  sensitive: boolean
  unlisted: boolean
  note: string | null
}

export interface RemoteAccountRow {
  id: string
  acct: string
  display_name: string
  emojis?: CustomEmoji[]
  avatar: string | null
  domain: string
  url: string | null
  posts: number
  followers: number
  following: number
  first_seen_at: string | null
  last_post_at: string | null
  rule: RemoteAccountRule | null
  sensitive_profile?: SensitiveProfileLabels | null
  feed_hidden: boolean
  open_reports: number
}

export interface RemoteAccountsPage {
  data: RemoteAccountRow[]
  meta: AdminPageMeta
  stats: { total: number; new: number; rules: number; filtered: number; reported: number }
}

export interface RemoteAccountDetail extends RemoteAccountRow {
  bio: string | null
  website: string | null
  last_fetched_at: string | null
  moved_to: string | null
  server: { domain: string; software: string | null; blocked: boolean; limited: boolean }
  local: { followers: number; following: number }
  posts_preview: AdminUserDetail['posts_preview']
  reports_list: AdminUserDetail['reports_list']
  history: AdminUserEvent[]
  can: { act: boolean; rules: boolean; refresh: boolean }
}

export interface AdminDiscoverHidden {
  account: Account
  hidden_by: number
  not_interested: number
  show_fewer: number
  new: boolean
  remote: boolean
  removal_id: string | null
}

export interface AdminDiscoverSettings {
  public: boolean
  remote: boolean
  personalize: boolean
  window_days: number
  windows: number[]
  editable: boolean
}

export interface AdminDiscoverOverview {
  lists: {
    built_at: string | null
    every_minutes: number
    for_you: number
    trending: number
    categories: number
    category_posts: number
  }
  people: { personalizing: number; turned_off: number; getting_picks: number }
  hides: { not_interested: number; show_fewer: number }
  removed: { posts: number; accounts: number }
  hidden: AdminDiscoverHidden[]
  settings: AdminDiscoverSettings
}

export type AdminDiscoverRemovalKind = 'post' | 'account'

export interface AdminDiscoverRemoval {
  id: string
  kind: AdminDiscoverRemovalKind
  target_id: string
  note: string | null
  created_at: string | null
  post: { id: string; url: string | null; preview_url: string | null } | null
  account: Account | null
  removed_by: Account | null
}

export interface AdminDiscoverRemovalsPage {
  data: AdminDiscoverRemoval[]
  meta: { page: number; has_more: boolean }
}

export interface AdminDiscoverPreview {
  data: Status[]
  meta: { next_cursor: string | null; feed: string }
  categories: { slug: string; name: string }[]
}

export type AdminPlaceTab = 'review' | 'community' | 'official' | 'all' | 'suggestions'

export type AdminPlaceStatus = 'approved' | 'pending' | 'hidden' | 'merged'

export interface AdminPlaceMini {
  id: string
  name: string
  state: string | null
  country: string
  source: 'official' | 'community'
  status: AdminPlaceStatus
}

export interface AdminPlace extends AdminPlaceMini {
  country_code: string | null
  admin1_code: string | null
  approximate: boolean
  lat: number | null
  lng: number | null
  url: string
  created_by: AdminAccount | null
  posts: number
  created_at: string | null
  looks_like: AdminPlaceMini | null
}

export interface AdminPlaceDetail extends AdminPlace {
  aliases: string[]
  lookalikes: AdminPlaceMini[]
  suggestions: number
  reviewed_at: string | null
}

export interface AdminPlaceSuggestion {
  id: string
  place: AdminPlaceMini | null
  by: AdminAccount | null
  name: string | null
  country_code: string | null
  country: string | null
  admin1_code: string | null
  state: string | null
  note: string | null
  created_at: string | null
}

export interface AdminPlaceCounts {
  review: number
  community: number
  suggestions: number
}

export interface AdminPlacesPage {
  data: AdminPlace[]
  meta: AdminPageMeta
  counts: AdminPlaceCounts
}

export interface AdminPlaceSuggestionsPage {
  data: AdminPlaceSuggestion[]
  meta: AdminPageMeta
  counts: AdminPlaceCounts
}

export interface AdminPlaceChanges {
  name?: string
  country_code?: string
  admin1_code?: string | null
  lat?: number | null
  lng?: number | null
}
