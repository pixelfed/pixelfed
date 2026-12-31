import type { BrandPicture } from '@/lib/brand'
import type {
  AdminArea,
  AdminBrand,
  AdminCountKey,
  AdminSession,
  Application,
  ApplicationStatus,
  AutospamSignal,
  MemberCapability,
  ReportAction,
  ReportKind,
  ReportSource,
  ServerState,
  SignupExpiry,
  SignupMatchType,
  SignupRule,
  SignupRuleType,
  StaffArea,
  UserAction,
  UserSort,
  UserSortColumn,
  UserStatus,
  SettingsSection,
} from '@/types/admin'
import type { IconName } from '@/utils/ionicons'

export interface AdminNavItem {
  key: string
  label: string
  icon: IconName
  area: AdminArea
  route?: string
  legacy?: string | ((session: AdminSession) => string)
  count?: AdminCountKey
}

export interface AdminNavSection {
  label: string
  items: AdminNavItem[]
}

export const ADMIN_NAV: AdminNavSection[] = [
  {
    label: '',
    items: [{ key: 'overview', label: 'Overview', icon: 'grid-outline', area: 'users.view', route: 'adminOverview' }],
  },
  {
    label: 'Moderation',
    items: [
      {
        key: 'reports',
        label: 'Reports',
        icon: 'flag-outline',
        area: 'reports',
        route: 'adminReports',
        count: 'reports',
      },
      {
        key: 'autospam',
        label: 'Autospam',
        icon: 'shield-checkmark-outline',
        area: 'autospam',
        route: 'adminAutospam',
        count: 'autospam',
      },
      {
        key: 'appeals',
        label: 'Appeals',
        icon: 'hammer-outline',
        area: 'appeals',
        route: 'adminAppeals',
        count: 'appeals',
      },
      {
        key: 'messages',
        label: 'Messages',
        icon: 'mail-outline',
        area: 'messages',
        route: 'adminMessages',
        count: 'messages',
      },
    ],
  },
  {
    label: 'People',
    items: [
      { key: 'users', label: 'Users', icon: 'people-outline', area: 'users.view', route: 'adminUsers' },
      { key: 'networks', label: 'Networks', icon: 'git-network-outline', area: 'users.view', route: 'adminNetworks' },
      { key: 'roles', label: 'Roles', icon: 'key-outline', area: 'roles', route: 'adminRoles' },
      {
        key: 'onboarding',
        label: 'Onboarding',
        icon: 'person-add-outline',
        area: 'onboarding',
        route: 'adminOnboarding',
        count: 'onboarding',
      },
      { key: 'invites', label: 'Invites', icon: 'link-outline', area: 'settings', route: 'adminInvites' },
      {
        key: 'signups',
        label: 'Signup protection',
        icon: 'lock-closed-outline',
        area: 'signups',
        route: 'adminSignups',
      },
    ],
  },
  {
    label: 'Content',
    items: [
      { key: 'posts', label: 'Posts', icon: 'image-outline', area: 'posts', route: 'adminPosts' },
      { key: 'stories', label: 'Stories', icon: 'aperture-outline', area: 'stories', route: 'adminStories' },
      { key: 'groups', label: 'Groups', icon: 'people-circle-outline', area: 'groups', route: 'adminGroups' },
      { key: 'kits', label: 'Starter kits', icon: 'albums-outline', area: 'kits', route: 'adminKits' },
      {
        key: 'hashtags',
        label: 'Hashtags',
        icon: 'pricetag-outline',
        area: 'hashtags',
        route: 'adminHashtags',
      },
      {
        key: 'places',
        label: 'Places',
        icon: 'location-outline',
        area: 'places',
        route: 'adminPlaces',
        count: 'places',
      },
      { key: 'discover', label: 'Discover', icon: 'sparkles-outline', area: 'discover', route: 'adminDiscover' },
      {
        key: 'emoji',
        label: 'Custom emoji',
        icon: 'happy-outline',
        area: 'emoji',
        route: 'adminEmoji',
      },
    ],
  },
  {
    label: 'Federation',
    items: [
      { key: 'servers', label: 'Servers', icon: 'earth-outline', area: 'servers', route: 'adminServers' },
      { key: 'delivery', label: 'Delivery', icon: 'paper-plane-outline', area: 'delivery', route: 'adminDelivery' },
      { key: 'directory', label: 'Directory', icon: 'compass-outline', area: 'directory', route: 'adminDirectory' },
    ],
  },
  {
    label: 'Server',
    items: [
      { key: 'settings', label: 'Settings', icon: 'settings-outline', area: 'settings', route: 'adminSettings' },
      { key: 'pages', label: 'Pages', icon: 'document-text-outline', area: 'pages', route: 'adminPages' },
      { key: 'newsroom', label: 'Newsroom', icon: 'megaphone-outline', area: 'newsroom', route: 'adminNewsroom' },
      { key: 'apps', label: 'Apps', icon: 'apps-outline', area: 'apps', route: 'adminApps', count: 'apps' },
      { key: 'queues', label: 'Queues', icon: 'layers-outline', area: 'queues', route: 'adminQueues' },
      {
        key: 'diagnostics',
        label: 'Diagnostics',
        icon: 'pulse-outline',
        area: 'diagnostics',
        route: 'adminDiagnostics',
      },
    ],
  },
]

