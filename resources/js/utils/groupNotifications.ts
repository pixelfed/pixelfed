import type { RouteLocationRaw } from 'vue-router'
import type {
  GroupNotification,
  GroupNotificationKind,
  GroupNotificationType,
  GroupNotifyGroupType,
  GroupNotifyLevel,
  GroupNotifyType,
  GroupReportReason,
} from '@/types/groups'
import {
  groupPostRoute,
  groupRoute,
  groupSettingsRoute,
  notificationRoute,
  notificationText,
  REPORT_REASONS,
} from '@/utils/groups'
import type { IconName } from '@/utils/ionicons'

export const NOTIFY_LEVELS: { key: Exclude<GroupNotifyLevel, 'custom'>; label: string; hint: string }[] = [
  { key: 'everything', label: 'Every post', hint: 'New posts too, plus everything below' },
  { key: 'default', label: 'Default', hint: 'Follows your settings for all groups' },
  { key: 'replies', label: 'Replies and mentions', hint: 'Only when someone talks to you' },
  { key: 'off', label: 'Off', hint: 'Nothing from this group' },
]

export const NOTIFY_KINDS: { key: GroupNotificationKind | null; label: string; short: string; icon: IconName }[] = [
  { key: null, label: 'Everything', short: 'Everything', icon: 'layers-outline' },
  { key: 'replies', label: 'Replies and mentions', short: 'Replies', icon: 'chatbubbles-outline' },
  { key: 'likes', label: 'Likes', short: 'Likes', icon: 'heart-outline' },
  { key: 'busy', label: 'Busy posts', short: 'Busy', icon: 'flame-outline' },
  { key: 'requests', label: 'Requests and reports', short: 'Requests', icon: 'person-add-outline' },
]

export const NOTIFY_TYPES: { key: GroupNotifyType; label: string; hint: string }[] = [
  { key: 'likes', label: 'Likes on your posts', hint: 'Bundled into one row per post' },
  { key: 'comment_likes', label: 'Likes on your comments', hint: 'Bundled into one row per comment' },
  { key: 'comments', label: 'Comments on your posts', hint: 'When someone comments on your post' },
  { key: 'replies', label: 'Replies to your comments', hint: 'When someone replies to your comment' },
  { key: 'mentions', label: 'Mentions', hint: 'When someone mentions you in a post or comment' },
  { key: 'stories', label: 'Added to stories', hint: 'When someone adds your post to their story' },
  { key: 'busy', label: 'Busy posts', hint: 'When your post, or one you commented on, takes off' },
  { key: 'threads', label: 'New comments in your threads', hint: 'On posts you commented on, bundled' },
  { key: 'pins', label: 'Pinned posts', hint: 'When admins pin a post in your group' },
  { key: 'invites', label: 'Invites', hint: 'When someone invites you to a group' },
  { key: 'approvals', label: 'Approvals and roles', hint: 'Join approvals and new roles' },
  { key: 'accepted', label: 'Invite accepted', hint: 'When someone you invited joins' },
  { key: 'removals', label: 'Removed posts and comments', hint: 'When moderators remove something you shared' },
  { key: 'requests', label: 'Join requests', hint: 'For admins' },
  { key: 'reports', label: 'Reports', hint: 'For admins and moderators' },
  { key: 'milestones', label: 'Milestones', hint: 'Member milestones for groups you run' },
]

export const NOTIFY_SECTIONS: { title: string; keys: GroupNotifyType[]; staff?: boolean }[] = [
  { title: 'Your posts and comments', keys: ['likes', 'comment_likes', 'comments', 'replies', 'mentions', 'stories'] },
  { title: 'Conversations and activity', keys: ['busy', 'threads', 'pins'] },
  { title: 'Membership', keys: ['invites', 'approvals', 'accepted', 'removals'] },
  { title: 'Running a group', keys: ['requests', 'reports', 'milestones'], staff: true },
]

