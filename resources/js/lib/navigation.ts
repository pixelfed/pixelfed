import { i18n } from '@/i18n'
import type { IconName } from '@/utils/ionicons'

export const NAV_LABEL_KEYS = {
  pixelfedHome: 'webui.layouts.nav.pixelfed_home',
  home: 'webui.common.home',
  search: 'webui.common.search',
  discover: 'webui.layouts.nav.discover',
  groups: 'webui.layouts.nav.groups',
  messages: 'webui.layouts.nav.messages',
  notifications: 'webui.layouts.nav.notifications',
  create: 'webui.layouts.nav.create',
  profile: 'webui.common.profile',
  login: 'webui.common.log_in',
  more: 'webui.common.more',
  moreUnread: 'webui.layouts.nav.more_unread',
} as const

/**
 * Every name the main navigation shows or reads out. Each property resolves
 * in the active locale when it is read, so read it while rendering.
 */
export const NAV_LABELS = Object.defineProperties(
  {},
  Object.fromEntries(
    Object.entries(NAV_LABEL_KEYS).map(([name, key]) => [name, { enumerable: true, get: () => i18n.global.t(key) }]),
  ),
) as { readonly [K in keyof typeof NAV_LABEL_KEYS]: string }
export type NavLabelKey = keyof typeof NAV_LABEL_KEYS

export type NavKey = 'home' | 'search' | 'discover' | 'groups' | 'messages' | 'notifications'

export interface NavItem {
  key: NavKey
  label: string
  to: string
  icon: IconName
  activeIcon: IconName
  badge: number
}

export const NAV_ROUTES: Record<NavKey, Omit<NavItem, 'key' | 'label' | 'badge'>> = {
  home: { to: '/', icon: 'home-outline', activeIcon: 'home' },
  search: { to: '/search', icon: 'search-outline', activeIcon: 'search' },
  discover: { to: '/discover', icon: 'compass-outline', activeIcon: 'compass' },
  groups: { to: '/groups', icon: 'people-outline', activeIcon: 'people' },
  messages: { to: '/messages', icon: 'paper-plane-outline', activeIcon: 'paper-plane' },
  notifications: { to: '/notifications', icon: 'notifications-outline', activeIcon: 'notifications' },
}