export interface ResolvedNavItem extends AdminNavItem {
  href: string | null
}

export function resolveNav(session: AdminSession): { label: string; items: ResolvedNavItem[] }[] {
  return ADMIN_NAV.map((section) => ({
    label: section.label,
    items: section.items
      .filter((item) => item.key === 'overview' || session.areas.includes(item.area))
      .map((item) => ({
        ...item,
        href: item.route
          ? null
          : session.is_admin && item.legacy
            ? typeof item.legacy === 'function'
              ? item.legacy(session)
              : item.legacy
            : null,
      }))
      .filter((item) => item.route || item.href),
  })).filter((section) => section.items.length > 0)
}

export interface AreaOption {
  key: StaffArea
  label: string
  hint: string
}

export const STAFF_AREA_GROUPS: { label: string; areas: AreaOption[] }[] = [
  {
    label: 'Moderation',
    areas: [
      { key: 'reports', label: 'Reports', hint: 'Act on reports from people and servers' },
      { key: 'autospam', label: 'Autospam', hint: 'Release or confirm held posts' },
      { key: 'appeals', label: 'Appeals', hint: 'Decide on appeals' },
      { key: 'messages', label: 'Messages', hint: 'Read and answer the contact form' },
    ],
  },
  {
    label: 'People',
    areas: [
      { key: 'users.view', label: 'See accounts', hint: 'Users and account details' },
      { key: 'users.act', label: 'Act on accounts', hint: 'Limit, suspend and verify' },
      { key: 'onboarding', label: 'Onboarding', hint: 'Approve or reject applications' },
      { key: 'signups', label: 'Signup protection', hint: 'Rules that stop unwanted signups' },
      { key: 'ip_data', label: 'IP data', hint: 'Country and network databases' },
    ],
  },
  {
    label: 'Content',
    areas: [
      { key: 'posts', label: 'Posts', hint: 'Remove posts, add warnings' },
      { key: 'stories', label: 'Stories', hint: 'Remove stories, story settings' },
      { key: 'groups', label: 'Groups', hint: 'Hide or suspend groups, group settings' },
      { key: 'kits', label: 'Starter kits', hint: 'Hide, mark or remove kits, kit settings' },
      { key: 'hashtags', label: 'Hashtags', hint: 'Trending, search and warnings' },
      { key: 'places', label: 'Places', hint: 'Review, merge and hide places' },
      { key: 'discover', label: 'Discover', hint: 'Categories, settings and removals' },
      { key: 'emoji', label: 'Custom emoji', hint: 'Upload, edit and import' },
    ],
  },
  {
    label: 'Federation',
    areas: [
      { key: 'servers', label: 'Servers', hint: 'Block and limit servers' },
      { key: 'delivery', label: 'Delivery', hint: 'Retry and pause servers' },
      { key: 'directory', label: 'Directory', hint: 'The server directory listing' },
    ],
  },
  {
    label: 'Server',
    areas: [
      { key: 'pages', label: 'Pages', hint: 'About, legal and help pages' },
      { key: 'newsroom', label: 'Newsroom', hint: 'Write announcements' },
      { key: 'apps', label: 'Apps', hint: 'Review and revoke apps' },
      { key: 'queues', label: 'Queues', hint: 'Retry failed jobs' },
    ],
  },
]

