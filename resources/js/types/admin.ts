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
