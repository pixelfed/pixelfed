import type { MediaFocus } from '@/types/pixelfed'

export type YearReviewState = 'none' | 'queued' | 'building' | 'ready' | 'too_few' | 'failed'

export interface YearReviewSummary {
  year: number
  state: YearReviewState
  built_at: string | null
}

export interface YearReviewPhoto {
  id: string
  type: 'image' | 'video' | 'story'
  status_id: string | null
  image_url: string
  url?: string | null
  preview_url?: string | null
  description?: string | null
  blurhash?: string | null
  width?: number | null
  height?: number | null
  focus?: MediaFocus | null
  colors?: string[]
}

export interface IntroCard {
  type: 'intro'
  stripes: string[]
}

export interface ColorCard {
  type: 'color'
  name: string
  hex: string
  count: number
  peak_month: number
  peak_count: number
  photos: YearReviewPhoto[]
}

export interface MonthsCard {
  type: 'months'
  peak_month: number
  months: { month: number; count: number; colors: string[] }[]
}

export interface TopPhotoCard {
  type: 'top_photo'
  likes: number
  posted_at: string | null
  place: { id: string; name: string; country: string | null } | null
  photo: YearReviewPhoto
}

export interface HashtagsCard {
  type: 'hashtags'
  total: number
  hashtags: { name: string; count: number }[]
}

export interface PlacesCard {
  type: 'places'
  total: number
  places: { id: string; name: string; country: string | null; count: number; photo: YearReviewPhoto | null }[]
}

export interface HoursCard {
  type: 'hours'
  name: 'early_bird' | 'day_shift' | 'golden_hour' | 'night_owl'
  from: number
  until: number
  count: number
  percent: number
  hours: number[]
}

export interface StoriesCard {
  type: 'stories'
  total: number
  top_views: number
  photo: YearReviewPhoto | null
}

export interface CollectionsCard {
  type: 'collections'
  total: number
  collections: {
    id: string
    title: string | null
    count: number
    colors: string[]
    photo: YearReviewPhoto | null
  }[]
}

export interface StarterKitsCard {
  type: 'starter_kits'
  total: number
  people: number
  follows: number
  avatars: string[]
}

export interface FollowersCard {
  type: 'followers'
  followers: number
  following: number
}

export interface SoundCard {
  type: 'sound'
  colors: string[]
  months: number[]
}

export interface ReceiptCard {
  type: 'receipt'
  lines: { key: string; name?: string | null; value: number }[]
}

export interface EndCard {
  type: 'share'
  photos: number
  color: string | null
}

export type YearReviewCard =
  | IntroCard
  | ColorCard
  | MonthsCard
  | TopPhotoCard
  | HashtagsCard
  | PlacesCard
  | HoursCard
  | StoriesCard
  | CollectionsCard
  | StarterKitsCard
  | FollowersCard
  | SoundCard
  | ReceiptCard
  | EndCard

export interface YearReview {
  year: number
  state: YearReviewState
  progress: number
  built_at?: string | null
  timezone?: string
  totals?: { photos: number; posts: number; likes: number; comments: number; alt_text: number }
  needed?: number
  cards?: YearReviewCard[]
  hidden?: YearReviewPhoto[]
}
