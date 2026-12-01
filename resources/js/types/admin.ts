export type StaffArea =
  | 'reports'
  | 'autospam'
  | 'appeals'
  | 'messages'
  | 'users.view'
  | 'users.act'
  | 'onboarding'
  | 'signups'
  | 'posts'
  | 'stories'
  | 'groups'
  | 'hashtags'
  | 'emoji'
  | 'servers'
  | 'delivery'
  | 'directory'
  | 'pages'
  | 'newsroom'
  | 'apps'
  | 'queues'

export type AdminArea = StaffArea | 'settings' | 'roles' | 'diagnostics'

export type AdminCountKey = 'reports' | 'autospam' | 'appeals' | 'messages' | 'onboarding' | 'email'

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
  people?: {
    total: number
    today: number
    week: number
    active: number
    series: { date: string; count: number }[]
  }
  posts?: {
    total: number
    today: number
  }
  servers?: {
    known: number
    paused: number
  }
  networks?: {
    total: number
    items: { asn: number; label: string | null; count: number; share: number }[]
  }
  signups?: {
    stopped: number
    rules: { id: string; type: string; match_type: string; pattern: string; hits: number }[]
  }
  queues?: {
    per_minute: number | null
    failed: number
  }
  storage?: {
    local: number | null
    remote: number | null
  }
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
  'post' | 'stories' | 'links' | 'public' | 'comment' | 'like' | 'follow' | 'dm' | 'discover' | 'trending'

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
    avatar: string | null
    local: boolean
    url: string | null
  }[]
  posts: {
    id: string
    acct: string
    text: string
    preview: string | null
    url: string | null
  }[]
  servers: {
    id: string
    domain: string
    software: string | null
    user_count: number | null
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
  preview: { text: string | null; image: string | null; sensitive: boolean }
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
  direct_message?: { id: string; text: string | null; media: { url?: string; preview_url?: string }[] } | null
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
  'spam' | 'not_spam' | 'spam_account' | 'not_spam_account' | 'delete_account' | 'block_delete_account'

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

export type AppealType = 'post.cw' | 'post.unlist' | 'post.autospam' | 'post.removed'

export interface Appeal {
  id: string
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

export type UserStatus =
  'active' | 'new' | 'unverified' | 'flagged' | 'limited' | 'suspended' | 'deactivated' | 'deleting'

export type UserAction =
  | 'suspend'
  | 'unsuspend'
  | 'limit'
  | 'unlimit'
  | 'verify_email'
  | 'password_reset'
  | 'cw'
  | 'uncw'
  | 'autolink_off'
  | 'autolink_on'
  | 'unlist'
  | 'relist'
  | 'delete'
  | 'block_delete'

export type UserBulkAction = 'verify_email' | 'limit' | 'unlimit' | 'suspend' | 'unsuspend'

export interface AdminUserRow {
  id: string
  profile_id: string | null
  username: string
  display_name: string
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

export interface UsersPage {
  data: AdminUserRow[]
  meta: AdminPageMeta & { total: number }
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
  type: 'created' | 'verified' | 'warning' | 'staff' | 'report'
  text: string
  reason?: string
  at: string
  actor: string | null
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
  signup: { ip: string | null; country: string | null; network: string | null; source: string }
  similar: { asn: number; week: number; held: number } | null
  posts_preview: {
    id: string
    url: string | null
    image: string | null
    text: string | null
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
  notes: AdminUserNote[]
  flags: { cw: boolean; no_autolink: boolean; unlisted: boolean }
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

export type ApplicationState = 'waiting' | 'replied' | 'asked' | 'approved' | 'rejected' | 'unverified'

export interface Application {
  id: string
  username: string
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

export type PostAction = 'cw' | 'uncw' | 'delete'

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
  settings: { enabled: boolean; can_toggle: boolean; max_size: number; types: string[] }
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

export type GroupFilter = 'all' | 'public' | 'local' | 'private' | 'flagged' | 'reported'

export type GroupAction = 'hide' | 'show' | 'suspend' | 'unsuspend'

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
  status: 'active' | 'hidden' | 'suspended'
  created_at: string | null
}

export interface GroupSettings {
  enabled: boolean
  federation: boolean
  create_mode: GroupCreateMode
  create_max: number
  member_max: number
  established_days: number
}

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
  }
  settings: GroupSettings
}

export type ServerFilter = 'all' | 'healthy' | 'paused' | 'limited' | 'blocked'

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

export interface ServerUpdate extends Partial<ServerRestrictions> {
  notes?: string | null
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
  avatar: string | null
  profile_id: string | null
  removed: boolean
  note: string | null
  blocked: boolean
  sensitive: boolean
  unlisted: boolean
  created_at: string | null
}

export interface ModeratedProfileRules {
  blocked: boolean
  sensitive: boolean
  unlisted: boolean
  note?: string | null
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
