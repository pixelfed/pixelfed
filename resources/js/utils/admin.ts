import type {
  AdminArea,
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
} from '@/types/admin'
import { i18n } from '@/i18n'
import type { IconName } from '@/utils/ionicons'

function tr(key: string, named?: Record<string, unknown>, plural?: number): string {
  return plural === undefined ? i18n.global.t(key, named ?? {}) : i18n.global.t(key, named ?? {}, plural)
}

/** Copies `base` and adds text properties that resolve in the active locale each time they are read. */
function lazy<T extends object, K extends string>(base: T, keys: Record<K, string>): T & Record<K, string> {
  const out = { ...base }
  for (const [prop, key] of Object.entries<string>(keys)) {
    Object.defineProperty(out, prop, { enumerable: true, get: () => tr(key) })
  }
  return out as T & Record<K, string>
}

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
    items: [
      lazy({ key: 'overview', icon: 'grid-outline', area: 'users.view', route: 'adminOverview' } as const, {
        label: 'webui.admin.helpers.overview',
      }),
    ],
  },
  lazy(
    {
      items: [
        lazy(
          { key: 'reports', icon: 'flag-outline', area: 'reports', route: 'adminReports', count: 'reports' } as const,
          { label: 'webui.admin.helpers.reports' },
        ),
        lazy(
          {
            key: 'autospam',
            icon: 'shield-checkmark-outline',
            area: 'autospam',
            route: 'adminAutospam',
            count: 'autospam',
          } as const,
          { label: 'webui.admin.helpers.autospam' },
        ),
        lazy(
          { key: 'appeals', icon: 'hammer-outline', area: 'appeals', route: 'adminAppeals', count: 'appeals' } as const,
          { label: 'webui.admin.helpers.appeals' },
        ),
        lazy(
          {
            key: 'messages',
            icon: 'mail-outline',
            area: 'messages',
            route: 'adminMessages',
            count: 'messages',
          } as const,
          { label: 'webui.admin.helpers.messages' },
        ),
      ],
    },
    { label: 'webui.admin.helpers.moderation' },
  ),
  lazy(
    {
      items: [
        lazy({ key: 'users', icon: 'people-outline', area: 'users.view', route: 'adminUsers' } as const, {
          label: 'webui.admin.helpers.users',
        }),
        lazy({ key: 'networks', icon: 'git-network-outline', area: 'users.view', route: 'adminNetworks' } as const, {
          label: 'webui.admin.helpers.networks',
        }),
        lazy({ key: 'roles', icon: 'key-outline', area: 'roles', route: 'adminRoles' } as const, {
          label: 'webui.admin.helpers.roles',
        }),
        lazy(
          {
            key: 'onboarding',
            icon: 'person-add-outline',
            area: 'onboarding',
            route: 'adminOnboarding',
            count: 'onboarding',
          } as const,
          { label: 'webui.admin.helpers.onboarding' },
        ),
        lazy({ key: 'invites', icon: 'link-outline', area: 'settings', route: 'adminInvites' } as const, {
          label: 'webui.admin.helpers.invites',
        }),
        lazy({ key: 'signups', icon: 'lock-closed-outline', area: 'signups', route: 'adminSignups' } as const, {
          label: 'webui.admin.helpers.signup_protection',
        }),
      ],
    },
    { label: 'webui.admin.helpers.people' },
  ),
  lazy(
    {
      items: [
        lazy({ key: 'posts', icon: 'image-outline', area: 'posts', route: 'adminPosts' } as const, {
          label: 'webui.common.posts',
        }),
        lazy({ key: 'stories', icon: 'aperture-outline', area: 'stories', route: 'adminStories' } as const, {
          label: 'webui.admin.helpers.stories',
        }),
        lazy({ key: 'groups', icon: 'people-circle-outline', area: 'groups', route: 'adminGroups' } as const, {
          label: 'webui.admin.helpers.groups',
        }),
        lazy({ key: 'kits', icon: 'albums-outline', area: 'kits', route: 'adminKits' } as const, {
          label: 'webui.admin.helpers.starter_kits',
        }),
        lazy({ key: 'hashtags', icon: 'pricetag-outline', area: 'hashtags', route: 'adminHashtags' } as const, {
          label: 'webui.common.hashtags',
        }),
        lazy(
          { key: 'places', icon: 'location-outline', area: 'places', route: 'adminPlaces', count: 'places' } as const,
          { label: 'webui.admin.helpers.places' },
        ),
        lazy({ key: 'discover', icon: 'sparkles-outline', area: 'discover', route: 'adminDiscover' } as const, {
          label: 'webui.admin.helpers.discover',
        }),
        lazy({ key: 'emoji', icon: 'happy-outline', area: 'emoji', route: 'adminEmoji' } as const, {
          label: 'webui.admin.helpers.custom_emoji',
        }),
      ],
    },
    { label: 'webui.admin.helpers.content' },
  ),
  lazy(
    {
      items: [
        lazy({ key: 'servers', icon: 'earth-outline', area: 'servers', route: 'adminServers' } as const, {
          label: 'webui.admin.helpers.servers',
        }),
        lazy({ key: 'delivery', icon: 'paper-plane-outline', area: 'delivery', route: 'adminDelivery' } as const, {
          label: 'webui.admin.helpers.delivery',
        }),
        lazy({ key: 'directory', icon: 'compass-outline', area: 'directory', route: 'adminDirectory' } as const, {
          label: 'webui.admin.helpers.directory',
        }),
      ],
    },
    { label: 'webui.admin.helpers.federation' },
  ),
  lazy(
    {
      items: [
        lazy({ key: 'settings', icon: 'settings-outline', area: 'settings', route: 'adminSettings' } as const, {
          label: 'webui.common.settings',
        }),
        lazy({ key: 'pages', icon: 'document-text-outline', area: 'pages', route: 'adminPages' } as const, {
          label: 'webui.admin.helpers.pages',
        }),
        lazy({ key: 'newsroom', icon: 'megaphone-outline', area: 'newsroom', route: 'adminNewsroom' } as const, {
          label: 'webui.admin.helpers.newsroom',
        }),
        lazy({ key: 'apps', icon: 'apps-outline', area: 'apps', route: 'adminApps', count: 'apps' } as const, {
          label: 'webui.admin.helpers.apps',
        }),
        lazy({ key: 'queues', icon: 'layers-outline', area: 'queues', route: 'adminQueues' } as const, {
          label: 'webui.admin.helpers.queues',
        }),
        lazy({ key: 'diagnostics', icon: 'pulse-outline', area: 'diagnostics', route: 'adminDiagnostics' } as const, {
          label: 'webui.admin.helpers.diagnostics',
        }),
      ],
    },
    { label: 'webui.common.server' },
  ),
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
  lazy(
    {
      areas: [
        lazy({ key: 'reports' } as const, {
          label: 'webui.admin.helpers.reports',
          hint: 'webui.admin.helpers.area_reports_hint',
        }),
        lazy({ key: 'autospam' } as const, {
          label: 'webui.admin.helpers.autospam',
          hint: 'webui.admin.helpers.area_autospam_hint',
        }),
        lazy({ key: 'appeals' } as const, {
          label: 'webui.admin.helpers.appeals',
          hint: 'webui.admin.helpers.area_appeals_hint',
        }),
        lazy({ key: 'messages' } as const, {
          label: 'webui.admin.helpers.messages',
          hint: 'webui.admin.helpers.area_messages_hint',
        }),
      ],
    },
    { label: 'webui.admin.helpers.moderation' },
  ),
  lazy(
    {
      areas: [
        lazy({ key: 'users.view' } as const, {
          label: 'webui.admin.helpers.area_users_view',
          hint: 'webui.admin.helpers.area_users_view_hint',
        }),
        lazy({ key: 'users.act' } as const, {
          label: 'webui.admin.helpers.area_users_act',
          hint: 'webui.admin.helpers.area_users_act_hint',
        }),
        lazy({ key: 'onboarding' } as const, {
          label: 'webui.admin.helpers.onboarding',
          hint: 'webui.admin.helpers.area_onboarding_hint',
        }),
        lazy({ key: 'signups' } as const, {
          label: 'webui.admin.helpers.signup_protection',
          hint: 'webui.admin.helpers.area_signups_hint',
        }),
      ],
    },
    { label: 'webui.admin.helpers.people' },
  ),
  lazy(
    {
      areas: [
        lazy({ key: 'posts' } as const, { label: 'webui.common.posts', hint: 'webui.admin.helpers.area_posts_hint' }),
        lazy({ key: 'stories' } as const, {
          label: 'webui.admin.helpers.stories',
          hint: 'webui.admin.helpers.area_stories_hint',
        }),
        lazy({ key: 'groups' } as const, {
          label: 'webui.admin.helpers.groups',
          hint: 'webui.admin.helpers.area_groups_hint',
        }),
        lazy({ key: 'kits' } as const, {
          label: 'webui.admin.helpers.starter_kits',
          hint: 'webui.admin.helpers.area_kits_hint',
        }),
        lazy({ key: 'hashtags' } as const, {
          label: 'webui.common.hashtags',
          hint: 'webui.admin.helpers.area_hashtags_hint',
        }),
        lazy({ key: 'places' } as const, {
          label: 'webui.admin.helpers.places',
          hint: 'webui.admin.helpers.area_places_hint',
        }),
        lazy({ key: 'discover' } as const, {
          label: 'webui.admin.helpers.discover',
          hint: 'webui.admin.helpers.area_discover_hint',
        }),
        lazy({ key: 'emoji' } as const, {
          label: 'webui.admin.helpers.custom_emoji',
          hint: 'webui.admin.helpers.area_emoji_hint',
        }),
      ],
    },
    { label: 'webui.admin.helpers.content' },
  ),
  lazy(
    {
      areas: [
        lazy({ key: 'servers' } as const, {
          label: 'webui.admin.helpers.servers',
          hint: 'webui.admin.helpers.area_servers_hint',
        }),
        lazy({ key: 'delivery' } as const, {
          label: 'webui.admin.helpers.delivery',
          hint: 'webui.admin.helpers.area_delivery_hint',
        }),
        lazy({ key: 'directory' } as const, {
          label: 'webui.admin.helpers.directory',
          hint: 'webui.admin.helpers.area_directory_hint',
        }),
      ],
    },
    { label: 'webui.admin.helpers.federation' },
  ),
  lazy(
    {
      areas: [
        lazy({ key: 'pages' } as const, {
          label: 'webui.admin.helpers.pages',
          hint: 'webui.admin.helpers.area_pages_hint',
        }),
        lazy({ key: 'newsroom' } as const, {
          label: 'webui.admin.helpers.newsroom',
          hint: 'webui.admin.helpers.area_newsroom_hint',
        }),
        lazy({ key: 'apps' } as const, {
          label: 'webui.admin.helpers.apps',
          hint: 'webui.admin.helpers.area_apps_hint',
        }),
        lazy({ key: 'queues' } as const, {
          label: 'webui.admin.helpers.queues',
          hint: 'webui.admin.helpers.area_queues_hint',
        }),
      ],
    },
    { label: 'webui.common.server' },
  ),
]

