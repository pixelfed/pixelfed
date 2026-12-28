import type { RouteLocationRaw } from 'vue-router'
import type { AccountSettings, SettingsPageKey } from '@/types/settings'
import type { IconName } from '@/utils/ionicons'

type Visible = (settings: AccountSettings | undefined) => boolean

export interface SettingsNavPage {
  key: SettingsPageKey
  hint: string
  when?: Visible
}

export interface SettingsNavGroup {
  key: SettingsPageKey
  icon: IconName
  pages: SettingsNavPage[]
}

export interface SettingsSearchResult {
  id: string
  label: string
  trail: string
  to: RouteLocationRaw
}

interface SearchEntry {
  label: string
  page: SettingsPageKey
  terms?: string
  setting?: boolean
  when?: Visible
}

export const SETTING_QUERY = 'setting'

const ROUTES: Record<SettingsPageKey, string> = {
  Settings: 'settings',
  Account: 'settingsAccount',
  Email: 'settingsEmail',
  Password: 'settingsPassword',
  Language: 'settingsLanguage',
  'Account aliases': 'settingsAliases',
  'Move account': 'settingsMigration',
  Profile: 'settingsProfile',
  'Edit profile': 'settingsEditProfile',
  Links: 'settingsLinks',
  'Profile layout': 'settingsProfileLayout',
  Portfolio: 'settingsPortfolio',
  'Privacy and safety': 'settingsPrivacySafety',
  Privacy: 'settingsPrivacy',
  'Blocked and muted': 'settingsBlockedMuted',
  'Blocked accounts': 'settingsBlocked',
  'Muted accounts': 'settingsMuted',
  'Blocked servers': 'settingsDomainBlocks',
  'Featured collections': 'settingsFeatured',
  'Quotes of your posts': 'settingsQuotes',
  'Blocked from commenting': 'settingsCommentBlocks',
  Filters: 'settingsFilters',
  Relationships: 'settingsRelationships',
  'Parental controls': 'settingsParental',
  Security: 'settingsSecurity',
  'Two-factor authentication': 'settingsTwoFactor',
  "Where you're signed in": 'settingsSessions',
  'Account activity': 'settingsActivity',
  Notifications: 'settingsNotifications',
  'Group notifications': 'settingsGroupNotifications',
  'Feeds and media': 'settingsFeedsMedia',
  Timelines: 'settingsTimelines',
  Discover: 'settingsDiscover',
  Media: 'settingsMedia',
  Accessibility: 'settingsAccessibility',
  'Alt text': 'settingsAltText',
  Translation: 'settingsTranslation',
  'Apps and data': 'settingsAppsData',
  Applications: 'settingsApplications',
  Developers: 'settingsDevelopers',
  Import: 'settingsImport',
  Export: 'settingsExport',
}

const PARENTS: Partial<Record<SettingsPageKey, SettingsPageKey>> = {
  Account: 'Settings',
  Email: 'Account',
  Password: 'Account',
  Language: 'Account',
  'Account aliases': 'Account',
  'Move account': 'Account',
  Profile: 'Settings',
  'Edit profile': 'Profile',
  Links: 'Edit profile',
  'Profile layout': 'Profile',
  Portfolio: 'Profile',
  'Privacy and safety': 'Settings',
  Privacy: 'Privacy and safety',
  'Blocked and muted': 'Privacy and safety',
  'Blocked accounts': 'Blocked and muted',
  'Muted accounts': 'Blocked and muted',
  'Blocked servers': 'Blocked and muted',
  'Featured collections': 'Privacy',
  'Quotes of your posts': 'Privacy',
  'Blocked from commenting': 'Privacy',
  Filters: 'Privacy and safety',
  Relationships: 'Privacy and safety',
  'Parental controls': 'Privacy and safety',
  Security: 'Settings',
  'Two-factor authentication': 'Security',
  "Where you're signed in": 'Security',
  'Account activity': 'Security',
  Notifications: 'Settings',
  'Group notifications': 'Notifications',
  'Feeds and media': 'Settings',
  Timelines: 'Feeds and media',
  Discover: 'Feeds and media',
  Media: 'Feeds and media',
  Accessibility: 'Feeds and media',
  'Alt text': 'Accessibility',
  Translation: 'Feeds and media',
  'Apps and data': 'Settings',
  Applications: 'Apps and data',
  Developers: 'Apps and data',
  Import: 'Apps and data',
  Export: 'Apps and data',
}

