import type { Account, Status } from '@/types/pixelfed'

export interface TextTile {
  kind: 'text'
  key: string
  item: Status
  aspect: number
  text: string
  warning: string | null
  account: Account
  pinned: boolean
}

export interface MediaTile {
  kind: 'media'
  key: string
  item: Status
  src: string
  position?: string
  alt: string
  aspect: number
  album: boolean
  video: boolean
  quote: boolean
  gif: string | null
  still: string | null
  hidden: boolean
  cover: string | null
  pinned: boolean
  filtered?: string | null
  badge?: string | null
  live?: boolean
}

export type Tile = TextTile | MediaTile
