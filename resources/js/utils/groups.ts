import type { RouteLocationRaw } from 'vue-router'
import type { GroupMembership, GroupRole } from '@/types/groups'
import type { IconName } from '@/utils/ionicons'

export type GroupTab = 'discussion' | 'media' | 'topics' | 'members' | 'about'

export const GROUP_TABS: { key: GroupTab; label: string }[] = [
  { key: 'discussion', label: 'Discussion' },
  { key: 'media', label: 'Media' },
  { key: 'topics', label: 'Topics' },
  { key: 'members', label: 'Members' },
  { key: 'about', label: 'About' },
]

const MEMBERSHIP: Record<GroupMembership, { label: string; icon: IconName; hint: string }> = {
  public: {
    label: 'Public',
    icon: 'earth-outline',
    hint: 'Anyone can join and see posts',
  },
  local: {
    label: 'Server-only',
    icon: 'server-outline',
    hint: 'Only people on this server can join and see posts',
  },
  private: {
    label: 'Private',
    icon: 'lock-closed-outline',
    hint: 'Admins approve requests and only members see posts',
  },
}

const ROLES: Record<GroupRole, string> = {
  founder: 'Founder',
  admin: 'Admin',
  moderator: 'Moderator',
  member: 'Member',
}

export function membershipLabel(membership: GroupMembership): string {
  return MEMBERSHIP[membership].label
}

export function membershipIcon(membership: GroupMembership): IconName {
  return MEMBERSHIP[membership].icon
}

export function membershipHint(membership: GroupMembership): string {
  return MEMBERSHIP[membership].hint
}

export function roleLabel(role: GroupRole | null): string {
  return role ? ROLES[role] : ''
}

export function groupTint(id: string): string {
  let hash = 0
  for (const char of id) {
    hash = (hash * 31 + char.charCodeAt(0)) % 360
  }
  return `linear-gradient(135deg, hsl(${hash} 70% 62% / 0.38), hsl(${(hash + 48) % 360} 70% 56% / 0.22))`
}

export function groupRoute(id: string, tab: GroupTab = 'discussion'): RouteLocationRaw {
  return tab === 'discussion' ? { name: 'group', params: { id } } : { name: 'groupTab', params: { id, tab } }
}

export function groupPostRoute(groupId: string, postId: string): RouteLocationRaw {
  return { name: 'groupPost', params: { id: groupId, postId } }
}

export function groupTopicRoute(groupId: string, tag: string): RouteLocationRaw {
  return { name: 'groupTopic', params: { id: groupId, tag } }
}

export function groupPostUrl(groupId: string, postId: string): string {
  return new URL(`/groups/${groupId}/p/${postId}`, window.location.origin).toString()
}
