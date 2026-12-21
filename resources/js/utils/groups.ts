import type { RouteLocationRaw } from 'vue-router'
import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
import type {
  Group,
  GroupActivity,
  GroupMembership,
  GroupNotification,
  GroupPost,
  GroupPrivateSoftware,
  GroupReportReason,
  GroupRole,
} from '@/types/groups'
import type { IconName } from '@/utils/ionicons'

const PREFIX = 'webui.groups.helpers.'

export type GroupTab = 'discussion' | 'media' | 'topics' | 'members' | 'about'

export const GROUP_PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp']

export function groupPhotoTypesText(t: Translate = i18n.global.t): string {
  return t(`${PREFIX}photo_types`)
}

export const GROUP_TABS: { key: GroupTab; label: string }[] = [
  { key: 'discussion', label: `${PREFIX}tab_discussion` },
  { key: 'media', label: `${PREFIX}tab_media` },
  { key: 'topics', label: `${PREFIX}tab_topics` },
  { key: 'members', label: `${PREFIX}tab_members` },
  { key: 'about', label: 'webui.common.about' },
]

const MEMBERSHIP: Record<GroupMembership, { label: string; icon: IconName; hint: string }> = {
  public: {
    label: 'webui.common.public',
    icon: 'earth-outline',
    hint: `${PREFIX}membership_public_hint`,
  },
  local: {
    label: `${PREFIX}membership_local`,
    icon: 'server-outline',
    hint: `${PREFIX}membership_local_hint`,
  },
  private: {
    label: 'webui.common.private',
    icon: 'lock-closed-outline',
    hint: `${PREFIX}membership_private_hint`,
  },
}

const ROLES: Record<GroupRole, string> = {
  founder: `${PREFIX}role_founder`,
  admin: 'webui.common.admin',
  moderator: `${PREFIX}role_moderator`,
  member: 'webui.common.member',
}

export function membershipLabel(membership: GroupMembership, t: Translate = i18n.global.t): string {
  return t(MEMBERSHIP[membership].label)
}

export function membershipIcon(membership: GroupMembership): IconName {
  return MEMBERSHIP[membership].icon
}

export function membershipHint(membership: GroupMembership, t: Translate = i18n.global.t): string {
  return t(MEMBERSHIP[membership].hint)
}

export function roleLabel(role: GroupRole | null, t: Translate = i18n.global.t): string {
  return role ? t(ROLES[role]) : ''
}

const ROLE_HINTS: Record<GroupRole, string> = {
  founder: `${PREFIX}role_founder_hint`,
  admin: `${PREFIX}role_admin_hint`,
  moderator: `${PREFIX}role_moderator_hint`,
  member: '',
}