export const STAFF_AREA_COUNT = STAFF_AREA_GROUPS.reduce((total, group) => total + group.areas.length, 0)

export const COUNT_LABELS: Record<AdminCountKey, string> = lazy(
  {},
  {
    reports: 'webui.admin.helpers.reports',
    autospam: 'webui.admin.helpers.autospam',
    appeals: 'webui.admin.helpers.appeals',
    onboarding: 'webui.admin.helpers.onboarding',
    email: 'webui.admin.helpers.count_email',
    messages: 'webui.admin.helpers.messages',
    apps: 'webui.admin.helpers.count_apps',
    places: 'webui.admin.helpers.count_places',
  },
)

export const RULE_TYPE_LABELS: Record<string, string> = lazy(
  {},
  {
    ip: 'webui.admin.helpers.rule_ip',
    email: 'webui.common.email',
    email_domain: 'webui.admin.helpers.rule_email_domain',
    username: 'webui.common.username',
    asn: 'webui.admin.helpers.rule_network',
    country: 'webui.common.country',
  },
)

export function compactNumber(value: number | null | undefined): string {
  const n = value ?? 0
  if (n < 100_000) {
    return new Intl.NumberFormat().format(n)
  }
  return new Intl.NumberFormat(undefined, { notation: 'compact', maximumFractionDigits: n < 1_000_000 ? 0 : 2 }).format(
    n,
  )
}

