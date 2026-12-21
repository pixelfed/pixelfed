import type { RouteLocationRaw } from 'vue-router'
import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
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
  slotMark,
} from '@/utils/groups'
import type { IconName } from '@/utils/ionicons'

const PREFIX = 'webui.groups.group_notifications.'

const LEVEL_KEYS: Record<Exclude<GroupNotifyLevel, 'custom'>, { label: string; hint: string }> = {
  everything: { label: `${PREFIX}level_everything`, hint: `${PREFIX}level_everything_hint` },
  default: { label: `${PREFIX}level_default`, hint: `${PREFIX}level_default_hint` },
  replies: { label: `${PREFIX}replies_and_mentions`, hint: `${PREFIX}level_replies_hint` },
  off: { label: 'webui.common.off', hint: `${PREFIX}level_off_hint` },
}

const LEVEL_ORDER: Exclude<GroupNotifyLevel, 'custom'>[] = ['everything', 'default', 'replies', 'off']

export function notifyLevels(
  t: Translate = i18n.global.t,
): { key: Exclude<GroupNotifyLevel, 'custom'>; label: string; hint: string }[] {
  return LEVEL_ORDER.map((key) => ({ key, label: t(LEVEL_KEYS[key].label), hint: t(LEVEL_KEYS[key].hint) }))
}

const KIND_DEFS: {
  key: GroupNotificationKind | null
  label: string
  short: string
  icon: IconName
}[] = [
  { key: null, label: `${PREFIX}everything`, short: `${PREFIX}everything`, icon: 'layers-outline' },
  { key: 'replies', label: `${PREFIX}replies_and_mentions`, short: `${PREFIX}replies`, icon: 'chatbubbles-outline' },
  { key: 'likes', label: 'webui.common.likes', short: 'webui.common.likes', icon: 'heart-outline' },
  { key: 'busy', label: `${PREFIX}busy_posts`, short: `${PREFIX}busy`, icon: 'flame-outline' },
  { key: 'requests', label: `${PREFIX}requests_and_reports`, short: `${PREFIX}requests`, icon: 'person-add-outline' },
]

export function notifyKinds(
  t: Translate = i18n.global.t,
): { key: GroupNotificationKind | null; label: string; short: string; icon: IconName }[] {
  return KIND_DEFS.map((item) => ({ ...item, label: t(item.label), short: t(item.short) }))
}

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

const GROUP_TYPE_DEFS: { key: GroupNotifyGroupType; label: string; hint: string }[] = [
  { key: 'likes', label: 'webui.common.likes', hint: `${PREFIX}group_likes_hint` },
  { key: 'comments', label: 'webui.common.comments', hint: `${PREFIX}group_comments_hint` },
  { key: 'replies', label: `${PREFIX}replies`, hint: `${PREFIX}group_replies_hint` },
  { key: 'mentions', label: `${PREFIX}mentions`, hint: `${PREFIX}group_mentions_hint` },
  { key: 'threads', label: `${PREFIX}new_comments_threads`, hint: `${PREFIX}group_threads_hint` },
  { key: 'busy', label: `${PREFIX}busy_posts`, hint: `${PREFIX}group_busy_hint` },
  { key: 'pins', label: `${PREFIX}pinned_posts`, hint: `${PREFIX}group_pins_hint` },
  { key: 'posts', label: `${PREFIX}new_posts`, hint: `${PREFIX}group_posts_hint` },
]

export function notifyGroupTypes(
  t: Translate = i18n.global.t,
): { key: GroupNotifyGroupType; label: string; hint: string }[] {
  return GROUP_TYPE_DEFS.map((item) => ({ key: item.key, label: t(item.label), hint: t(item.hint) }))
}

