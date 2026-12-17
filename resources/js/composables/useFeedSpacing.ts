import { readonly, ref } from 'vue'

export type FeedSpacing = 'default' | 'open' | 'compact'

const STORAGE_KEY = 'pf:compact-spacing'

export const FEED_GUTTERS: Record<FeedSpacing, string> = {
  default: 'gap-16 px-6',
  open: 'gap-16 px-6',
  compact: 'gap-6 px-4',
}

export const FEED_WIDTHS: Record<FeedSpacing, string> = {
  default: 'max-w-feed-rail',
  open: 'max-w-feed-open',
  compact: 'max-w-feed-max',
}

function read(): boolean {
  try {
    return localStorage.getItem(STORAGE_KEY) === '1'
  } catch {
    return false
  }
}

const compact = ref(read())

function setCompactSpacing(value: boolean) {
  compact.value = value
  try {
    if (value) {
      localStorage.setItem(STORAGE_KEY, '1')
    } else {
      localStorage.removeItem(STORAGE_KEY)
    }
  } catch {}
}

export function useFeedSpacing() {
  return { compact: readonly(compact), setCompactSpacing }
}