export const REPORT_REASON_LABELS: Record<string, string> = lazy(
  {},
  {
    spam: 'webui.admin.helpers.reason_spam',
    sensitive: 'webui.common.sensitive',
    abusive: 'webui.admin.helpers.reason_abusive',
    underage: 'webui.admin.helpers.reason_underage',
    violence: 'webui.admin.helpers.reason_violence',
    copyright: 'webui.admin.helpers.reason_copyright',
    impersonation: 'webui.admin.helpers.reason_impersonation',
    scam: 'webui.admin.helpers.reason_scam',
    terrorism: 'webui.admin.helpers.reason_terrorism',
    other: 'webui.common.other',
  },
)

export function reasonLabel(reason: string | null | undefined): string {
  return REPORT_REASON_LABELS[reason ?? 'other'] ?? tr('webui.common.other')
}

export const REPORT_KIND_LABELS: Record<ReportKind, string> = lazy(
  {},
  {
    post: 'webui.admin.helpers.kind_post',
    comment: 'webui.common.comment',
    account: 'webui.common.account',
    story: 'webui.admin.helpers.kind_story',
    message: 'webui.common.message',
    other: 'webui.admin.helpers.kind_other',
  },
)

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
  const thing = tr(
    context.source === 'remote'
      ? context.posts === 1
        ? 'webui.admin.helpers.thing_post'
        : 'webui.admin.helpers.thing_posts'
      : THING_KEYS[context.kind],
  )
  const them = tr(
    context.posts === 1 || context.source === 'local'
      ? 'webui.admin.helpers.pronoun_it'
      : 'webui.admin.helpers.pronoun_them',
  )

  switch (action) {
    case 'dismiss':
      return { label: tr('webui.common.dismiss'), done: tr('webui.admin.helpers.dismissed') }
    case 'dismiss-domain':
      return {
        label: tr('webui.admin.helpers.dismiss_domain', {
          instance: context.instance ?? tr('webui.admin.helpers.this_server'),
        }),
        done: tr('webui.admin.helpers.dismissed'),
      }
    case 'dismiss-account':
      return { label: tr('webui.admin.helpers.dismiss_account', { who }), done: tr('webui.admin.helpers.dismissed') }
    case 'post.cw':
      return { label: tr('webui.admin.helpers.add_cw'), done: tr('webui.admin.helpers.cw_added') }
    case 'post.unlist':
      return { label: tr('webui.admin.helpers.hide_from_feeds'), done: tr('webui.admin.helpers.hidden_from_feeds') }
    case 'post.private':
      return {
        label: tr('webui.admin.helpers.make_followers_only'),
        done: tr('webui.admin.helpers.made_followers_only'),
      }
    case 'post.delete':
      return {
        label: tr('webui.admin.helpers.remove_thing', { thing }),
        confirm: tr('webui.admin.helpers.remove_thing', { thing }),
        body: tr('webui.admin.helpers.remove_body', { thing, who, them }),
        danger: true,
        done: tr('webui.admin.helpers.removed'),
      }
    case 'story.delete':
      return {
        label: tr('webui.admin.helpers.remove_story'),
        confirm: tr('webui.admin.helpers.remove_story'),
        body: tr('webui.admin.helpers.remove_story_body', { who }),
        danger: true,
        done: tr('webui.admin.helpers.story_removed'),
      }
    case 'story.delete-all':
      return {
        label: tr('webui.admin.helpers.remove_all_stories'),
        confirm: tr('webui.admin.helpers.remove_all_stories_confirm'),
        body: tr('webui.admin.helpers.remove_all_stories_body', { who }),
        danger: true,
        done: tr('webui.admin.helpers.stories_removed'),
      }
    case 'account.cw':
      return {
        label: tr('webui.admin.helpers.warn_all'),
        confirm: tr('webui.admin.helpers.warn_all_confirm'),
        body: tr('webui.admin.helpers.warn_all_body', { who }),
        done: tr('webui.admin.helpers.cws_added'),
      }
    case 'account.unlist':
      return {
        label: tr(context.source === 'remote' ? 'webui.admin.helpers.hide_all' : 'webui.admin.helpers.limit_account'),
        confirm: tr(
          context.source === 'remote' ? 'webui.admin.helpers.hide_all_confirm' : 'webui.admin.helpers.limit_account',
        ),
        body: tr('webui.admin.helpers.hide_all_body', { who }),
        done: tr('webui.admin.helpers.account_limited'),
      }
    case 'account.private':
      return {
        label: tr('webui.admin.helpers.private_all'),
        confirm: tr('webui.admin.helpers.make_followers_only'),
        body: tr('webui.admin.helpers.private_all_body', { who }),
        done: tr('webui.admin.helpers.posts_made_private'),
      }
    case 'account.delete':
      return {
        label: tr('webui.admin.helpers.delete_account'),
        confirm: tr('webui.admin.helpers.delete_account'),
        body: tr('webui.admin.helpers.delete_account_body', { who }),
        danger: true,
        done: tr('webui.admin.helpers.account_deleted'),
      }
    case 'account.block-delete':
      return {
        label: tr('webui.admin.helpers.block_delete_ip'),
        confirm: tr('webui.admin.helpers.block_delete_confirm'),
        body: tr('webui.admin.helpers.block_delete_ip_body', { who }),
        danger: true,
        done: tr('webui.admin.helpers.block_delete_ip_done'),
      }
    case 'account.block-username-delete':
      return {
        label: tr('webui.admin.helpers.block_delete_username_ip'),
        confirm: tr('webui.admin.helpers.block_delete_confirm'),
        body: tr('webui.admin.helpers.block_delete_username_ip_body', { who }),
        danger: true,
        done: tr('webui.admin.helpers.block_delete_username_ip_done'),
      }
  }
}