export const STAFF_AREA_COUNT = STAFF_AREA_GROUPS.reduce((total, group) => total + group.areas.length, 0)

export const COUNT_LABELS: Record<AdminCountKey, string> = {
  reports: 'Reports',
  autospam: 'Autospam',
  appeals: 'Appeals',
  onboarding: 'Onboarding',
  email: 'Email checks',
  messages: 'Messages',
  apps: 'Apps to review',
  places: 'Places to review',
}

export const RULE_TYPE_LABELS: Record<string, string> = {
  ip: 'IP address',
  email: 'Email',
  email_domain: 'Email domain',
  username: 'Username',
  asn: 'Network',
  country: 'Country',
}

export function compactNumber(value: number | null | undefined): string {
  const n = value ?? 0
  if (n < 100_000) {
    return new Intl.NumberFormat().format(n)
  }
  return new Intl.NumberFormat(undefined, { notation: 'compact', maximumFractionDigits: n < 1_000_000 ? 0 : 2 }).format(
    n,
  )
}

export const REPORT_REASON_LABELS: Record<string, string> = {
  spam: 'Spam',
  sensitive: 'Sensitive',
  abusive: 'Harassment',
  underage: 'Underage',
  violence: 'Violence',
  copyright: 'Copyright',
  impersonation: 'Impersonation',
  scam: 'Scam',
  terrorism: 'Terrorism',
  other: 'Other',
}

export function reasonLabel(reason: string | null | undefined): string {
  return REPORT_REASON_LABELS[reason ?? 'other'] ?? 'Other'
}

export const REPORT_KIND_LABELS: Record<ReportKind, string> = {
  post: 'Post',
  comment: 'Comment',
  account: 'Account',
  story: 'Story',
  message: 'Message',
  other: 'Item',
}

export interface ReportActionCopy {
  label: string
  confirm?: string
  body?: string
  danger?: boolean
  done: string
}

export function reportActionCopy(
  action: ReportAction,
  context: { kind: ReportKind; source: ReportSource; acct: string; instance: string | null; posts: number },
): ReportActionCopy {
  const who = `@${context.acct}`
  const thing = context.source === 'remote' ? (context.posts === 1 ? 'post' : 'posts') : context.kind
  const them = context.posts === 1 || context.source === 'local' ? 'it' : 'them'

  switch (action) {
    case 'dismiss':
      return { label: 'Dismiss', done: 'Dismissed' }
    case 'dismiss-domain':
      return { label: `Dismiss all from ${context.instance ?? 'this server'}`, done: 'Dismissed' }
    case 'dismiss-account':
      return { label: `Dismiss all about ${who}`, done: 'Dismissed' }
    case 'post.cw':
      return { label: 'Add content warning', done: 'Content warning added' }
    case 'post.unlist':
      return { label: 'Hide from public feeds', done: 'Hidden from public feeds' }
    case 'post.private':
      return { label: 'Make followers only', done: 'Made followers only' }
    case 'post.delete':
      return {
        label: `Remove ${thing}`,
        confirm: `Remove ${thing}`,
        body: `This removes the ${thing} from ${who} for everyone and closes the reports on ${them}. This cannot be undone.`,
        danger: true,
        done: 'Removed',
      }
    case 'story.delete':
      return {
        label: 'Remove story',
        confirm: 'Remove story',
        body: `This removes the story from ${who} and closes its reports.`,
        danger: true,
        done: 'Story removed',
      }
    case 'story.delete-all':
      return {
        label: 'Remove all their stories',
        confirm: 'Remove all stories',
        body: `This removes every active story from ${who}.`,
        danger: true,
        done: 'Stories removed',
      }
    case 'account.cw':
      return {
        label: 'Warn all their posts',
        confirm: 'Warn all posts',
        body: `Every post from ${who} gets a content warning, and new viewers see a warning on their profile.`,
        done: 'Content warnings added',
      }
    case 'account.unlist':
      return {
        label: context.source === 'remote' ? 'Hide all their posts' : 'Limit account',
        confirm: context.source === 'remote' ? 'Hide all posts' : 'Limit account',
        body: `Posts from ${who} stop showing in public feeds and hashtags. Their followers still see them.`,
        done: 'Account limited',
      }
    case 'account.private':
      return {
        label: 'Make all their posts followers only',
        confirm: 'Make followers only',
        body: `Every post from ${who} becomes followers only and leaves public feeds.`,
        done: 'Posts made followers only',
      }
    case 'account.delete':
      return {
        label: 'Delete account',
        confirm: 'Delete account',
        body: `${who} and everything they posted will be deleted. This cannot be undone.`,
        danger: true,
        done: 'Account deleted',
      }
    case 'account.block-delete':
      return {
        label: 'Delete and block signup IP',
        confirm: 'Delete and block',
        body: `${who} will be deleted, and new signups from the IP address they joined from are blocked. This cannot be undone.`,
        danger: true,
        done: 'Account deleted and IP blocked',
      }
    case 'account.block-username-delete':
      return {
        label: 'Delete and block username and IP',
        confirm: 'Delete and block',
        body: `${who} will be deleted, and both the username and the IP address they joined from are blocked from signing up again. This cannot be undone.`,
        danger: true,
        done: 'Account deleted, username and IP blocked',
      }
  }
}