const ROW_TYPE_DEFS: Partial<Record<GroupNotificationType, { key: GroupNotifyType; label: string }>> = {
  'group:like': { key: 'likes', label: `${PREFIX}row_likes` },
  'group:like:summary': { key: 'likes', label: `${PREFIX}row_likes` },
  'group:comment:like': { key: 'comment_likes', label: `${PREFIX}row_comment_likes` },
  'group:mention': { key: 'mentions', label: `${PREFIX}row_mentions` },
  'group:thread': { key: 'threads', label: `${PREFIX}row_threads` },
  'group:busy': { key: 'busy', label: `${PREFIX}row_busy` },
  'group:pin': { key: 'pins', label: `${PREFIX}row_pins` },
  'group:invite:accepted': { key: 'accepted', label: `${PREFIX}row_accepted` },
  'group:report': { key: 'reports', label: `${PREFIX}row_reports` },
  'group:milestone': { key: 'milestones', label: `${PREFIX}row_milestones` },
  'group:story': { key: 'stories', label: `${PREFIX}row_stories` },
}

export function notifyRowType(
  type: GroupNotificationType,
  t: Translate = i18n.global.t,
): { key: GroupNotifyType; label: string } | null {
  const def = ROW_TYPE_DEFS[type]
  return def ? { key: def.key, label: t(def.label) } : null
}

export const NOTIFY_ICONS: Partial<Record<GroupNotificationType, { icon: IconName; tone: string }>> = {
  'group:like:summary': { icon: 'heart', tone: 'text-like' },
  'group:busy': { icon: 'flame-outline', tone: 'text-[#e8590c]' },
  'group:report': { icon: 'flag-outline', tone: 'text-ink' },
  'group:milestone': { icon: 'trophy-outline', tone: 'text-ink' },
  'group:removed': { icon: 'shield-checkmark-outline', tone: 'text-ink' },
}