export const NOTIFY_GROUP_TYPES: { key: GroupNotifyGroupType; label: string; hint: string }[] = [
  { key: 'likes', label: 'Likes', hint: 'On your posts and comments' },
  { key: 'comments', label: 'Comments', hint: 'On your posts' },
  { key: 'replies', label: 'Replies', hint: 'To your comments' },
  { key: 'mentions', label: 'Mentions', hint: 'When someone mentions you' },
  { key: 'threads', label: 'New comments in your threads', hint: 'On posts you commented on' },
  { key: 'busy', label: 'Busy posts', hint: 'Yours, or ones you commented on' },
  { key: 'pins', label: 'Pinned posts', hint: 'When admins pin a post' },
  { key: 'posts', label: 'New posts', hint: 'Every post in this group' },
]

export const NOTIFY_ROW_TYPES: Partial<Record<GroupNotificationType, { key: GroupNotifyType; label: string }>> = {
  'group:like': { key: 'likes', label: 'likes' },
  'group:like:summary': { key: 'likes', label: 'likes' },
  'group:comment:like': { key: 'comment_likes', label: 'comment likes' },
  'group:mention': { key: 'mentions', label: 'mentions' },
  'group:thread': { key: 'threads', label: 'thread updates' },
  'group:busy': { key: 'busy', label: 'busy posts' },
  'group:pin': { key: 'pins', label: 'pinned posts' },
  'group:invite:accepted': { key: 'accepted', label: 'accepted invites' },
  'group:report': { key: 'reports', label: 'reports' },
  'group:milestone': { key: 'milestones', label: 'milestones' },
  'group:story': { key: 'stories', label: 'story shares' },
}

export const NOTIFY_ICONS: Partial<Record<GroupNotificationType, { icon: IconName; tone: string }>> = {
  'group:like:summary': { icon: 'heart', tone: 'text-like' },
  'group:busy': { icon: 'flame-outline', tone: 'text-[#e8590c]' },
  'group:report': { icon: 'flag-outline', tone: 'text-ink' },
  'group:milestone': { icon: 'trophy-outline', tone: 'text-ink' },
  'group:removed': { icon: 'shield-checkmark-outline', tone: 'text-ink' },
}

export function notifyLevelLabel(level: GroupNotifyLevel): string {
  return level === 'custom' ? 'Custom' : (NOTIFY_LEVELS.find((item) => item.key === level)?.label ?? 'Default')
}

export function notifyLevelIcon(level: GroupNotifyLevel | null | undefined): IconName {
  if (level === 'everything') {
    return 'notifications'
  }
  if (level === 'off') {
    return 'notifications-off-outline'
  }
  return 'notifications-outline'
}

export function reasonLabel(reason: GroupReportReason | string | null | undefined): string | null {
  if (!reason) {
    return null
  }
  return REPORT_REASONS.find((item) => item.value === reason)?.label ?? reason
}

export interface TextPart {
  text: string
  strong?: boolean
}

function names(notification: GroupNotification): TextPart[] {
  const accounts = notification.accounts?.length
    ? notification.accounts
    : notification.account
      ? [notification.account]
      : []
  const count = Math.max(notification.count ?? 1, accounts.length)
  const first = accounts[0]
  const second = accounts[1]

  if (!first) {
    return [{ text: 'Someone', strong: true }]
  }
  if (!second || count < 2) {
    return [{ text: first.acct, strong: true }]
  }
  if (count === 2) {
    return [{ text: first.acct, strong: true }, { text: ' and ' }, { text: second.acct, strong: true }]
  }
  const others = count - 2
  return [
    { text: first.acct, strong: true },
    { text: ', ' },
    { text: second.acct, strong: true },
    { text: ` and ${others.toLocaleString()} ${others === 1 ? 'other' : 'others'}` },
  ]
}

function plural(count: number, one: string, many: string): string {
  return `${count.toLocaleString()} ${count === 1 ? one : many}`
}