export function signalLabel(signal: AutospamSignal): string {
  switch (signal.key) {
    case 'link':
      return 'Link in caption'
    case 'website':
      return 'New account with a website'
    case 'repeat':
      return `${signal.value ?? 2} held from this account`
    case 'new_account':
      return (
        {
          hour: 'Account under 1 hour',
          day: 'Account under 1 day',
          week: 'Account under 1 week',
          months: 'Account under 6 months',
        }[String(signal.value)] ?? 'New account'
      )
  }
}

export interface AppealCopy {
  what: string
  approve: string | null
  approved: string
  keep?: string
}

export function appealCopy(type: string): AppealCopy {
  switch (type) {
    case 'post.cw':
      return { what: 'Content warning added', approve: 'Remove warning', approved: 'Warning removed' }
    case 'post.unlist':
      return { what: 'Hidden from public feeds', approve: 'Make public again', approved: 'Made public again' }
    case 'post.autospam':
      return { what: 'Held by autospam', approve: 'Release post', approved: 'Post released' }
    case 'post.removed':
      return { what: 'Post removed', approve: null, approved: 'Appeal accepted' }
    case 'account.suspended':
      return {
        what: 'Account suspended',
        approve: 'Lift suspension',
        approved: 'Suspension lifted',
        keep: 'Keep suspended',
      }
    default:
      return { what: 'Moderation decision', approve: null, approved: 'Appeal accepted' }
  }
}

export const MEMBER_CAPABILITY_GROUPS: {
  label: string
  items: { key: MemberCapability; label: string; hint: string }[]
}[] = [
  {
    label: 'Posting',
    items: [
      { key: 'post', label: 'Post photos and videos', hint: 'Upload to their profile' },
      { key: 'stories', label: 'Post stories', hint: 'Gone after 24 hours' },
      { key: 'links', label: 'Put links in captions', hint: 'Spammers love links' },
      { key: 'public', label: 'Post publicly', hint: 'Otherwise followers only' },
    ],
  },
  {
    label: 'People',
    items: [
      { key: 'comment', label: 'Comment', hint: "On anyone's public posts" },
      { key: 'like', label: 'Like and share', hint: 'Including boosts' },
      { key: 'follow', label: 'Follow people', hint: 'Here and on other servers' },
      { key: 'dm', label: 'Send direct messages', hint: 'Start and reply to conversations' },
    ],
  },
  {
    label: 'Discovery',
    items: [
      { key: 'discover', label: 'Show up in Discover', hint: 'And in search results' },
      { key: 'trending', label: 'Posts can trend', hint: 'Counted for trending posts and tags' },
    ],
  },
]

export const MEMBER_CAPABILITY_COUNT = MEMBER_CAPABILITY_GROUPS.reduce((total, group) => total + group.items.length, 0)