export function notifyLevelLabel(level: GroupNotifyLevel, t: Translate = i18n.global.t): string {
  if (level === 'custom') {
    return t(`${PREFIX}custom`)
  }
  return t((LEVEL_KEYS[level] ?? LEVEL_KEYS.default).label)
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

export function reasonLabel(
  reason: GroupReportReason | string | null | undefined,
  t: Translate = i18n.global.t,
): string | null {
  if (!reason) {
    return null
  }
  const found = REPORT_REASONS.find((item) => item.value === reason)
  return found ? t(found.label) : reason
}

export interface TextPart {
  text: string
  strong?: boolean
}

type Slots = Record<string, TextPart | TextPart[]>

const mark = slotMark

function compose(text: string, slots: Slots): TextPart[] {
  return text.split(/\uE000([^\uE000]+)\uE000/).flatMap((chunk, index): TextPart[] => {
    if (index % 2 === 0) {
      return chunk ? [{ text: chunk }] : []
    }
    const slot = slots[chunk]
    return slot ? (Array.isArray(slot) ? slot : [slot]) : []
  })
}

function names(notification: GroupNotification, t: Translate): TextPart[] {
  const accounts = notification.accounts?.length
    ? notification.accounts
    : notification.account
      ? [notification.account]
      : []
  const count = Math.max(notification.count ?? 1, accounts.length)
  const first = accounts[0]
  const second = accounts[1]

  if (!first) {
    return [{ text: t(`${PREFIX}someone`), strong: true }]
  }
  if (!second || count < 2) {
    return [{ text: first.acct, strong: true }]
  }
  const slots: Slots = {
    first: { text: first.acct, strong: true },
    second: { text: second.acct, strong: true },
  }
  if (count === 2) {
    return compose(t(`${PREFIX}two_names`, { first: mark('first'), second: mark('second') }), slots)
  }
  const others = count - 2
  return compose(
    t(`${PREFIX}many_names`, { first: mark('first'), second: mark('second'), count: others.toLocaleString() }, others),
    slots,
  )
}

export function notificationParts(notification: GroupNotification, t: Translate = i18n.global.t): TextPart[] {
  const group: TextPart = { text: notification.group.name, strong: true }
  const actor: TextPart = { text: notification.account?.acct ?? t(`${PREFIX}someone`), strong: true }
  const withGroup = (key: string, extra: Record<string, unknown> = {}, plural?: number): TextPart[] =>
    compose(t(`${PREFIX}${key}`, { group: mark('group'), actor: mark('actor'), ...extra }, plural as number), {
      group,
      actor,
    })

  switch (notification.type) {
    case 'group:like:summary': {
      const likes = notification.summary?.likes ?? 0
      const groups = notification.summary?.groups ?? 1
      const total: TextPart = { text: t(`${PREFIX}like_total`, { count: likes.toLocaleString() }, likes), strong: true }
      return compose(
        t(`${PREFIX}${groups > 1 ? 'summary_many' : 'summary_one'}`, {
          total: mark('total'),
          groups,
          group: mark('group'),
        }),
        { total, group },
      )
    }
    case 'group:like':
    case 'group:comment:like': {
      const key = notification.type === 'group:like' ? 'liked_post' : 'liked_comment'
      return compose(t(`${PREFIX}${key}`, { names: mark('names'), group: mark('group') }), {
        names: names(notification, t),
        group,
      })
    }
    case 'group:story':
      return compose(
        t(`${PREFIX}${(notification.count ?? 1) > 1 ? 'story_many' : 'story_one'}`, {
          names: mark('names'),
          group: mark('group'),
        }),
        { names: names(notification, t), group },
      )
    case 'group:thread': {
      const count = notification.count ?? 1
      return withGroup('thread', { count: count.toLocaleString() }, count)
    }
    case 'group:mention':
      return withGroup('mention')
    case 'group:pin':
      return withGroup('pin')
    case 'group:post':
      return withGroup('posted')
    case 'group:invite:accepted':
      return withGroup('accepted')
    case 'group:busy':
      return withGroup(notification.busy?.own === false ? 'busy_other' : 'busy_own')
    case 'group:report': {
      const count = notification.count ?? 1
      return withGroup('report', { count: count.toLocaleString() }, count)
    }
    case 'group:milestone': {
      const milestone = notification.milestone ?? 0
      const members: TextPart = {
        text: t(`${PREFIX}member_total`, { count: milestone.toLocaleString() }, milestone),
        strong: true,
      }
      return compose(t(`${PREFIX}milestone`, { group: mark('group'), members: mark('members') }), { group, members })
    }
    case 'group:removed':
      return withGroup(notification.removed?.kind === 'comment' ? 'removed_comment' : 'removed_post')
    default:
      return compose(notificationText(notification, t), { actor, group })
  }
}

export function notificationExcerpt(notification: GroupNotification, t: Translate = i18n.global.t): string | null {
  switch (notification.type) {
    case 'group:like:summary':
      return notification.excerpt ? t(`${PREFIX}most_liked`, { excerpt: notification.excerpt }) : null
    case 'group:busy': {
      const busy = notification.busy
      if (!busy) {
        return notification.excerpt
      }
      const hours = busy.minutes / 60
      const window =
        busy.minutes >= 60 && busy.minutes % 60 === 0
          ? hours === 1
            ? t(`${PREFIX}window_hour`)
            : t(`${PREFIX}window_hours`, { count: hours })
          : t(`${PREFIX}window_minutes`, { count: busy.minutes })
      const comments = t(`${PREFIX}comment_total`, { count: busy.comments.toLocaleString() }, busy.comments)
      if (busy.own && busy.likes) {
        const likes = t(`${PREFIX}like_total`, { count: busy.likes.toLocaleString() }, busy.likes)
        return t(`${PREFIX}busy_activity_likes`, { comments, likes, window })
      }
      return t(`${PREFIX}busy_activity`, { comments, window })
    }
    case 'group:report':
      return (
        (notification.reasons ?? [])
          .map((reason) => reasonLabel(reason, t))
          .filter(Boolean)
          .join(' · ') || null
      )
    case 'group:removed': {
      const reason = reasonLabel(notification.removed?.reason, t)
      const excerpt = notification.removed?.excerpt
      return [reason ? t(`${PREFIX}removed_reason`, { reason }) : null, excerpt].filter(Boolean).join(' · ') || null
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

export function notificationLabel(notification: GroupNotification, t: Translate = i18n.global.t): string {
  return notificationParts(notification, t)
    .map((part) => part.text)
    .join('')
}
