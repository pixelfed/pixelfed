import { readonly, ref } from 'vue'

export type FeedDensity = 'cards' | 'compact' | 'grid'
export type FeedCorners = 'none' | 'light' | 'rounded'
export type CornerSurface = 'rail' | 'dock' | 'tile' | 'masonry'

export interface FeedSettings {
  density: FeedDensity
  corners: FeedCorners
  stories: boolean
  counts: boolean
  likedBy: boolean
  blurSensitive: boolean
  altBadges: boolean
  local: boolean
  network: boolean
  hashtags: boolean
  circles: boolean
}

const STORAGE_KEY = 'pf:feed-settings'
const DENSITIES: FeedDensity[] = ['cards', 'compact', 'grid']
const CORNERS: FeedCorners[] = ['none', 'light', 'rounded']

const CORNER_CLASSES: Record<CornerSurface, Record<FeedCorners, string>> = {
  rail: { none: 'rounded-none', light: 'rounded-md', rounded: 'rounded-[20px]' },
  dock: { none: 'rounded-none', light: 'rounded-sm', rounded: 'rounded-3xl' },
  tile: { none: 'rounded-none', light: 'rounded-md', rounded: 'rounded-xl' },
  masonry: { none: 'rounded-none', light: 'rounded-sm', rounded: 'rounded-xl' },
}

export const FEED_DEFAULTS: FeedSettings = {
  density: 'cards',
  corners: 'light',
  stories: true,
  counts: true,
  likedBy: true,
  blurSensitive: true,
  altBadges: true,
  local: true,
  network: true,
  hashtags: true,
  circles: true,
}

function read(): FeedSettings {
  try {
    const stored: unknown = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? 'null')
    if (!stored || typeof stored !== 'object') {
      return { ...FEED_DEFAULTS }
    }
    const values = stored as Record<string, unknown>
    const out = { ...FEED_DEFAULTS }
    if (DENSITIES.includes(values.density as FeedDensity)) {
      out.density = values.density as FeedDensity
    }
    if (CORNERS.includes(values.corners as FeedCorners)) {
      out.corners = values.corners as FeedCorners
    }
    for (const key of [
      'stories',
      'counts',
      'likedBy',
      'blurSensitive',
      'altBadges',
      'local',
      'network',
      'hashtags',
      'circles',
    ] as const) {
      if (typeof values[key] === 'boolean') {
        out[key] = values[key]
      }
    }
    return out
  } catch {
    return { ...FEED_DEFAULTS }
  }
}

const settings = ref<FeedSettings>(read())
const customizing = ref(false)

function update(patch: Partial<FeedSettings>) {
  settings.value = { ...settings.value, ...patch }
  try {
    const changed = Object.fromEntries(
      Object.entries(settings.value).filter(([key, value]) => FEED_DEFAULTS[key as keyof FeedSettings] !== value),
    )
    if (Object.keys(changed).length) {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(changed))
    } else {
      localStorage.removeItem(STORAGE_KEY)
    }
  } catch {}
}

export function cornerClass(surface: CornerSurface, corners: FeedCorners): string {
  return CORNER_CLASSES[surface][corners]
}

function corner(surface: CornerSurface): string {
  return CORNER_CLASSES[surface][settings.value.corners]
}

export function useFeedSettings() {
  return {
    settings: readonly(settings),
    update,
    corner,
    customizing: readonly(customizing),
    openCustomize: () => {
      customizing.value = true
    },
    closeCustomize: () => {
      customizing.value = false
    },
  }
}
