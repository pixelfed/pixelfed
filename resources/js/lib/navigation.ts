import { appConfig } from '@/lib/config'
import type { IconName } from '@/utils/ionicons'

/**
 * Every name the main navigation shows or reads out, kept in one table so
 * translations only have to swap this.
 */
export const NAV_LABELS = {
  pixelfedHome: `${appConfig.name} home`,
  home: 'Home',
  search: 'Search',
  discover: 'Discover',
  groups: 'Groups',
  messages: 'Messages',
  notifications: 'Notifications',
  create: 'Create',
  profile: 'Profile',
  login: 'Log in',
  more: 'More',
  moreUnread: 'More, new notifications in your other accounts',
} as const

export type NavLabelKey = keyof typeof NAV_LABELS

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