export function notificationParts(notification: GroupNotification): TextPart[] {
  const group: TextPart = { text: notification.group.name, strong: true }
  const actor: TextPart = { text: notification.account?.acct ?? 'Someone', strong: true }

  switch (notification.type) {
    case 'group:like:summary': {
      const likes = notification.summary?.likes ?? 0
      const groups = notification.summary?.groups ?? 1
      const total: TextPart = { text: plural(likes, 'like', 'likes'), strong: true }
      return groups > 1
        ? [{ text: 'Your posts got ' }, total, { text: ` across ${groups} groups` }]
        : [{ text: 'Your posts in ' }, group, { text: ' got ' }, total]
    }
    case 'group:like':
      return [...names(notification), { text: ' liked your post in ' }, group]
    case 'group:comment:like':
      return [...names(notification), { text: ' liked your comment in ' }, group]
    case 'group:story':
      return [
        ...names(notification),
        { text: ' added your post in ' },
        group,
        { text: (notification.count ?? 1) > 1 ? ' to their stories' : ' to their story' },
      ]
    case 'group:thread': {
      const count = notification.count ?? 1
      return [{ text: plural(count, 'new comment', 'new comments') }, { text: ' since yours in ' }, group]
    }
    case 'group:mention':
      return [actor, { text: ' mentioned you in ' }, group]
    case 'group:pin':
      return [actor, { text: ' pinned a post in ' }, group]
    case 'group:post':
      return [actor, { text: ' posted in ' }, group]
    case 'group:invite:accepted':
      return [actor, { text: ' accepted your invite and joined ' }, group]
    case 'group:busy':
      return notification.busy?.own === false
        ? [{ text: 'A post you commented on is busy in ' }, group]
        : [{ text: 'Your post in ' }, group, { text: ' is taking off' }]
    case 'group:report':
      return [{ text: plural(notification.count ?? 1, 'new report', 'new reports') }, { text: ' in ' }, group]
    case 'group:milestone':
      return [
        group,
        { text: ' reached ' },
        { text: plural(notification.milestone ?? 0, 'member', 'members'), strong: true },
      ]
    case 'group:removed':
      return [
        { text: `Moderators removed your ${notification.removed?.kind === 'comment' ? 'comment' : 'post'} in ` },
        group,
      ]
    default:
      return [actor, { text: ` ${notificationText(notification)} ` }, group]
  }
}

export function notificationExcerpt(notification: GroupNotification): string | null {
  switch (notification.type) {
    case 'group:like:summary':
      return notification.excerpt ? `Most liked: ${notification.excerpt}` : null
    case 'group:busy': {
      const busy = notification.busy
      if (!busy) {
        return notification.excerpt
      }
      const window =
        busy.minutes >= 60 && busy.minutes % 60 === 0
          ? `${busy.minutes / 60 === 1 ? 'the last hour' : `the last ${busy.minutes / 60} hours`}`
          : `the last ${busy.minutes} minutes`
      const parts = [plural(busy.comments, 'comment', 'comments')]
      if (busy.own && busy.likes) {
        parts.push(plural(busy.likes, 'like', 'likes'))
      }
      return `${parts.join(' and ')} in ${window}`
    }
    case 'group:report':
      return (
        (notification.reasons ?? [])
          .map((reason) => reasonLabel(reason))
          .filter(Boolean)
          .join(' · ') || null
      )
    case 'group:removed': {
      const reason = reasonLabel(notification.removed?.reason)
      const excerpt = notification.removed?.excerpt
      return [reason ? `Reason: ${reason}` : null, excerpt].filter(Boolean).join(' · ') || null
    }
    default:
      return notification.excerpt
  }
}

export function groupNotificationRoute(notification: GroupNotification): RouteLocationRaw {
  switch (notification.type) {
    case 'group:report':
      return groupSettingsRoute(notification.group.id, 'reports')
    case 'group:removed':
      return groupRoute(notification.group.id, 'about')
    case 'group:milestone':
    case 'group:invite:accepted':
      return groupRoute(notification.group.id)
    default:
      return notification.post_id && !notification.comment_id
        ? groupPostRoute(notification.group.id, notification.post_id)
        : notificationRoute(notification)
  }
}

export function notificationLabel(notification: GroupNotification): string {
  return notificationParts(notification)
    .map((part) => part.text)
    .join('')
}
