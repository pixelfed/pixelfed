import { computed, readonly, ref } from 'vue'
import { FEEDS, type FeedType } from '@/api/timelines'
import { useFeedSettings } from '@/composables/useFeedSettings'
import { useSiteConfig } from '@/composables/useSiteConfig'

const STORAGE_KEY = 'pf:feed'
const TAG_KEY = 'pf:feed-tag'
const CIRCLE_KEY = 'pf:feed-circle'

function read(): FeedType {
  try {
    const stored = localStorage.getItem(STORAGE_KEY)
    return stored && stored in FEEDS ? (stored as FeedType) : 'home'
  } catch {
    return 'home'
  }
}

function readKey(key: string): string | null {
  try {
    return localStorage.getItem(key) || null
  } catch {
    return null
  }
}

const chosen = ref<FeedType>(read())
const tag = ref<string | null>(readKey(TAG_KEY))
const circle = ref<string | null>(readKey(CIRCLE_KEY))

function save(key: string, value: string | null) {
  try {
    if (value) {
      localStorage.setItem(key, value)
    } else {
      localStorage.removeItem(key)
    }
  } catch {}
}

function setTag(name: string | null) {
  tag.value = name
  save(TAG_KEY, name)
}

function setCircle(id: string | null) {
  circle.value = id
  save(CIRCLE_KEY, id)
}

function setFeed(value: FeedType, name?: string) {
  chosen.value = value
  save(STORAGE_KEY, value === 'home' ? null : value)
  if (name === undefined) {
    return
  }
  if (value === 'circles') {
    setCircle(name)
  } else {
    setTag(name)
  }
}

export function useFeed() {
  const { settings } = useFeedSettings()
  const { config } = useSiteConfig()

  const circlesOn = computed(() => settings.value.circles && config.value?.features?.circles !== false)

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
    if (circlesOn.value) {
      out.push('circles')
    }
    return out
  })

  const feed = computed<FeedType>(() => (available.value.includes(chosen.value) ? chosen.value : 'home'))

  return {
    feed,
    tag: readonly(tag),
    circle: readonly(circle),
    available,
    setFeed,
    setTag,
    setCircle,
  }
}
