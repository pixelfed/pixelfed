import type { RouteLocationRaw } from 'vue-router'
import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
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
  labelKey: string
  page: SettingsPageKey
  terms?: string
  setting?: boolean
  when?: Visible
}

export const SETTING_QUERY = 'setting'

function navPage(key: SettingsPageKey, hintKey: string, when?: Visible): SettingsNavPage {
  return {
    key,
    get hint() {
      return i18n.global.t(hintKey)
    },
    when,
  }
}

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
  Translation: 'settingsTranslation',
  'Apps and data': 'settingsAppsData',
  Applications: 'settingsApplications',
  Developers: 'settingsDevelopers',
  Import: 'settingsImport',
  Export: 'settingsExport',
}

const PAGE_LABELS: Record<SettingsPageKey, string> = {
  Settings: 'webui.common.settings',
  Account: 'webui.common.account',
  Email: 'webui.common.email',
  Password: 'webui.common.password',
  Language: 'webui.common.language',
  'Account aliases': 'webui.settings.aliases.title',
  'Move account': 'webui.settings.migration.move_account',
  Profile: 'webui.common.profile',
  'Edit profile': 'webui.settings.profile_edit.title',
  Links: 'webui.common.links',
  'Profile layout': 'webui.settings.profile_layout.title',
  Portfolio: 'webui.settings.portfolio.title',
  'Privacy and safety': 'webui.settings.nav.privacy_and_safety',
  Privacy: 'webui.common.privacy',
  'Blocked and muted': 'webui.settings.blocked_muted.title',
  'Blocked accounts': 'webui.settings.shared.blocked_accounts',
  'Muted accounts': 'webui.settings.shared.muted_accounts',
  'Blocked servers': 'webui.settings.shared.blocked_servers',
  'Featured collections': 'webui.settings.shared.featured_collections',
  'Quotes of your posts': 'webui.settings.shared.quotes_of_your_posts',
  'Blocked from commenting': 'webui.settings.shared.blocked_from_commenting',
  Filters: 'webui.settings.filters.title',
  Relationships: 'webui.settings.relationships.title',
  'Parental controls': 'webui.settings.shared.parental_controls',
  Security: 'webui.settings.security.title',
  'Two-factor authentication': 'webui.settings.shared.two_factor',
  "Where you're signed in": 'webui.settings.shared.where_signed_in',
  'Account activity': 'webui.settings.shared.account_activity',
  Notifications: 'webui.settings.notifications.title',
  'Group notifications': 'webui.settings.notifications.group_notifications',
  'Feeds and media': 'webui.settings.nav.feeds_and_media',
  Timelines: 'webui.settings.timelines.title',
  Discover: 'webui.settings.discover.title',
  Media: 'webui.settings.media.title',
  Accessibility: 'webui.settings.accessibility.title',
  Translation: 'webui.settings.translation.title',
  'Apps and data': 'webui.settings.nav.apps_and_data',
  Applications: 'webui.settings.shared.applications',
  Developers: 'webui.settings.developers.title',
  Import: 'webui.settings.import.title',
  Export: 'webui.settings.export.title',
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
      navPage('Email', 'webui.settings.nav.email_hint'),
      navPage('Password', 'webui.settings.security.change_password_hint'),
      navPage('Language', 'webui.settings.nav.language_hint'),
      navPage('Account aliases', 'webui.settings.nav.account_aliases_hint', hasAliases),
      navPage('Move account', 'webui.settings.nav.move_account_hint', hasMigration),
    ],
  },
  {
    key: 'Profile',
    icon: 'person-outline',
    pages: [
      navPage('Edit profile', 'webui.settings.nav.edit_profile_hint'),
      navPage('Profile layout', 'webui.settings.nav.profile_layout_hint'),
      navPage('Portfolio', 'webui.settings.nav.portfolio_hint'),
    ],
  },
  {
    key: 'Privacy and safety',
    icon: 'lock-closed-outline',
    pages: [
      navPage('Privacy', 'webui.settings.nav.privacy_hint'),
      navPage('Blocked and muted', 'webui.settings.nav.blocked_and_muted_hint'),
      navPage('Filters', 'webui.settings.nav.filters_hint'),
      navPage('Relationships', 'webui.settings.nav.relationships_hint'),
      navPage('Parental controls', 'webui.settings.nav.parental_controls_hint', hasParental),
    ],
  },
  {
    key: 'Security',
    icon: 'shield-checkmark-outline',
    pages: [
      navPage('Two-factor authentication', 'webui.settings.nav.two_factor_authentication_hint'),
      navPage("Where you're signed in", 'webui.settings.security.sessions_hint'),
      navPage('Account activity', 'webui.settings.security.account_activity_hint'),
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
      navPage('Timelines', 'webui.settings.nav.timelines_hint'),
      navPage('Discover', 'webui.settings.nav.discover_hint'),
      navPage('Media', 'webui.settings.nav.media_hint'),
      navPage('Accessibility', 'webui.settings.nav.accessibility_hint'),
      navPage('Translation', 'webui.settings.nav.translation_hint'),
    ],
  },
  {
    key: 'Apps and data',
    icon: 'apps-outline',
    pages: [
      navPage('Applications', 'webui.settings.nav.applications_hint'),
      navPage('Developers', 'webui.settings.nav.developers_hint', hasDevelopers),
      navPage('Import', 'webui.settings.nav.import_hint'),
      navPage('Export', 'webui.settings.nav.export_hint'),
    ],
  },
]