export const USER_SORTS: { key: UserSort; label: string; divided?: boolean }[] = [
  { key: 'newest', label: 'Newest' },
  { key: 'oldest', label: 'Oldest' },
  { key: 'most_posts', label: 'Most posts', divided: true },
  { key: 'fewest_posts', label: 'Fewest posts' },
  { key: 'most_followers', label: 'Most followers', divided: true },
  { key: 'fewest_followers', label: 'Fewest followers' },
]

const SORT_COLUMNS: Record<UserSortColumn, [UserSort, UserSort]> = {
  posts: ['most_posts', 'fewest_posts'],
  followers: ['most_followers', 'fewest_followers'],
  joined: ['newest', 'oldest'],
}

export function parseUserSort(value: unknown): UserSort {
  return typeof value === 'string' && USER_SORTS.some((sort) => sort.key === value) ? (value as UserSort) : 'newest'
}

export function userSortDirection(sort: UserSort, column: UserSortColumn): 'descending' | 'ascending' | null {
  const [first, second] = SORT_COLUMNS[column]
  return sort === first ? 'descending' : sort === second ? 'ascending' : null
}

export function nextUserSort(sort: UserSort, column: UserSortColumn): UserSort {
  const [first, second] = SORT_COLUMNS[column]
  return sort === first ? second : first
}

export const USER_STATUS: Record<UserStatus, { label: string; dot: string }> = {
  active: { label: 'Active', dot: 'bg-line' },
  new: { label: 'New', dot: 'bg-accent' },
  unverified: { label: 'Unverified', dot: 'bg-mute' },
  flagged: { label: 'Flagged', dot: 'bg-accent' },
  limited: { label: 'Limited', dot: 'bg-mute' },
  suspended: { label: 'Suspended', dot: 'bg-ink' },
  deactivated: { label: 'Deactivated', dot: 'bg-faint' },
  deleting: { label: 'Being deleted', dot: 'bg-like' },
}

export interface UserActionCopy {
  label: string
  done: string
  confirm?: string
  body?: string
  danger?: boolean
}

export function userActionCopy(action: UserAction, username: string): UserActionCopy {
  const who = `@${username}`
  switch (action) {
    case 'suspend':
      return {
        label: 'Suspend',
        done: `${who} is suspended`,
        confirm: 'Suspend',
        body: `${who} is signed out of apps and can't post. Their profile and posts are hidden here and on other servers. Nothing is deleted, and you can lift this at any time.`,
      }
    case 'update_suspension':
      return {
        label: 'Edit suspension',
        done: `Saved the suspension for ${who}`,
        confirm: 'Save',
        body: `Changes show on ${who}'s suspension page right away. They are not emailed about them.`,
      }
    case 'unsuspend':
      return {
        label: 'Lift suspension',
        done: `${who} is back`,
        confirm: 'Lift suspension',
        body: `${who} can use their account again, and their profile and posts come back.`,
      }
    case 'limit':
      return {
        label: 'Limit',
        done: `${who} is limited`,
        confirm: 'Limit',
        body: `${who} gets the Limited member role. You can change what Limited allows on the Roles page.`,
      }
    case 'unlimit':
      return { label: 'Remove limit', done: `${who} is a member again` }
    case 'make_member':
      return { label: 'Make a member now', done: `${who} is now a member` }
    case 'verify_email':
      return { label: 'Mark email as verified', done: 'Email marked as verified' }
    case 'password_reset':
      return { label: 'Send password reset', done: 'Password reset email sent' }
    case 'cw':
      return { label: 'Add content warning to profile', done: 'Profile content warning added' }
    case 'uncw':
      return { label: 'Remove profile content warning', done: 'Profile content warning removed' }
    case 'autolink_off':
      return { label: 'Turn links off', done: 'Links turned off' }
    case 'autolink_on':
      return { label: 'Turn links back on', done: 'Links turned back on' }
    case 'unlist':
      return { label: 'Hide from public feeds', done: 'Hidden from public feeds' }
    case 'relist':
      return { label: 'Return to public feeds', done: 'Back in public feeds' }
    case 'feed_hide':
      return {
        label: 'Filter from feeds quietly',
        done: `${who} is quietly filtered from feeds`,
        confirm: 'Filter quietly',
        body: `${who}'s posts stay public, but they stop showing in the public and network feeds, trending and discover. They are not told.`,
      }
    case 'feed_show':
      return { label: 'Stop filtering from feeds', done: `${who} shows in feeds again` }
    case 'delete':
      return {
        label: 'Delete account and posts',
        done: `${who} is being deleted`,
        confirm: 'Delete account',
        body: `Removes ${who}, their posts and all media. Other servers are told to delete their copies. This cannot be undone.`,
        danger: true,
      }
    case 'block_delete':
      return {
        label: 'Delete and block signups',
        done: `${who} is being deleted and blocked`,
        confirm: 'Delete and block',
        body: `Deletes ${who} and blocks both the username and the IP address they joined from. This cannot be undone.`,
        danger: true,
      }
  }
}

