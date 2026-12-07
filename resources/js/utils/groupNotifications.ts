import type {
  GroupNotification,
  GroupNotificationKind,
  GroupNotifyGroupType,
  GroupNotifyLevel,
  GroupNotifyType,
} from '@/types/groups'
import { notificationText } from '@/utils/groups'
import type { IconName } from '@/utils/ionicons'

export const NOTIFY_LEVELS: { key: Exclude<GroupNotifyLevel, 'custom'>; label: string; hint: string }[] = [
  { key: 'everything', label: 'Every post', hint: 'New posts too, plus everything below' },
  { key: 'default', label: 'Default', hint: 'Follows your settings for all groups' },
  { key: 'replies', label: 'Replies only', hint: 'Only comments and replies to you' },
  { key: 'off', label: 'Off', hint: 'Nothing from this group' },
]

export const NOTIFY_KINDS: { key: GroupNotificationKind | null; label: string; short: string; icon: IconName }[] = [
  { key: null, label: 'Everything', short: 'Everything', icon: 'layers-outline' },
  { key: 'replies', label: 'Comments and replies', short: 'Replies', icon: 'chatbubbles-outline' },
  { key: 'likes', label: 'Likes', short: 'Likes', icon: 'heart-outline' },
  { key: 'requests', label: 'Join requests', short: 'Requests', icon: 'person-add-outline' },
]

export const NOTIFY_TYPES: { key: GroupNotifyType; label: string; hint: string; staff?: boolean }[] = [
  { key: 'likes', label: 'Likes on your posts', hint: 'Bundled into one row per post' },
  { key: 'comments', label: 'Comments on your posts', hint: 'When someone comments on your post' },
  { key: 'replies', label: 'Replies to your comments', hint: 'When someone replies to your comment' },
  { key: 'invites', label: 'Invites', hint: 'When someone invites you to a group' },
  { key: 'approvals', label: 'Approvals and roles', hint: 'Join approvals and new roles' },
  { key: 'requests', label: 'Join requests', hint: 'People asking to join a group you run', staff: true },
]

export const NOTIFY_GROUP_TYPES: { key: GroupNotifyGroupType; label: string; hint: string }[] = [
  { key: 'likes', label: 'Likes', hint: 'On your posts' },
  { key: 'comments', label: 'Comments', hint: 'On your posts' },
  { key: 'replies', label: 'Replies', hint: 'To your comments' },
  { key: 'posts', label: 'New posts', hint: 'Every post in this group' },
]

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

export interface TextPart {
  text: string
  strong?: boolean
}

function names(notification: GroupNotification): TextPart[] {
  const accounts = notification.accounts?.length ? notification.accounts : [notification.account]
  const count = Math.max(notification.count ?? 1, accounts.length)
  const first = accounts[0]
  const second = accounts[1]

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

export function notificationParts(notification: GroupNotification): TextPart[] {
  const group: TextPart = { text: notification.group.name, strong: true }

  if (notification.type === 'group:like:summary' && notification.summary) {
    const { likes, groups } = notification.summary
    const total: TextPart = { text: `${likes.toLocaleString()} ${likes === 1 ? 'like' : 'likes'}`, strong: true }
    return groups > 1
      ? [{ text: 'Your posts got ' }, total, { text: ` across ${groups} groups` }]
      : [{ text: 'Your posts in ' }, group, { text: ' got ' }, total]
  }

  if (notification.type === 'group:like') {
    return [...names(notification), { text: ' liked your post in ' }, group]
  }

  if (notification.type === 'group:post') {
    return [{ text: notification.account.acct, strong: true }, { text: ' posted in ' }, group]
  }

  return [{ text: notification.account.acct, strong: true }, { text: ` ${notificationText(notification)} ` }, group]
}

export function notificationExcerpt(notification: GroupNotification): string | null {
  if (notification.type === 'group:like:summary') {
    return notification.excerpt ? `Most liked: ${notification.excerpt}` : null
  }
  return notification.excerpt
}

export function notificationLabel(notification: GroupNotification): string {
  return notificationParts(notification)
    .map((part) => part.text)
    .join('')
}
