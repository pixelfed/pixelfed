import type { Account } from '@/types/pixelfed'

export type StoryOverlayType = 'text' | 'mention' | 'hashtag' | 'url'

export interface StoryOverlay {
  type: StoryOverlayType
  content: string
  x?: number
  y?: number
  absoluteX?: number
  absoluteY?: number
  scale?: number
  absoluteScale?: number
  rotation?: number
  fontSize?: number
  color?: string
  backgroundColor?: string
  fontFamily?: string
  width?: number
  height?: number
}

export interface StoryPollOption {
  title: string
  votes_count: number | null
}

export interface StoryPoll {
  question: string
  options: StoryPollOption[]
  votes_count: number | null
  voted: number | null
  box: { x: number; y: number; w: number; h: number; rotation: number } | null
}

export interface StoryPollVoter {
  id: string
  choice: number
  voted_at: string | null
  account: Account
}

export interface StoryPollVotersPage {
  data: StoryPollVoter[]
  meta?: {
    next_cursor?: string | null
    counts?: number[]
  }
}

export interface StoryItem {
  id: string
  type: 'photo' | 'video'
  url: string
  duration: number
  viewed: boolean
  can_reply?: boolean
  post?: StoryPostRef | null
  poll?: StoryPoll | null
  created_at: string
  overlays?: StoryOverlay[]
  view_count?: number
}

export interface StoryNode {
  id: string
  username: string
  username_acct: string
  profile_id: string
  avatar: string
  is_author: boolean
  stories: StoryItem[]
  url: string
  hasViewed: boolean
}

export interface StoryPostRef {
  id: string | null
  group_id?: string | null
  username: string | null
  url: string
  available: boolean
  box: { x: number; y: number; w: number; h: number } | null
}

export interface StoryShareCard {
  id: string
  url: string
  username: string
  acct: string
  image: string
  avatar: string
  width: number | null
  height: number | null
  group?: { id: string; name: string } | null
}

export interface StoryReplyResult {
  id: string
  conversation_id: string
}

export interface StoryCarouselResponse {
  nodes: StoryNode[]
}

export interface StoryViewer extends Account {
  viewed_at: string
}

export interface StoryViewersPage {
  data: StoryViewer[]
  meta?: {
    next_cursor?: string | null
  }
}
