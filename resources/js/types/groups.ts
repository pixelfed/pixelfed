import type { Account, MediaAttachment } from '@/types/pixelfed'

export type GroupMembership = 'public' | 'local' | 'private'

export type GroupRole = 'founder' | 'admin' | 'moderator' | 'member'

export interface GroupCategory {
  id: string
  name: string
  slug: string
}

export interface GroupSelf {
  is_member: boolean
  role: GroupRole | null
  requested: boolean
  rejected: boolean
  can_post: boolean
  can_comment: boolean
  can_moderate: boolean
}

export interface Group {
  id: string
  name: string
  description: string | null
  url: string
  avatar: string | null
  header: string | null
  category: GroupCategory | null
  membership: GroupMembership
  member_count: number
  discoverable: boolean
  sensitive: boolean
  founder: Account | null
  created_at: string | null
  last_active_at: string | null
  self: GroupSelf | null
  members_preview?: {
    accounts: Account[]
    followed_count: number
  }
}

export type GroupSummary = Pick<Group, 'id' | 'name' | 'url' | 'avatar' | 'membership'>

export interface GroupComment {
  id: string
  post_id: string
  in_reply_to_id: string | null
  content_text: string
  created_at: string
  favourites_count: number
  favourited: boolean
  reply_count: number
  account: Account
}

export interface GroupPost {
  id: string
  group_id: string
  url: string
  type: 'text' | 'photo'
  content_text: string
  created_at: string
  sensitive: boolean
  spoiler_text: string
  media_attachments: MediaAttachment[]
  favourites_count: number
  favourited: boolean
  reply_count: number
  comments_disabled: boolean
  account: Account
  latest_comment: GroupComment | null
  group?: GroupSummary | null
}

export interface GroupMember {
  account: Account
  role: GroupRole | null
  date: string | null
}

export interface GroupTopic {
  name: string
  count: number
}

export interface GroupsConfig {
  can_create: boolean
  limits: {
    groups: number | null
    owned: number
    name: number
    description: number
    avatar: number
    header: number
  }
  categories: GroupCategory[]
}

export interface GroupLikeState {
  id: string
  favourited: boolean
  favourites_count: number
}

export interface GroupInput {
  name: string
  description: string
  membership: GroupMembership
  category: string | null
  discoverable: boolean
  sensitive: boolean
  avatar: File | null
  header: File | null
}

export interface GroupPostInput {
  content: string
  media: File[]
  alt: string[]
}