const hasParental: Visible = (settings) => !!settings?.parental_controls
const hasDevelopers: Visible = (settings) => !!settings?.developers
const hasAliases: Visible = (settings) => !!settings?.aliases_enabled
const hasMigration: Visible = (settings) => !!settings?.aliases_enabled && !!settings.migration_enabled

export const SETTINGS_GROUPS: SettingsNavGroup[] = [
  {
    key: 'Account',
    icon: 'person-circle-outline',
    pages: [
      { key: 'Email', hint: 'The address you sign in with' },
      { key: 'Password', hint: 'Change your password' },
      { key: 'Language', hint: 'For Pixelfed and for your posts' },
      { key: 'Account aliases', hint: 'Add your old account before moving here', when: hasAliases },
      { key: 'Move account', hint: 'Redirect this account and its followers', when: hasMigration },
    ],
  },
  {
    key: 'Profile',
    icon: 'person-outline',
    pages: [
      { key: 'Edit profile', hint: 'Photo, name, links, bio and pronouns' },
      { key: 'Profile layout', hint: 'The header, posts and tabs people see' },
      { key: 'Portfolio', hint: 'A simple site for your public photos' },
    ],
  },
  {
    key: 'Privacy and safety',
    icon: 'lock-closed-outline',
    pages: [
      { key: 'Privacy', hint: 'Private account, discoverability, messages and sharing' },
      { key: 'Blocked and muted', hint: 'Accounts and servers you have hidden' },
      { key: 'Filters', hint: 'Hide posts with certain words' },
      { key: 'Relationships', hint: 'Followers, following and hashtags' },
      { key: 'Parental controls', hint: 'Accounts you manage for your children', when: hasParental },
    ],
  },
  {
    key: 'Security',
    icon: 'shield-checkmark-outline',
    pages: [
      { key: 'Two-factor authentication', hint: 'A second step when you sign in' },
      { key: "Where you're signed in", hint: 'Recent sign-ins by browser and network' },
      { key: 'Account activity', hint: 'Sign-ins and changes to your account' },
    ],
  },
  {
    key: 'Notifications',
    icon: 'notifications-outline',
    pages: [],
  },
  {
    key: 'Feeds and media',
    icon: 'images-outline',
    pages: [
      { key: 'Timelines', hint: 'What shows up in your home feed' },
      { key: 'Discover', hint: 'How Discover picks posts for you' },
      { key: 'Media', hint: 'Descriptions, licenses and camera details' },
      { key: 'Accessibility', hint: 'Motion, contrast, autoplay and alt text' },
      { key: 'Translation', hint: 'Languages you read and auto translate' },
    ],
  },
  {
    key: 'Apps and data',
    icon: 'apps-outline',
    pages: [
      { key: 'Applications', hint: 'Apps signed in to your account' },
      { key: 'Developers', hint: 'Your own apps and access tokens', when: hasDevelopers },
      { key: 'Import', hint: 'Bring your posts from Instagram' },
      { key: 'Export', hint: 'Download a copy of your data' },
    ],
  },
]

