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

export const COLLECTION_STYLES: { key: ProfileCollectionStyle; labelKey: string; hintKey: string }[] = [
  {
    key: 'square',
    labelKey: 'webui.settings.profile_display.collection_square',
    hintKey: 'webui.settings.profile_display.collection_square_hint',
  },
  {
    key: 'portrait',
    labelKey: 'webui.settings.profile_display.collection_portrait',
    hintKey: 'webui.settings.profile_display.collection_portrait_hint',
  },
  {
    key: 'circle',
    labelKey: 'webui.settings.profile_display.collection_circle',
    hintKey: 'webui.settings.profile_display.collection_circle_hint',
  },
  {
    key: 'mosaic',
    labelKey: 'webui.settings.profile_display.collection_mosaic',
    hintKey: 'webui.settings.profile_display.collection_mosaic_hint',
  },
  {
    key: 'stack',
    labelKey: 'webui.settings.profile_display.collection_stack',
    hintKey: 'webui.settings.profile_display.collection_stack_hint',
  },
  {
    key: 'overlay',
    labelKey: 'webui.settings.profile_display.collection_overlay',
    hintKey: 'webui.settings.profile_display.collection_overlay_hint',
  },
]
export const POST_STYLES: {
  key: ProfilePostStyle
  label: string
  labelKey: string
  hintKey: string
  icon: IconName
}[] = [
  {
    key: 'grid',
    label: 'Grid',
    labelKey: 'webui.settings.profile_display.post_grid',
    hintKey: 'webui.settings.profile_display.post_grid_hint',
    icon: 'grid-outline',
  },
  {
    key: 'portrait',
    label: 'Portrait',
    labelKey: 'webui.settings.profile_display.post_portrait',
    hintKey: 'webui.settings.profile_display.post_portrait_hint',
    icon: 'grid-outline',
  },
  {
    key: 'masonry',
    label: 'Masonry',
    labelKey: 'webui.settings.profile_display.post_masonry',
    hintKey: 'webui.settings.profile_display.post_masonry_hint',
    icon: 'view-masonry',
  },
  {
    key: 'rows',
    label: 'Rows',
    labelKey: 'webui.settings.profile_display.post_rows',
    hintKey: 'webui.settings.profile_display.post_rows_hint',
    icon: 'images-outline',
  },
]
export function withDisplay(value: Partial<ProfileDisplay> | null | undefined): ProfileDisplay {
  return { ...DEFAULT_DISPLAY, ...value }
}

export function visibleColumns(display: ProfileDisplay, compact: boolean): number {
  if (!compact) {
    return display.columns
  }
  return Math.min(display.columns, display.posts === 'masonry' ? 2 : 3)
}
