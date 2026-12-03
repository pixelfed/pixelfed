import { computed, readonly, ref } from 'vue'
import { FEEDS, type FeedType } from '@/api/timelines'
import { useFeedSettings } from '@/composables/useFeedSettings'

const STORAGE_KEY = 'pf:feed'
const TAG_KEY = 'pf:feed-tag'

function read(): FeedType {
  try {
    const stored = localStorage.getItem(STORAGE_KEY)
    return stored && stored in FEEDS ? (stored as FeedType) : 'home'
  } catch {
    return 'home'
  }
}

function readTag(): string | null {
  try {
    return localStorage.getItem(TAG_KEY) || null
  } catch {
    return null
  }
}

const chosen = ref<FeedType>(read())
const tag = ref<string | null>(readTag())

function save(key: string, value: string | null) {
  try {
    if (value) {
      localStorage.setItem(key, value)
    } else {
      localStorage.removeItem(key)
    }
  } catch {}
}

function setFeed(value: FeedType, name?: string) {
  chosen.value = value
  save(STORAGE_KEY, value === 'home' ? null : value)
  if (name !== undefined) {
    setTag(name)
  }
}

function setTag(name: string | null) {
  tag.value = name
  save(TAG_KEY, name)
}

export function useFeed() {
  const { settings } = useFeedSettings()

  const available = computed<FeedType[]>(() => {
    const out: FeedType[] = ['home']
    if (settings.value.local) {
      out.push('local')
    }
    if (settings.value.network) {
      out.push('public')
    }
    if (settings.value.hashtags) {
      out.push('tags')
    }
    return out
  })

  const feed = computed<FeedType>(() => (available.value.includes(chosen.value) ? chosen.value : 'home'))

  return {
    feed,
    tag: readonly(tag),
    available,
    setFeed,
    setTag,
  }
}