const SETTINGS: SearchEntry[] = [
  { label: 'Storage', page: 'Account', terms: 'space quota usage disk' },
  { label: 'Sign out everywhere else', page: 'Password', terms: 'log out sessions devices' },
  { label: 'Posts I write are in', page: 'Language', terms: 'posting language default compose' },
  { label: 'Profile photo', page: 'Edit profile', terms: 'avatar picture image' },
  { label: 'Name', page: 'Edit profile', terms: 'display name' },
  { label: 'Website', page: 'Links', terms: 'link url homepage' },
  { label: 'Fields', page: 'Links', terms: 'links profile fields mastodon verified check rel me' },
  { label: 'Verify links', page: 'Links', terms: 'verified green check rel me' },
  { label: 'Bio', page: 'Edit profile', terms: 'about description' },
  { label: 'Pronouns', page: 'Edit profile', terms: 'he she they' },
  { label: 'Show your first pinned post bigger', page: 'Profile layout', terms: 'pinned large' },
  { label: 'Start on', page: 'Profile layout', terms: 'default tab' },
  { label: 'Show the Shares tab', page: 'Profile layout', terms: 'reblogs boosts' },
  { label: 'Let visitors switch views', page: 'Profile layout', terms: 'grid list' },
  { label: 'Show my portfolio', page: 'Portfolio', terms: 'site website gallery' },
  { label: 'Theme', page: 'Portfolio', terms: 'dark light' },
  { label: 'Title font', page: 'Portfolio', terms: 'typeface' },
  { label: 'Tagline', page: 'Portfolio' },
  { label: 'RSS feed', page: 'Portfolio', terms: 'feed' },
  { label: 'Private account', page: 'Privacy', terms: 'locked lock approve followers requests' },
  { label: 'Search engine indexing', page: 'Privacy', terms: 'google crawl seo' },
  { label: 'Show posts in search', page: 'Privacy', terms: 'indexable' },
  { label: 'Suggest my account', page: 'Privacy', terms: 'suggestions recommended' },
  { label: 'Messages from anyone', page: 'Privacy', terms: 'direct messages dm' },
  { label: 'Show followers', page: 'Privacy', terms: 'count hide' },
  { label: 'Show following', page: 'Privacy', terms: 'count hide' },
  { label: 'Allow embeds', page: 'Privacy', terms: 'embed iframe' },
  { label: 'Atom feed', page: 'Privacy', terms: 'rss' },
  { label: 'Who can feature you', page: 'Privacy', terms: 'featured collections' },
  { label: 'Who can quote your posts', page: 'Privacy', terms: 'quotes' },
  { label: 'Who can add your posts to collections', page: 'Privacy', terms: 'collect' },
  { label: 'Deactivate account', page: 'Security', terms: 'disable pause hide' },
  { label: 'Delete account', page: 'Security', terms: 'remove close' },
  { label: 'Recovery codes', page: 'Two-factor authentication', terms: 'backup codes' },
  { label: 'Likes', page: 'Notifications' },
  { label: 'Comments', page: 'Notifications', terms: 'replies' },
  { label: 'Mentions', page: 'Notifications' },
  { label: 'Follows', page: 'Notifications', terms: 'followers' },
  { label: 'Collections', page: 'Notifications' },
  { label: 'Starter kits', page: 'Notifications' },
  { label: 'Push notifications', page: 'Notifications', terms: 'browser device' },
  { label: 'When likes arrive', page: 'Group notifications', terms: 'groups daily summary bundle' },
  { label: 'Muted posts', page: 'Group notifications', terms: 'groups mute' },
  { label: 'Show shares', page: 'Timelines', terms: 'reblogs boosts' },
  { label: 'Only photo shares', page: 'Timelines', terms: 'reblogs boosts' },
  { label: 'Personalize Discover', page: 'Discover', terms: 'recommendations' },
  { label: 'Default license', page: 'Media', terms: 'creative commons copyright' },
  { label: 'Require image descriptions', page: 'Media', terms: 'alt text' },
  { label: 'Show camera details on my posts', page: 'Media', terms: 'exif metadata' },
  { label: 'Include date taken', page: 'Media', terms: 'exif' },
  { label: 'Show camera details', page: 'Media', terms: 'exif metadata' },
  { label: 'Reduce motion', page: 'Accessibility', terms: 'animations' },
  { label: 'Languages I read', page: 'Translation', terms: 'translate language' },
  { label: 'Translate automatically', page: 'Translation', terms: 'auto translation captions' },
  { label: 'Downloaded to this device', page: 'Translation', terms: 'translation models storage' },
  { label: 'High contrast', page: 'Accessibility' },
  { label: 'Screen reader mode', page: 'Accessibility', terms: 'voiceover' },
  { label: 'Turn off video autoplay', page: 'Accessibility', terms: 'videos' },
]