const THING_KEYS: Record<ReportKind, string> = {
  post: 'webui.admin.helpers.thing_post',
  comment: 'webui.admin.helpers.thing_comment',
  account: 'webui.admin.helpers.thing_account',
  story: 'webui.admin.helpers.thing_story',
  message: 'webui.admin.helpers.thing_message',
  other: 'webui.admin.helpers.thing_other',
}

export function signalLabel(signal: AutospamSignal): string {
  switch (signal.key) {
    case 'link':
      return tr('webui.admin.helpers.signal_link')
    case 'website':
      return tr('webui.admin.helpers.signal_website')
    case 'repeat':
      return tr('webui.admin.helpers.signal_repeat', { count: signal.value ?? 2 })
    case 'new_account':
      return tr(
        (
          {
            hour: 'webui.admin.helpers.signal_hour',
            day: 'webui.admin.helpers.signal_day',
            week: 'webui.admin.helpers.signal_week',
            months: 'webui.admin.helpers.signal_months',
          } as Record<string, string>
        )[String(signal.value)] ?? 'webui.admin.helpers.signal_new_account',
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
      return {
        what: tr('webui.admin.helpers.cw_added'),
        approve: tr('webui.admin.helpers.appeal_cw_approve'),
        approved: tr('webui.admin.helpers.appeal_cw_approved'),
      }
    case 'post.unlist':
      return {
        what: tr('webui.admin.helpers.hidden_from_feeds'),
        approve: tr('webui.admin.helpers.appeal_unlist_approve'),
        approved: tr('webui.admin.helpers.appeal_unlist_approved'),
      }
    case 'post.autospam':
      return {
        what: tr('webui.admin.helpers.appeal_autospam'),
        approve: tr('webui.admin.helpers.appeal_autospam_approve'),
        approved: tr('webui.admin.helpers.appeal_autospam_approved'),
      }
    case 'post.removed':
      return {
        what: tr('webui.admin.helpers.appeal_removed'),
        approve: null,
        approved: tr('webui.admin.helpers.appeal_accepted'),
      }
    case 'account.suspended':
      return {
        what: tr('webui.admin.helpers.appeal_suspended'),
        approve: tr('webui.admin.helpers.lift_suspension'),
        approved: tr('webui.admin.helpers.appeal_suspension_lifted'),
        keep: tr('webui.admin.helpers.appeal_keep_suspended'),
      }
    default:
      return {
        what: tr('webui.admin.helpers.appeal_default'),
        approve: null,
        approved: tr('webui.admin.helpers.appeal_accepted'),
      }
  }
}

function capability(key: MemberCapability, label: string, hint: string) {
  return lazy({ key } as const, { label, hint })
}

export const MEMBER_CAPABILITY_GROUPS: {
  label: string
  items: { key: MemberCapability; label: string; hint: string }[]
}[] = [
  lazy(
    {
      items: [
        capability('post', 'webui.admin.helpers.capability_post', 'webui.admin.helpers.capability_post_hint'),
        capability('stories', 'webui.admin.helpers.capability_stories', 'webui.admin.helpers.capability_stories_hint'),
        capability('links', 'webui.admin.helpers.capability_links', 'webui.admin.helpers.capability_links_hint'),
        capability('public', 'webui.admin.helpers.capability_public', 'webui.admin.helpers.capability_public_hint'),
      ],
    },
    { label: 'webui.admin.helpers.capability_posting' },
  ),
  lazy(
    {
      items: [
        capability('comment', 'webui.common.comment', 'webui.admin.helpers.capability_comment_hint'),
        capability('like', 'webui.admin.helpers.capability_like', 'webui.admin.helpers.capability_like_hint'),
        capability('follow', 'webui.admin.helpers.capability_follow', 'webui.admin.helpers.capability_follow_hint'),
        capability('dm', 'webui.admin.helpers.capability_dm', 'webui.admin.helpers.capability_dm_hint'),
      ],
    },
    { label: 'webui.admin.helpers.people' },
  ),
  lazy(
    {
      items: [
        capability(
          'discover',
          'webui.admin.helpers.capability_discover',
          'webui.admin.helpers.capability_discover_hint',
        ),
        capability(
          'trending',
          'webui.admin.helpers.capability_trending',
          'webui.admin.helpers.capability_trending_hint',
        ),
      ],
    },
    { label: 'webui.admin.helpers.capability_discovery' },
  ),
]

export const MEMBER_CAPABILITY_COUNT = MEMBER_CAPABILITY_GROUPS.reduce((total, group) => total + group.items.length, 0)

export const USER_SORTS: { key: UserSort; label: string; divided?: boolean }[] = [
  lazy({ key: 'newest' } as const, { label: 'webui.common.newest' }),
  lazy({ key: 'oldest' } as const, { label: 'webui.admin.helpers.sort_oldest' }),
  lazy({ key: 'most_posts', divided: true } as const, { label: 'webui.admin.helpers.sort_most_posts' }),
  lazy({ key: 'fewest_posts' } as const, { label: 'webui.admin.helpers.sort_fewest_posts' }),
  lazy({ key: 'most_followers', divided: true } as const, { label: 'webui.admin.helpers.sort_most_followers' }),
  lazy({ key: 'fewest_followers' } as const, { label: 'webui.admin.helpers.sort_fewest_followers' }),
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
  active: lazy({ dot: 'bg-line' }, { label: 'webui.common.active' }),
  new: lazy({ dot: 'bg-accent' }, { label: 'webui.admin.helpers.status_new' }),
  unverified: lazy({ dot: 'bg-mute' }, { label: 'webui.admin.helpers.status_unverified' }),
  flagged: lazy({ dot: 'bg-accent' }, { label: 'webui.admin.helpers.status_flagged' }),
  limited: lazy({ dot: 'bg-mute' }, { label: 'webui.admin.helpers.status_limited' }),
  suspended: lazy({ dot: 'bg-ink' }, { label: 'webui.admin.helpers.status_suspended' }),
  deactivated: lazy({ dot: 'bg-faint' }, { label: 'webui.admin.helpers.status_deactivated' }),
  deleting: lazy({ dot: 'bg-like' }, { label: 'webui.admin.helpers.status_deleting' }),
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
        label: tr('webui.admin.helpers.action_suspend'),
        done: tr('webui.admin.helpers.done_suspend', { who }),
        confirm: tr('webui.admin.helpers.action_suspend'),
        body: tr('webui.admin.helpers.body_suspend', { who }),
      }
    case 'update_suspension':
      return {
        label: tr('webui.admin.helpers.action_update_suspension'),
        done: tr('webui.admin.helpers.done_update_suspension', { who }),
        confirm: tr('webui.common.save'),
        body: tr('webui.admin.helpers.body_update_suspension', { who }),
      }
    case 'unsuspend':
      return {
        label: tr('webui.admin.helpers.lift_suspension'),
        done: tr('webui.admin.helpers.done_unsuspend', { who }),
        confirm: tr('webui.admin.helpers.lift_suspension'),
        body: tr('webui.admin.helpers.body_unsuspend', { who }),
      }
    case 'limit':
      return {
        label: tr('webui.admin.helpers.action_limit'),
        done: tr('webui.admin.helpers.done_limit', { who }),
        confirm: tr('webui.admin.helpers.action_limit'),
        body: tr('webui.admin.helpers.body_limit', { who }),
      }
    case 'unlimit':
      return {
        label: tr('webui.admin.helpers.action_unlimit'),
        done: tr('webui.admin.helpers.done_unlimit', { who }),
      }
    case 'verify_email':
      return {
        label: tr('webui.admin.helpers.action_verify_email'),
        done: tr('webui.admin.helpers.done_verify_email'),
      }
    case 'password_reset':
      return {
        label: tr('webui.admin.helpers.action_password_reset'),
        done: tr('webui.admin.helpers.done_password_reset'),
      }
    case 'cw':
      return { label: tr('webui.admin.helpers.action_cw'), done: tr('webui.admin.helpers.done_cw') }
    case 'uncw':
      return { label: tr('webui.admin.helpers.action_uncw'), done: tr('webui.admin.helpers.done_uncw') }
    case 'autolink_off':
      return {
        label: tr('webui.admin.helpers.action_autolink_off'),
        done: tr('webui.admin.helpers.done_autolink_off'),
      }
    case 'autolink_on':
      return {
        label: tr('webui.admin.helpers.action_autolink_on'),
        done: tr('webui.admin.helpers.done_autolink_on'),
      }
    case 'unlist':
      return { label: tr('webui.admin.helpers.hide_from_feeds'), done: tr('webui.admin.helpers.hidden_from_feeds') }
    case 'relist':
      return { label: tr('webui.admin.helpers.action_relist'), done: tr('webui.admin.helpers.done_relist') }
    case 'feed_hide':
      return {
        label: tr('webui.admin.helpers.action_feed_hide'),
        done: tr('webui.admin.helpers.done_feed_hide', { who }),
        confirm: tr('webui.admin.helpers.action_feed_hide_confirm'),
        body: tr('webui.admin.helpers.body_feed_hide', { who }),
      }
    case 'feed_show':
      return {
        label: tr('webui.admin.helpers.action_feed_show'),
        done: tr('webui.admin.helpers.done_feed_show', { who }),
      }
    case 'delete':
      return {
        label: tr('webui.admin.helpers.action_delete'),
        done: tr('webui.admin.helpers.done_delete', { who }),
        confirm: tr('webui.admin.helpers.delete_account'),
        body: tr('webui.admin.helpers.body_delete', { who }),
        danger: true,
      }
    case 'block_delete':
      return {
        label: tr('webui.admin.helpers.action_block_delete'),
        done: tr('webui.admin.helpers.done_block_delete', { who }),
        confirm: tr('webui.admin.helpers.block_delete_confirm'),
        body: tr('webui.admin.helpers.body_block_delete', { who }),
        danger: true,
      }
  }
}