export const SIGNUP_EXPIRY_OPTIONS: { key: SignupExpiry; label: string }[] = [
  { key: 'never', label: 'Never' },
  { key: '1h', label: 'In 1 hour' },
  { key: '24h', label: 'In 24 hours' },
  { key: '7d', label: 'In 7 days' },
  { key: '30d', label: 'In 30 days' },
  { key: '90d', label: 'In 90 days' },
]

export const SIGNUP_RULE_FIELDS: Record<SignupRuleType, { placeholder: string; hint: string }> = {
  ip: { placeholder: '203.0.113.7\n198.51.100.0/24', hint: 'An IP address or a range in CIDR form.' },
  email: { placeholder: 'someone@example.com', hint: 'Plus addresses and dots in Gmail addresses are matched too.' },
  email_domain: { placeholder: 'example.com', hint: 'Subdomains are matched too.' },
  username: { placeholder: 'promo', hint: 'Dots, dashes and underscores in usernames are ignored.' },
  asn: { placeholder: 'AS9009', hint: 'A network number, with or without AS in front.' },
  country: { placeholder: 'RU', hint: 'A two letter country code.' },
}

export const SIGNUP_MATCH_HINTS: Record<SignupMatchType, string> = {
  exact: '',
  wildcard: 'Use * for any text and ? for one character. *promo* matches any name with promo in it.',
  regex: 'A regular expression without the slashes. Matching ignores case.',
}

export function signupRuleMatch(rule: Pick<SignupRule, 'type' | 'match_type' | 'pattern' | 'label'>): string {
  if (rule.type === 'asn') {
    return rule.label ? `AS${rule.pattern} ${rule.label}` : `AS${rule.pattern}`
  }
  if (rule.type === 'country') {
    return rule.label ? `${rule.label} (${rule.pattern})` : rule.pattern
  }
  if (rule.match_type === 'regex') {
    return `/${rule.pattern}/`
  }
  return rule.pattern
}

export function formatWait(seconds: number | null | undefined): string {
  if (seconds == null) {
    return 'None yet'
  }
  if (seconds < 3600) {
    return `${Math.max(1, Math.round(seconds / 60))}m`
  }
  if (seconds < 172800) {
    return `${Math.round(seconds / 3600)}h`
  }
  return `${Math.round(seconds / 86400)}d`
}

export function applicationInTab(status: ApplicationStatus, application: Pick<Application, 'state'>): boolean {
  switch (status) {
    case 'open':
      return application.state === 'waiting' || application.state === 'replied'
    case 'asked':
      return application.state === 'asked'
    case 'decided':
      return application.state === 'approved' || application.state === 'rejected' || application.state === 'closed'
    default:
      return application.state === 'unverified'
  }
}

const SOFTWARE_NAMES: Record<string, string> = {
  akkoma: 'Akkoma',
  bookwyrm: 'BookWyrm',
  firefish: 'Firefish',
  friendica: 'Friendica',
  gotosocial: 'GoToSocial',
  hometown: 'Hometown',
  iceshrimp: 'Iceshrimp',
  lemmy: 'Lemmy',
  loops: 'Loops',
  mastodon: 'Mastodon',
  mbin: 'Mbin',
  misskey: 'Misskey',
  peertube: 'PeerTube',
  pixelfed: 'Pixelfed',
  pleroma: 'Pleroma',
  sharkey: 'Sharkey',
  wordpress: 'WordPress',
  writefreely: 'WriteFreely',
}