const SETTINGS: SearchEntry[] = [
  { label: 'Storage', labelKey: 'webui.settings.account.storage', page: 'Account', terms: 'space quota usage disk' },
  {
    label: 'Sign out everywhere else',
    labelKey: 'webui.settings.password.sign_out_everywhere',
    page: 'Password',
    terms: 'log out sessions devices',
  },
  {
    label: 'Posts I write are in',
    labelKey: 'webui.settings.language.post_language',
    page: 'Language',
    terms: 'posting language default compose',
  },
  {
    label: 'Profile photo',
    labelKey: 'webui.settings.profile_edit.profile_photo',
    page: 'Edit profile',
    terms: 'avatar picture image',
  },
  { label: 'Name', labelKey: 'webui.common.name', page: 'Edit profile', terms: 'display name' },
  { label: 'Website', labelKey: 'webui.common.website', page: 'Links', terms: 'link url homepage' },
  {
    label: 'Fields',
    labelKey: 'webui.settings.nav.fields',
    page: 'Links',
    terms: 'links profile fields mastodon verified check rel me',
  },
  {
    label: 'Verify links',
    labelKey: 'webui.settings.nav.verify_links',
    page: 'Links',
    terms: 'verified green check rel me',
  },
  { label: 'Bio', labelKey: 'webui.common.bio', page: 'Edit profile', terms: 'about description' },
  { label: 'Pronouns', labelKey: 'webui.settings.profile_edit.pronouns', page: 'Edit profile', terms: 'he she they' },
  {
    label: 'Show your first pinned post bigger',
    labelKey: 'webui.settings.profile_layout.show_pin_bigger',
    page: 'Profile layout',
    terms: 'pinned large',
  },
  {
    label: 'Start on',
    labelKey: 'webui.settings.profile_layout.start_on',
    page: 'Profile layout',
    terms: 'default tab',
  },
  {
    label: 'Show the Shares tab',
    labelKey: 'webui.settings.profile_layout.show_shares',
    page: 'Profile layout',
    terms: 'reblogs boosts',
  },
  {
    label: 'Let visitors switch views',
    labelKey: 'webui.settings.profile_layout.switch_views',
    page: 'Profile layout',
    terms: 'grid list',
  },
  {
    label: 'Show my portfolio',
    labelKey: 'webui.settings.portfolio.show_portfolio',
    page: 'Portfolio',
    terms: 'site website gallery',
  },
  { label: 'Theme', labelKey: 'webui.settings.nav.theme', page: 'Portfolio', terms: 'dark light' },
  { label: 'Title font', labelKey: 'webui.settings.portfolio.title_font', page: 'Portfolio', terms: 'typeface' },
  { label: 'Tagline', labelKey: 'webui.settings.portfolio.tagline', page: 'Portfolio' },
  { label: 'RSS feed', labelKey: 'webui.settings.portfolio.rss_feed', page: 'Portfolio', terms: 'feed' },
  {
    label: 'Private account',
    labelKey: 'webui.settings.privacy.private_account',
    page: 'Privacy',
    terms: 'locked lock approve followers requests',
  },
  {
    label: 'Search engine indexing',
    labelKey: 'webui.settings.privacy.search_indexing',
    page: 'Privacy',
    terms: 'google crawl seo',
  },
  {
    label: 'Show posts in search',
    labelKey: 'webui.settings.privacy.show_in_search',
    page: 'Privacy',
    terms: 'indexable',
  },
  {
    label: 'Suggest my account',
    labelKey: 'webui.settings.privacy.suggest_account',
    page: 'Privacy',
    terms: 'suggestions recommended',
  },
  {
    label: 'Messages from anyone',
    labelKey: 'webui.settings.privacy.messages_from_anyone',
    page: 'Privacy',
    terms: 'direct messages dm',
  },
  { label: 'Show followers', labelKey: 'webui.settings.privacy.show_followers', page: 'Privacy', terms: 'count hide' },
  { label: 'Show following', labelKey: 'webui.settings.privacy.show_following', page: 'Privacy', terms: 'count hide' },
  { label: 'Allow embeds', labelKey: 'webui.settings.privacy.allow_embeds', page: 'Privacy', terms: 'embed iframe' },
  { label: 'Atom feed', labelKey: 'webui.settings.privacy.atom_feed', page: 'Privacy', terms: 'rss' },
  {
    label: 'Who can feature you',
    labelKey: 'webui.settings.privacy.who_can_feature',
    page: 'Privacy',
    terms: 'featured collections',
  },
  {
    label: 'Who can quote your posts',
    labelKey: 'webui.settings.privacy.who_can_quote',
    page: 'Privacy',
    terms: 'quotes',
  },
  {
    label: 'Who can add your posts to collections',
    labelKey: 'webui.settings.privacy.who_can_collect',
    page: 'Privacy',
    terms: 'collect',
  },
  {
    label: 'Deactivate account',
    labelKey: 'webui.settings.security.deactivate',
    page: 'Security',
    terms: 'disable pause hide',
  },
  { label: 'Delete account', labelKey: 'webui.settings.security.delete', page: 'Security', terms: 'remove close' },
  {
    label: 'Recovery codes',
    labelKey: 'webui.settings.security_two_factor.recovery_codes',
    page: 'Two-factor authentication',
    terms: 'backup codes',
  },
  { label: 'Likes', labelKey: 'webui.common.likes', page: 'Notifications' },
  { label: 'Comments', labelKey: 'webui.common.comments', page: 'Notifications', terms: 'replies' },
  { label: 'Mentions', labelKey: 'webui.settings.shared.mentions', page: 'Notifications' },
  { label: 'Follows', labelKey: 'webui.settings.notifications.follow', page: 'Notifications', terms: 'followers' },
  { label: 'Collections', labelKey: 'webui.common.collections', page: 'Notifications' },
  { label: 'Starter kits', labelKey: 'webui.settings.shared.starter_kits', page: 'Notifications' },
  {
    label: 'Push notifications',
    labelKey: 'webui.settings.notifications.push',
    page: 'Notifications',
    terms: 'browser device',
  },
  {
    label: 'When likes arrive',
    labelKey: 'webui.settings.group_notifications.when_likes_arrive',
    page: 'Group notifications',
    terms: 'groups daily summary bundle',
  },
  {
    label: 'Muted posts',
    labelKey: 'webui.settings.group_notifications.muted_posts',
    page: 'Group notifications',
    terms: 'groups mute',
  },
  {
    label: 'Show shares',
    labelKey: 'webui.settings.timelines.show_shares',
    page: 'Timelines',
    terms: 'reblogs boosts',
  },
  {
    label: 'Only photo shares',
    labelKey: 'webui.settings.timelines.photo_shares',
    page: 'Timelines',
    terms: 'reblogs boosts',
  },
  {
    label: 'Personalize Discover',
    labelKey: 'webui.settings.discover.personalize',
    page: 'Discover',
    terms: 'recommendations',
  },
  {
    label: 'Default license',
    labelKey: 'webui.settings.media.default_license',
    page: 'Media',
    terms: 'creative commons copyright',
  },
  {
    label: 'Require image descriptions',
    labelKey: 'webui.settings.media.require_descriptions',
    page: 'Media',
    terms: 'alt text',
  },
  {
    label: 'Show camera details on my posts',
    labelKey: 'webui.settings.media.show_camera_posts',
    page: 'Media',
    terms: 'exif metadata',
  },
  { label: 'Include date taken', labelKey: 'webui.settings.media.include_date', page: 'Media', terms: 'exif' },
  { label: 'Show camera details', labelKey: 'webui.settings.media.show_camera', page: 'Media', terms: 'exif metadata' },
  {
    label: 'Reduce motion',
    labelKey: 'webui.settings.accessibility.reduce_motion',
    page: 'Accessibility',
    terms: 'animations',
  },
  {
    label: 'Languages I read',
    labelKey: 'webui.settings.translation.languages_read',
    page: 'Translation',
    terms: 'translate language',
  },
  {
    label: 'Translate automatically',
    labelKey: 'webui.settings.translation.translate_auto',
    page: 'Translation',
    terms: 'auto translation captions',
  },
  {
    label: 'Downloaded to this device',
    labelKey: 'webui.settings.translation.downloaded_to_device',
    page: 'Translation',
    terms: 'translation models storage',
  },
  { label: 'High contrast', labelKey: 'webui.settings.accessibility.high_contrast', page: 'Accessibility' },
  {
    label: 'Screen reader mode',
    labelKey: 'webui.settings.accessibility.screen_reader',
    page: 'Accessibility',
    terms: 'voiceover',
  },
  {
    label: 'Turn off video autoplay',
    labelKey: 'webui.settings.accessibility.video_autoplay_off',
    page: 'Accessibility',
    terms: 'videos',
  },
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
  Applications: 'apps oauth revoke',
  Developers: 'api tokens',
  Import: 'instagram',
  Export: 'download backup data',
}