export const SIGNUP_EXPIRY_OPTIONS: { key: SignupExpiry; label: string }[] = [
  lazy({ key: 'never' } as const, { label: 'webui.common.never' }),
  lazy({ key: '1h' } as const, { label: 'webui.admin.helpers.expiry_1h' }),
  lazy({ key: '24h' } as const, { label: 'webui.admin.helpers.expiry_24h' }),
  lazy({ key: '7d' } as const, { label: 'webui.admin.helpers.expiry_7d' }),
  lazy({ key: '30d' } as const, { label: 'webui.admin.helpers.expiry_30d' }),
  lazy({ key: '90d' } as const, { label: 'webui.admin.helpers.expiry_90d' }),
]

export const SIGNUP_RULE_FIELDS: Record<SignupRuleType, { placeholder: string; hint: string }> = {
  ip: lazy({ placeholder: '203.0.113.7\n198.51.100.0/24' }, { hint: 'webui.admin.helpers.rule_hint_ip' }),
  email: lazy({ placeholder: 'someone@example.com' }, { hint: 'webui.admin.helpers.rule_hint_email' }),
  email_domain: lazy({ placeholder: 'example.com' }, { hint: 'webui.admin.helpers.rule_hint_email_domain' }),
  username: lazy({ placeholder: 'promo' }, { hint: 'webui.admin.helpers.rule_hint_username' }),
  asn: lazy({ placeholder: 'AS9009' }, { hint: 'webui.admin.helpers.rule_hint_asn' }),
  country: lazy({ placeholder: 'RU' }, { hint: 'webui.admin.helpers.rule_hint_country' }),
}

