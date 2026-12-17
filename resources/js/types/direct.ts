import type { Group, GroupPost } from '@/types/groups'
import type {
  Account,
  CollectionWithPreviews,
  CustomEmoji,
  MediaAttachment,
  StarterKitLinkResult,
  Status,
} from '@/types/pixelfed'

export interface LinkAccount extends Account {
  relationship: { following: boolean; requested: boolean } | null
}

export interface LinkPreviewData {
  title: string | null
  description: string | null
  site_name: string | null
  host: string
  image: { url: string; width: number | null; height: number | null; blurhash: string | null } | null
}

export type LinkCard =
  | { url: string; type: 'link'; data: LinkPreviewData }
  | { url: string; type: 'status'; data: Status | null }
  | { url: string; type: 'group'; data: Group | null }
  | { url: string; type: 'group_post'; data: { group: Group; post: GroupPost } | null }
  | { url: string; type: 'collection'; data: CollectionWithPreviews | null }
  | { url: string; type: 'starter_kit'; data: StarterKitLinkResult | null }
  | { url: string; type: 'account'; data: LinkAccount | null }

export type LinkCardType = LinkCard['type']

export interface DirectMessage {
  id: string
  conversation_id: string
  sender_id: string
  is_author: boolean
  type: string | null
  text: string | null
  emojis?: CustomEmoji[]
  groups?: DirectMessageGroup[]
  media: MediaAttachment[]
  meta?: Record<string, unknown> | null
  sensitive: boolean
  language?: string | null
  in_reply_to_id: string | null
  edited_at: string | null
  created_at: string
  cards?: LinkCard[]
  likes_count?: number
  liked?: boolean
  liked_by?: string[]
}

export interface MessageLikeState {
  id: string
  conversation_id: string
  likes_count: number
  liked: boolean
  liked_by: string[]
}

export interface ConversationLike {
  id: string
  account_id: string
  message_id: string
  message_author_id: string
  is_author: boolean
  created_at: string | null
}

export interface DirectMessageGroup {
  text: string
  id: string
  acct: string
  name: string
}

export interface StoryContext {
  kind: 'reply' | 'reaction'
  label: string
  mediaUrl: string | null
  video: boolean
  profileId: string | null
  reaction: string | null
  expired: boolean
}

export interface Conversation {
  id: string
  type: string
  name: string | null
  participants: Account[]
  participant_count: number
  state: string
  unread_count: number
  muted: boolean
  hidden: boolean
  last_read_message_id: string | null
  last_message: DirectMessage | null
  last_like?: ConversationLike | null
  created_at: string
  updated_at: string
}

export interface ConversationPage {
  data: Conversation[]
  meta: {
    next_cursor: string | null
    prev_cursor: string | null
  }
}

export interface MessagePage {
  data: DirectMessage[]
  meta: {
    has_more: boolean
    newest_id: string | null
    oldest_id: string | null
  }
}

export type Inbox = 'primary' | 'requests' | 'hidden'

export type ConversationAction = 'accept' | 'mute' | 'unmute' | 'hide' | 'unhide' | 'leave'

export interface ConversationState {
  id: string
  state: string
  unread_count: number
  muted: boolean
  hidden: boolean
  last_read_message_id: string | null
}

export interface MarkAllRead {
  marked: number
  counts: { primary: number; requests: number }
}