export function roleHint(role: GroupRole, t: Translate = i18n.global.t): string {
  return ROLE_HINTS[role] ? t(ROLE_HINTS[role]) : ''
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

export function groupCommentRoute(
  groupId: string,
  postId: string,
  commentId: string,
  threadId?: string | null,
): RouteLocationRaw {
  return {
    name: 'groupPost',
    params: { id: groupId, postId },
    query: { thread: threadId || commentId, comment: commentId },
  }
}

export function groupTopicRoute(groupId: string, tag: string): RouteLocationRaw {
  return { name: 'groupTopic', params: { id: groupId, tag } }
}

export function groupPostUrl(groupId: string, postId: string): string {
  return new URL(`/groups/${groupId}/p/${postId}`, window.location.origin).toString()
}

export type GroupSettingsSection =
  | 'general'
  | 'membership'
  | 'members'
  | 'reports'
  | 'blocked'
  | 'limits'
  | 'activity'
  | 'delete'

export const REPORT_REASONS: { value: GroupReportReason; label: string; hint: string }[] = [
  { value: 'spam', label: `${PREFIX}reason_spam`, hint: `${PREFIX}reason_spam_hint` },
  { value: 'abusive', label: `${PREFIX}reason_abusive`, hint: `${PREFIX}reason_abusive_hint` },
  { value: 'sensitive', label: 'webui.common.sensitive_content', hint: `${PREFIX}reason_sensitive_hint` },
  { value: 'violence', label: `${PREFIX}reason_violence`, hint: `${PREFIX}reason_violence_hint` },
  { value: 'impersonation', label: `${PREFIX}reason_impersonation`, hint: `${PREFIX}reason_impersonation_hint` },
  { value: 'scam', label: `${PREFIX}reason_scam`, hint: `${PREFIX}reason_scam_hint` },
  { value: 'copyright', label: `${PREFIX}reason_copyright`, hint: `${PREFIX}reason_copyright_hint` },
  { value: 'underage', label: `${PREFIX}reason_underage`, hint: `${PREFIX}reason_underage_hint` },
  { value: 'terrorism', label: `${PREFIX}reason_terrorism`, hint: `${PREFIX}reason_terrorism_hint` },
]

export function reportReasonLabel(reason: string, t: Translate = i18n.global.t): string {
  if (reason === 'other') {
    return t('webui.common.other')
  }
  const found = REPORT_REASONS.find((item) => item.value === reason)
  return found ? t(found.label) : reason
}

export function groupSettingsRoute(id: string, section: GroupSettingsSection = 'general'): RouteLocationRaw {
  return { name: 'groupSettings', params: { id, section } }
}

export function slotMark(name: string): string {
  return `\uE000${name}\uE000`
}

export function notificationText(notification: GroupNotification, t: Translate = i18n.global.t): string {
  const params = { actor: slotMark('actor'), group: slotMark('group') }
  switch (notification.type) {
    case 'group:invite':
      return t(`${PREFIX}notification_invite`, params)
    case 'group:join:request':
      return t(`${PREFIX}notification_join_request`, params)
    case 'group:join:approved':
      return t(`${PREFIX}notification_join_approved`, params)
    case 'group:comment':
      return t(`${PREFIX}notification_comment`, params)
    case 'group:reply':
      return t(`${PREFIX}notification_reply`, params)
    case 'group:role':
      return t(`${PREFIX}notification_role_${notification.role === 'admin' ? 'admin' : 'moderator'}`, params)
    default:
      return t(`${PREFIX}notification_other`, params)
  }
}

export function notificationRoute(notification: GroupNotification): RouteLocationRaw {
  if (notification.type === 'group:join:request') {
    return groupSettingsRoute(notification.group.id, 'members')
  }
  if (notification.type === 'group:invite') {
    return { name: 'groupsNotifications' }
  }
  if (notification.post_id && notification.comment_id) {
    return groupCommentRoute(
      notification.group.id,
      notification.post_id,
      notification.comment_id,
      notification.thread_id,
    )
  }
  if (notification.post_id) {
    return groupPostRoute(notification.group.id, notification.post_id)
  }
  return groupRoute(notification.group.id)
}

const ACTIVITY: Record<string, string> = {
  'group:created': 'activity_created',
  'group:joined': 'activity_joined',
  'group:invite:accepted': 'activity_invite_accepted',
  'group:left': 'activity_left',
  'group:join:approved': 'activity_join_approved',
  'group:join:rejected': 'activity_join_rejected',
  'group:join:declined': 'activity_join_declined',
  'group:member:removed': 'activity_member_removed',
  'group:block:user': 'activity_block',
  'group:unblock:user': 'activity_unblock',
  'group:member-limits:updated': 'activity_limits_updated',
  'group:report:create': 'activity_report_created',
  'group:status:deleted': 'activity_post_deleted',
  'group:comment:deleted': 'activity_comment_deleted',
  'group:status:pinned': 'activity_post_pinned',
  'group:status:unpinned': 'activity_post_unpinned',
  'group:status:locked': 'activity_post_locked',
  'group:status:unlocked': 'activity_post_unlocked',
}

const SETTING_NAMES = [
  'name',
  'description',
  'category',
  'discoverable',
  'sensitive',
  'membership',
  'visibility',
  'members',
  'media',
  'avatar',
  'header',
  'posting',
  'pinned',
  'interactions',
  'federation',
  'handle',
]

const ROLE_ACTIVITY: Record<string, string> = {
  admin: 'activity_role_admin',
  moderator: 'activity_role_moderator',
  member: 'activity_role_member',
}

const REPORT_ACTIVITY: Record<string, string> = {
  dismiss: 'activity_report_dismissed',
  delete: 'activity_report_deleted',
  sensitive: 'activity_report_sensitive',
}

export interface ActivityParts {
  key: string | null
  verb: string
  settings: string
}

export function activityParts(entry: GroupActivity, t: Translate = i18n.global.t): ActivityParts {
  const found = (name: string, settings = ''): ActivityParts => ({ key: `${PREFIX}${name}`, verb: '', settings })
  if (entry.type === 'group:member:role') {
    return found(ROLE_ACTIVITY[entry.role ?? 'member'] ?? 'activity_role_member')
  }
  if (entry.type === 'group:report:resolved') {
    return found(REPORT_ACTIVITY[entry.action ?? ''] ?? 'activity_report_resolved')
  }
  if (entry.type === 'group:settings:updated') {
    const names = (entry.changed ?? []).map((key) => (SETTING_NAMES.includes(key) ? t(`${PREFIX}setting_${key}`) : key))
    return names.length ? found('activity_settings_updated', names.join(', ')) : found('activity_settings_generic')
  }
  const name = ACTIVITY[entry.type]
  if (name) {
    return found(name)
  }
  return { key: null, verb: entry.type.replace(/^group:/, '').replace(/[:-]/g, ' '), settings: '' }
}

export function canInteractIn(group?: Pick<Group, 'self' | 'open_interactions'> | null): boolean {
  return !!group?.self && (group.self.is_member || !!group.open_interactions)
}

export function groupTakesTitles(group?: Pick<Group, 'remote'> | null): boolean {
  return !group?.remote || (group.remote.style ?? 'thread') === 'thread'
}

export function privateSoftwareText(list: GroupPrivateSoftware[], t: Translate = i18n.global.t): string {
  const names = list.map((item) =>
    item.version ? t(`${PREFIX}software_version`, { name: item.name, version: item.version }) : item.name,
  )
  if (names.length < 2) {
    return names[0] ?? ''
  }
  return t(`${PREFIX}list_and`, { others: names.slice(0, -1).join(', '), last: names[names.length - 1] })
}

export function photoLabel(index: number, total: number, t: Translate = i18n.global.t): string {
  return total > 1 ? t(`${PREFIX}view_photo_of`, { number: index + 1, total }) : t(`${PREFIX}view_photo`)
}

export interface GroupPostPreview {
  headline: string
  excerpt: string
  image: string | null
  aspect: number
  photos: number
}

export function groupPostPreview(post: GroupPost, t: Translate = i18n.global.t): GroupPostPreview {
  const text = post.content_text.trim()
  const [first, ...rest] = text.split(/\n+/)
  const photos = post.media_attachments.length
  const media = post.media_attachments[0]
  const fallback = photos
    ? photos === 1
      ? t('webui.common.photo')
      : t(`${PREFIX}preview_photos`, { count: photos })
    : (post.link?.domain ?? t(`${PREFIX}preview_post`))
  const headline = post.title?.trim() || first || fallback
  const excerpt = post.title?.trim() ? text : rest.join(' ')
  const image = media ? media.preview_url || media.url : (post.link?.image ?? null)
  const raw = media ? Number(media.meta?.original?.aspect ?? 0) : post.link?.image ? 1.91 : 0
  const aspect = raw > 0 ? Math.min(1.91, Math.max(0.8, raw)) : 1.5

  return { headline, excerpt, image, aspect, photos }
}