export function softwareLabel(name: string | null | undefined): string {
  if (!name) {
    return 'Unknown'
  }
  const key = name.toLowerCase()
  return SOFTWARE_NAMES[key] ?? key.charAt(0).toUpperCase() + key.slice(1)
}

const TONES = [
  'bg-[#e8c9a0]',
  'bg-[#b8c4bb]',
  'bg-[#9fb4c7]',
  'bg-[#c9d3cf]',
  'bg-[#d6dde3]',
  'bg-[#f0e6d8]',
  'bg-[#d2d2d7]',
]

export function toneFor(name: string): string {
  let hash = 0
  for (const char of name) {
    hash = (hash * 31 + char.charCodeAt(0)) >>> 0
  }
  return TONES[hash % TONES.length]
}

export const SERVER_STATE_DOTS: Record<ServerState, string> = {
  healthy: 'bg-faint',
  failing: 'bg-mute',
  retrying: 'bg-accent',
  paused: 'bg-accent',
  stopped: 'bg-like',
  limited: 'bg-mute',
  blocked: 'bg-ink',
}

export function clockTime(input: string | null | undefined): string {
  if (!input) {
    return ''
  }
  const date = new Date(input)
  if (!Number.isFinite(date.getTime())) {
    return ''
  }
  const sameDay = new Date().toDateString() === date.toDateString()
  return sameDay
    ? date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
    : date.toLocaleString([], { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })
}

export function serverStateLabel(
  state: ServerState,
  delivery: { failures: number; next_attempt_at: string | null },
): string {
  switch (state) {
    case 'paused':
      return delivery.next_attempt_at ? `Paused, retry at ${clockTime(delivery.next_attempt_at)}` : 'Paused'
    case 'retrying':
      return 'Paused, retrying now'
    case 'stopped':
      return 'Stopped'
    case 'failing':
      return `Failing, ${delivery.failures} in a row`
    case 'limited':
      return 'Limited'
    case 'blocked':
      return 'Blocked'
    default:
      return 'Healthy'
  }
}

export function formatSpan(seconds: number): string {
  if (seconds % 86400 === 0 && seconds >= 172800) {
    return `${seconds / 86400} days`
  }
  const hours = Math.round(seconds / 3600)
  return hours === 1 ? '1 hour' : `${hours} hours`
}

export const SETTINGS_SECTIONS: { key: SettingsSection; label: string; hint: (domain: string) => string }[] = [
  { key: 'general', label: 'General', hint: () => 'What your server is about and who runs it' },
  { key: 'landing', label: 'Landing page', hint: (domain) => `What people see at ${domain} before they sign in` },
  { key: 'branding', label: 'Branding', hint: () => 'Your name, logo and colors' },
  {
    key: 'appearance',
    label: 'Appearance',
    hint: (domain) => `How ${domain} looks before people pick their own settings`,
  },
  { key: 'registration', label: 'Registration', hint: () => 'Who can join and how they sign up' },
  { key: 'media', label: 'Posts and media', hint: () => 'What people can post' },
  { key: 'federation', label: 'Federation', hint: () => 'How you connect with other servers' },
  { key: 'moderation', label: 'Moderation', hint: () => 'Limits and defaults for people here' },
  { key: 'email', label: 'Email', hint: () => 'Your mail server and the emails people get' },
  { key: 'storage', label: 'Storage', hint: () => 'Where photos and videos are kept' },
  { key: 'advanced', label: 'Advanced', hint: () => 'Apps, imports and custom CSS' },
]

export function brandTokens(tokens: Record<string, string>): Record<string, string> {
  return Object.fromEntries(Object.entries(tokens).map(([name, value]) => [`--color-${name}`, value]))
}

export function brandPicture(saved: AdminBrand, slot: 'logo' | 'logo_dark'): BrandPicture | null {
  const src = saved.images[slot]
  return src ? { src, round: saved.round[slot] } : null
}
