import type { ProfileCollectionStyle, ProfileDisplay, ProfilePostStyle } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'

export const DEFAULT_DISPLAY: ProfileDisplay = {
  posts: 'grid',
  columns: 3,
  spacing: 'small',
  corners: 'light',
  start: 'posts',
  shares: true,
  switch: true,
  large_pin: false,
  collection_style: 'square',
  kit_style: 'covers',
  pinned_collections: [],
}

export const MAX_PINNED_COLLECTIONS = 6

export const COLLECTION_STYLES: { key: ProfileCollectionStyle; label: string; hint: string }[] = [
  { key: 'square', label: 'Square', hint: 'Square covers' },
  { key: 'portrait', label: 'Portrait', hint: 'Taller 4:5 covers' },
  { key: 'circle', label: 'Circle', hint: 'Round covers, titles only' },
  { key: 'mosaic', label: 'Mosaic', hint: 'Four photos from each' },
  { key: 'stack', label: 'Stack', hint: 'A cover on a small pile' },
  { key: 'overlay', label: 'Overlay', hint: 'Wide cards, title on the photo' },
]

export const POST_STYLES: { key: ProfilePostStyle; label: string; hint: string; icon: IconName }[] = [
  { key: 'grid', label: 'Grid', hint: 'Square tiles', icon: 'grid-outline' },
  { key: 'portrait', label: 'Portrait', hint: 'Taller 4:5 tiles', icon: 'grid-outline' },
  { key: 'masonry', label: 'Masonry', hint: 'Each photo at its own shape', icon: 'view-masonry' },
  { key: 'rows', label: 'Rows', hint: 'One photo per row with its caption', icon: 'images-outline' },
]

export function withDisplay(value: Partial<ProfileDisplay> | null | undefined): ProfileDisplay {
  return { ...DEFAULT_DISPLAY, ...(value ?? {}) }
}

export function visibleColumns(display: ProfileDisplay, compact: boolean): number {
  if (!compact) {
    return display.columns
  }
  return Math.min(display.columns, display.posts === 'masonry' ? 2 : 3)
}
