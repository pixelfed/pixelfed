import type { RouteLocationRaw } from 'vue-router'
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
import type { MediaAttachment } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'
import { isGif, isVideo, posterUrl } from '@/utils/media'

export type GroupTab = 'discussion' | 'media' | 'topics' | 'members' | 'about'

export const GROUP_PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp']

export const GROUP_PHOTO_TYPES_TEXT = 'JPEG, PNG, GIF or WebP'

export const GROUP_MAX_MEDIA = 4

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
    hint: 'Anyone can join',
  },
  local: {
    label: 'Server-only',
    icon: 'server-outline',
    hint: 'Only people on this server can join',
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

const ROLE_HINTS: Record<GroupRole, string> = {
  founder: 'Started this group',
  admin: 'Manages members and settings',
  moderator: 'Removes posts and helps keep things on topic',
  member: '',
}

export function roleHint(role: GroupRole): string {
  return ROLE_HINTS[role]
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

export const GROUP_REPORT_NOTE_MAX = 500

export const REPORT_REASONS: { value: GroupReportReason; label: string; hint: string }[] = [
  { value: 'spam', label: 'Spam', hint: 'Ads, scams or repetitive posts' },
  { value: 'abusive', label: 'Harassment or abuse', hint: 'Targets or insults someone' },
  { value: 'sensitive', label: 'Sensitive content', hint: 'Should have a content warning' },
  { value: 'violence', label: 'Violence', hint: 'Threats or graphic violence' },
  { value: 'impersonation', label: 'Impersonation', hint: 'Pretends to be someone else' },
  { value: 'scam', label: 'Scam or fraud', hint: 'Tries to trick people out of money or data' },
  { value: 'copyright', label: 'Copyright', hint: 'Uses someone else’s work without permission' },
  { value: 'underage', label: 'Underage user', hint: 'Posted by someone too young for this server' },
  { value: 'terrorism', label: 'Terrorism or extremism', hint: 'Promotes violent extremism' },
]

export function reportReasonLabel(reason: string): string {
  if (reason === 'other') {
    return 'Other'
  }
  return REPORT_REASONS.find((item) => item.value === reason)?.label ?? reason
}

export function groupSettingsRoute(id: string, section: GroupSettingsSection = 'general'): RouteLocationRaw {
  return { name: 'groupSettings', params: { id, section } }
}

export function notificationText(notification: GroupNotification): string {
  switch (notification.type) {
    case 'group:invite':
      return 'invited you to join'
    case 'group:join:request':
      return 'asked to join'
    case 'group:join:approved':
      return 'approved your request to join'
    case 'group:like':
      return 'liked your post in'
    case 'group:comment':
      return 'commented on your post in'
    case 'group:reply':
      return 'replied to your comment in'
    case 'group:role':
      return `made you ${notification.role === 'admin' ? 'an admin' : 'a moderator'} of`
    default:
      return 'mentioned'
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

const ACTIVITY: Record<string, { verb: string; suffix?: string }> = {
  'group:created': { verb: 'created the group' },
  'group:joined': { verb: 'joined' },
  'group:invite:accepted': { verb: 'joined from an invite by' },
  'group:left': { verb: 'left' },
  'group:join:approved': { verb: 'approved a request from' },
  'group:join:rejected': { verb: 'declined a request from' },
  'group:join:declined': { verb: "was declined automatically because their server can't keep posts private" },
  'group:member:removed': { verb: 'removed' },
  'group:block:user': { verb: 'blocked' },
  'group:unblock:user': { verb: 'unblocked' },
  'group:member-limits:updated': { verb: 'changed what', suffix: 'can do' },
  'group:report:create': { verb: 'reported content by' },
  'group:status:deleted': { verb: 'deleted a post by' },
  'group:comment:deleted': { verb: 'deleted a comment by' },
  'group:status:pinned': { verb: 'pinned a post by' },
  'group:status:unpinned': { verb: 'unpinned a post by' },
  'group:status:locked': { verb: 'turned off comments on a post by' },
  'group:status:unlocked': { verb: 'turned comments back on for a post by' },
}

const SETTING_NAMES: Record<string, string> = {
  name: 'name',
  description: 'description',
  category: 'category',
  discoverable: 'discovery setting',
  sensitive: 'content warning',
  membership: 'membership',
  visibility: 'visibility',
  members: 'member list setting',
  media: 'photo layout',
  avatar: 'photo',
  header: 'cover',
  posting: 'posting setting',
  pinned: 'pinned post layout',
  interactions: 'non-member replies setting',
  federation: 'sharing setting',
  handle: 'handle',
}

const ROLE_PHRASES: Record<string, string> = {
  admin: 'an admin',
  moderator: 'a moderator',
  member: 'a regular member',
}

export function activityParts(entry: GroupActivity): { verb: string; suffix?: string } {
  if (entry.type === 'group:member:role') {
    return { verb: 'made', suffix: ROLE_PHRASES[entry.role ?? 'member'] }
  }
  if (entry.type === 'group:report:resolved') {
    const verbs: Record<string, string> = {
      dismiss: 'dismissed a report about',
      delete: 'removed reported content by',
      sensitive: 'marked as sensitive a post by',
    }
    return { verb: verbs[entry.action ?? ''] ?? 'resolved a report about' }
  }
  if (entry.type === 'group:settings:updated') {
    const names = (entry.changed ?? []).map((key) => SETTING_NAMES[key] ?? key)
    return { verb: names.length ? `updated the ${names.join(', ')}` : 'updated the group settings' }
  }
  return ACTIVITY[entry.type] ?? { verb: entry.type.replace(/^group:/, '').replace(/[:-]/g, ' ') }
}

export function canInteractIn(group?: Pick<Group, 'self' | 'open_interactions'> | null): boolean {
  return !!group?.self && (group.self.is_member || !!group.open_interactions)
}

export function groupTakesTitles(group?: Pick<Group, 'remote'> | null): boolean {
  return !group?.remote || (group.remote.style ?? 'thread') === 'thread'
}

export function privateSoftwareText(list: GroupPrivateSoftware[]): string {
  const names = list.map((item) => (item.version ? `${item.name} ${item.version} or newer` : item.name))
  if (names.length < 2) {
    return names[0] ?? ''
  }
  return `${names.slice(0, -1).join(', ')} and ${names[names.length - 1]}`
}

export function isClip(media?: MediaAttachment | null): boolean {
  return isVideo(media) && !isGif(media)
}

export function mediaThumb(media?: MediaAttachment | null): string | null {
  if (!media) {
    return null
  }
  return isClip(media) ? (posterUrl(media) ?? null) : media.preview_url || media.url
}

export function mediaNoun(media: MediaAttachment[]): string {
  const clips = media.filter((item) => isClip(item)).length
  if (clips > 0 && clips === media.length) {
    return clips === 1 ? 'Video' : 'Videos'
  }
  return media.length === 1 ? 'Photo' : clips > 0 ? 'Photos and videos' : 'Photos'
}

export function photoLabel(index: number, total: number, media?: MediaAttachment | null): string {
  const what = isGif(media) ? 'View GIF' : isVideo(media) ? 'Play video' : 'View photo'
  return total > 1 ? `${what} ${index + 1} of ${total}` : what
}

export interface GroupPostPreview {
  headline: string
  excerpt: string
  image: string | null
  aspect: number
  photos: number
}

export function groupPostPreview(post: GroupPost): GroupPostPreview {
  const text = post.content_text.trim()
  const [first, ...rest] = text.split(/\n+/)
  const photos = post.media_attachments.length
  const media = post.media_attachments[0]
  const noun = mediaNoun(post.media_attachments)
  const fallback = photos ? (photos === 1 ? noun : `${photos} ${noun.toLowerCase()}`) : (post.link?.domain ?? 'Post')
  const headline = post.title?.trim() || first || fallback
  const excerpt = post.title?.trim() ? text : rest.join(' ')
  const image = media ? mediaThumb(media) : (post.link?.image ?? null)
  const raw = media ? Number(media.meta?.original?.aspect ?? 0) : post.link?.image ? 1.91 : 0
  const aspect = raw > 0 ? Math.min(1.91, Math.max(0.8, raw)) : 1.5

  return { headline, excerpt, image, aspect, photos }
}
