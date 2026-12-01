import type { AdminArea, AdminCountKey, AdminSession, StaffArea } from '@/types/admin'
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
        legacy: '/i/admin/reports',
        count: 'reports',
      },
      {
        key: 'autospam',
        label: 'Autospam',
        icon: 'shield-checkmark-outline',
        area: 'autospam',
        legacy: '/i/admin/autospam/home',
        count: 'autospam',
      },
      {
        key: 'appeals',
        label: 'Appeals',
        icon: 'hammer-outline',
        area: 'appeals',
        legacy: '/i/admin/reports/appeals',
        count: 'appeals',
      },
      {
        key: 'messages',
        label: 'Messages',
        icon: 'mail-outline',
        area: 'messages',
        legacy: '/i/admin/messages/home',
        count: 'messages',
      },
    ],
  },
  {
    label: 'People',
    items: [
      { key: 'users', label: 'Users', icon: 'people-outline', area: 'users.view', legacy: '/i/admin/users/list' },
      { key: 'roles', label: 'Roles', icon: 'key-outline', area: 'roles', route: 'adminRoles' },
      {
        key: 'onboarding',
        label: 'Onboarding',
        icon: 'person-add-outline',
        area: 'onboarding',
        legacy: '/i/admin/curated-onboarding/home',
        count: 'onboarding',
      },
      {
        key: 'signups',
        label: 'Signup protection',
        icon: 'lock-closed-outline',
        area: 'signups',
        legacy: '/i/admin/registration-blocks',
      },
    ],
  },
  {
    label: 'Content',
    items: [
      { key: 'posts', label: 'Posts', icon: 'image-outline', area: 'posts', legacy: '/i/admin/statuses/list' },
      { key: 'stories', label: 'Stories', icon: 'aperture-outline', area: 'stories', legacy: '/i/admin/stories/list' },
      { key: 'groups', label: 'Groups', icon: 'people-circle-outline', area: 'groups' },
      {
        key: 'hashtags',
        label: 'Hashtags',
        icon: 'pricetag-outline',
        area: 'hashtags',
        legacy: '/i/admin/hashtags/home',
      },
      {
        key: 'emoji',
        label: 'Custom emoji',
        icon: 'happy-outline',
        area: 'emoji',
        legacy: '/i/admin/custom-emoji/home',
      },
    ],
  },
  {
    label: 'Federation',
    items: [
      { key: 'servers', label: 'Servers', icon: 'earth-outline', area: 'servers', legacy: '/i/admin/instances' },
      { key: 'delivery', label: 'Delivery', icon: 'paper-plane-outline', area: 'delivery' },
      {
        key: 'directory',
        label: 'Directory',
        icon: 'compass-outline',
        area: 'directory',
        legacy: '/i/admin/directory/home',
      },
    ],
  },
  {
    label: 'Server',
    items: [
      { key: 'settings', label: 'Settings', icon: 'settings-outline', area: 'settings', legacy: '/i/admin/settings' },
      { key: 'pages', label: 'Pages', icon: 'document-text-outline', area: 'pages', legacy: '/i/admin/settings/pages' },
      { key: 'newsroom', label: 'Newsroom', icon: 'megaphone-outline', area: 'newsroom', legacy: '/i/admin/newsroom' },
      { key: 'apps', label: 'Apps', icon: 'apps-outline', area: 'apps', legacy: '/i/admin/apps/home' },
      {
        key: 'queues',
        label: 'Queues',
        icon: 'layers-outline',
        area: 'queues',
        legacy: (session) => session.links.horizon,
      },
      {
        key: 'diagnostics',
        label: 'Diagnostics',
        icon: 'pulse-outline',
        area: 'diagnostics',
        legacy: '/i/admin/diagnostics/home',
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
      { key: 'signups', label: 'Signup protection', hint: 'Rules and IP data' },
    ],
  },
  {
    label: 'Content',
    areas: [
      { key: 'posts', label: 'Posts', hint: 'Remove posts, add warnings' },
      { key: 'stories', label: 'Stories', hint: 'Remove stories, story settings' },
      { key: 'groups', label: 'Groups', hint: 'Hide or suspend groups, group settings' },
      { key: 'hashtags', label: 'Hashtags', hint: 'Trending, search and warnings' },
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
