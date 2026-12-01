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

export interface StaffRoles {
  roles: StaffRole[]
  admins: StaffMember[]
  areas: StaffArea[]
  admin_areas: AdminArea[]
}

export interface StaffRoleInput {
  name?: string
  description?: string | null
  permissions?: StaffArea[]
}

export interface AdminSearchResults {
  accounts: {
    id: string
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