const PAGE_TERMS: Partial<Record<SettingsPageKey, string>> = {
  Email: 'address',
  Language: 'locale translation',
  'Blocked and muted': 'block mute',
  'Group notifications': 'groups likes comments levels mute',
  'Blocked accounts': 'block',
  'Muted accounts': 'mute silence',
  'Blocked from commenting': 'protected comments block',
  'Blocked servers': 'block domains instances',
  Filters: 'keywords words block mute hide',
  Relationships: 'remove followers hashtags',
  'Parental controls': 'child kids',
  'Two-factor authentication': '2fa mfa otp authenticator code',
  "Where you're signed in": 'sessions devices logins',
  'Account activity': 'log history',
  'Alt text': 'missing descriptions photos screen reader',
  Applications: 'apps oauth revoke',
  Developers: 'api tokens',
  Import: 'instagram',
  Export: 'download backup data',
}

export function settingsRoute(key: SettingsPageKey): RouteLocationRaw {
  return { name: ROUTES[key] }
}

export function settingsParent(key: SettingsPageKey): { to: RouteLocationRaw; label: string } | null {
  const parent = PARENTS[key]
  return parent ? { to: settingsRoute(parent), label: parent } : null
}

export function settingsGroup(key: SettingsPageKey): SettingsNavGroup | undefined {
  return SETTINGS_GROUPS.find((group) => group.key === key)
}

export function visiblePages(group: SettingsNavGroup, settings: AccountSettings | undefined): SettingsNavPage[] {
  return group.pages.filter((page) => !page.when || page.when(settings))
}

function trail(key: SettingsPageKey, includeSelf: boolean): string {
  const parts: string[] = includeSelf ? [key] : []
  let current = PARENTS[key]
  while (current && current !== 'Settings') {
    parts.unshift(current)
    current = PARENTS[current]
  }
  return parts.join(' › ')
}

function entries(settings: AccountSettings | undefined): SearchEntry[] {
  const pages: SearchEntry[] = []
  for (const group of SETTINGS_GROUPS) {
    pages.push({ label: group.key, page: group.key })
    for (const page of visiblePages(group, settings)) {
      pages.push({
        label: page.key,
        page: page.key,
        terms: [page.hint, PAGE_TERMS[page.key]].filter(Boolean).join(' '),
      })
    }
  }
  for (const key of [
    'Blocked accounts',
    'Muted accounts',
    'Blocked servers',
    'Featured collections',
    'Quotes of your posts',
    'Blocked from commenting',
    'Group notifications',
    'Alt text',
  ] as const) {
    pages.push({ label: key, page: key, terms: PAGE_TERMS[key] })
  }
  return [...pages, ...SETTINGS.map((entry) => ({ ...entry, setting: true }))].filter(
    (entry) => !entry.when || entry.when(settings),
  )
}

function normalize(value: string): string {
  return value
    .toLocaleLowerCase()
    .replace(/[’']/g, '')
    .replace(/[\s-]+/g, ' ')
    .trim()
}

function rank(entry: SearchEntry, query: string, words: string[]): number | null {
  const label = normalize(entry.label)
  if (label === query) {
    return -1
  }
  if (label.startsWith(query)) {
    return 0
  }
  if (label.split(' ').some((word) => word.startsWith(query))) {
    return 1
  }
  if (label.includes(query)) {
    return 2
  }
  const haystack = normalize(`${entry.label} ${entry.terms ?? ''} ${trail(entry.page, true)}`)
  const tokens = haystack.split(/[\s›]+/)
  return words.every((word) => tokens.some((token) => token.startsWith(word))) ? 3 : null
}

export function searchSettings(
  query: string,
  settings: AccountSettings | undefined,
  limit = 30,
): SettingsSearchResult[] {
  const normalized = normalize(query)
  if (!normalized) {
    return []
  }
  const words = normalized.split(' ')
  return entries(settings)
    .map((entry, index) => ({ entry, index, score: rank(entry, normalized, words) }))
    .filter((item): item is { entry: SearchEntry; index: number; score: number } => item.score !== null)
    .toSorted((a, b) => a.score - b.score || a.entry.label.length - b.entry.label.length || a.index - b.index)
    .slice(0, limit)
    .map(({ entry }) => ({
      id: `${entry.page}:${entry.label}`,
      label: entry.label,
      trail: entry.setting ? trail(entry.page, true) : trail(entry.page, false) || 'Settings',
      to: entry.setting
        ? { name: ROUTES[entry.page], query: { [SETTING_QUERY]: entry.label } }
        : settingsRoute(entry.page),
    }))
}
