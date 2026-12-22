import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
import type {
  Account,
  Notification,
  NotificationCollection,
  NotificationStarterKit,
  NotificationStarterKitStaff,
  NotificationStoryShare,
  Status,
} from '@/types/pixelfed'

export interface NotificationEntry {
  key: string
  newestId: string
  type: string
  accounts: Account[]
  total: number
  status?: Status
  createdAt: string
  conversationId?: string
  directText?: string
  directMedia?: boolean
  newsroom?: { title: string; url: string }
  collection?: NotificationCollection
  starterKit?: NotificationStarterKit
  starterKitStaff?: NotificationStarterKitStaff
  storyShare?: NotificationStoryShare
  circle?: { id: string; name: string }
}

export interface NotificationSection {
  key: 'today' | 'week' | 'earlier'
  label: string
  entries: NotificationEntry[]
}

const DAY = 86_400_000
const GROUPED_TYPES = ['favourite', 'share', 'reblog']

function groupId(type: string, status: Status | undefined): string | null {
  if (type === 'quote') {
    return status?.quote?.quoted_status_id ?? null
  }
  return GROUPED_TYPES.includes(type) ? (status?.id ?? null) : null
}

function sectionOf(createdAt: string, now: number): NotificationSection['key'] {
  const age = now - new Date(createdAt).getTime()
  if (age < DAY) {
    return 'today'
  }
  return age < DAY * 7 ? 'week' : 'earlier'
}

export function groupNotifications(
  items: Notification[],
  now: number = Date.now(),
  t: Translate = i18n.global.t,
): NotificationSection[] {
  const sections: NotificationSection[] = [
    { key: 'today', label: t('webui.notifications.today'), entries: [] },
    { key: 'week', label: t('webui.notifications.this_week'), entries: [] },
    { key: 'earlier', label: t('webui.notifications.earlier'), entries: [] },
  ]

  for (const item of items) {
    if (!item.account) {
      continue
    }

    const section = sections.find((candidate) => candidate.key === sectionOf(item.created_at, now))!
    const last = section.entries.at(-1)

    const group = groupId(item.type, item.status)

    if (last && group && last.type === item.type && groupId(last.type, last.status) === group) {
      if (!last.accounts.some((account) => account.id === item.account!.id)) {
        last.accounts.push(item.account)
        last.total += 1
      }
      continue
    }

    section.entries.push({
      key: item.id,
      newestId: item.id,
      type: item.type,
      accounts: [item.account],
      total: item.story_share ? Math.max(1, item.story_share.count) : 1,
      status: item.status,
      createdAt: item.created_at,
      conversationId: item.direct?.conversation_id,
      directText: item.direct?.text,
      directMedia: item.direct?.media,
      newsroom: item.newsroom ? { title: item.newsroom.title, url: item.newsroom.url } : undefined,
      collection: item.collection,
      starterKit: item.starter_kit,
      starterKitStaff: item.starter_kit_staff,
      storyShare: item.story_share,
      circle: item.circle,
    })
  }

  return sections.filter((section) => section.entries.length > 0)
}

export function idAfter(id: string, than: string): boolean {
  return id.length === than.length ? id > than : id.length > than.length
}