export const SIGNUP_MATCH_HINTS: Record<SignupMatchType, string> = Object.defineProperties(
  { exact: '' },
  {
    wildcard: { enumerable: true, get: () => tr('webui.admin.helpers.match_hint_wildcard') },
    regex: { enumerable: true, get: () => tr('webui.admin.helpers.match_hint_regex') },
  },
) as Record<SignupMatchType, string>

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
    return tr('webui.admin.helpers.wait_none')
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
      return application.state === 'approved' || application.state === 'rejected'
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
    return tr('webui.admin.helpers.software_unknown')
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
      return delivery.next_attempt_at
        ? tr('webui.admin.helpers.state_paused_retry', { time: clockTime(delivery.next_attempt_at) })
        : tr('webui.admin.helpers.state_paused')
    case 'retrying':
      return tr('webui.admin.helpers.state_retrying')
    case 'stopped':
      return tr('webui.admin.helpers.state_stopped')
    case 'failing':
      return tr('webui.admin.helpers.state_failing', { count: delivery.failures })
    case 'limited':
      return tr('webui.admin.helpers.status_limited')
    case 'blocked':
      return tr('webui.common.blocked')
    default:
      return tr('webui.admin.helpers.state_healthy')
  }
}

export function formatSpan(seconds: number): string {
  if (seconds % 86400 === 0 && seconds >= 172800) {
    return tr('webui.admin.helpers.span_days', { count: seconds / 86400 })
  }
  const hours = Math.round(seconds / 3600)
  return tr('webui.admin.helpers.span_hours', { count: hours }, hours)
}