export function pageLabel(key: SettingsPageKey, t: Translate = i18n.global.t): string {
  return t(PAGE_LABELS[key])
}

export function settingsRoute(key: SettingsPageKey): RouteLocationRaw {
  return { name: ROUTES[key] }
}

export function settingsParent(key: SettingsPageKey): { to: RouteLocationRaw; label: string } | null {
  const parent = PARENTS[key]
  return parent ? { to: settingsRoute(parent), label: pageLabel(parent) } : null
}

export function settingsGroup(key: SettingsPageKey): SettingsNavGroup | undefined {
  return SETTINGS_GROUPS.find((group) => group.key === key)
}

export function visiblePages(group: SettingsNavGroup, settings: AccountSettings | undefined): SettingsNavPage[] {
  return group.pages.filter((page) => !page.when || page.when(settings))
}

function trail(key: SettingsPageKey, includeSelf: boolean): string {
  const parts: string[] = includeSelf ? [pageLabel(key)] : []
  let current = PARENTS[key]
  while (current && current !== 'Settings') {
    parts.unshift(pageLabel(current))
    current = PARENTS[current]
  }
  return parts.join(' › ')
}

function entries(settings: AccountSettings | undefined): SearchEntry[] {
  const pages: SearchEntry[] = []
  for (const group of SETTINGS_GROUPS) {
    pages.push({ label: group.key, labelKey: PAGE_LABELS[group.key], page: group.key })
    for (const page of visiblePages(group, settings)) {
      pages.push({
        label: page.key,
        labelKey: PAGE_LABELS[page.key],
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
  ] as const) {
    pages.push({ label: key, labelKey: PAGE_LABELS[key], page: key, terms: PAGE_TERMS[key] })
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
  const text = i18n.global.t(entry.labelKey)
  const label = normalize(text)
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
  const haystack = normalize(`${text} ${entry.terms ?? ''} ${trail(entry.page, true)}`)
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
    .toSorted(
      (a, b) =>
        a.score - b.score ||
        i18n.global.t(a.entry.labelKey).length - i18n.global.t(b.entry.labelKey).length ||
        a.index - b.index,
    )
    .slice(0, limit)
    .map(({ entry }) => ({
      id: `${entry.page}:${entry.label}`,
      label: i18n.global.t(entry.labelKey),
      trail: entry.setting ? trail(entry.page, true) : trail(entry.page, false) || pageLabel('Settings'),
      to: entry.setting
        ? { name: ROUTES[entry.page], query: { [SETTING_QUERY]: entry.label } }
        : settingsRoute(entry.page),
    }))
}
