import { computed, readonly, ref, shallowRef, watch } from 'vue'
import { fetchEmojiPreferences, updateEmojiPreferences, type EmojiPreferences } from '@/api/emoji'
import { useSession } from '@/composables/useSession'
import { getErrorStatus } from '@/lib/http'

interface Entry {
  score: number
  at: number
}

interface Stored {
  tone: number
  toneDirty: boolean
  entries: [string, number, number][]
  pending: [string, number][]
}

export const SUGGESTED_EMOJI = [
  '❤️',
  '🔥',
  '😍',
  '😂',
  '👏',
  '🙏',
  '📸',
  '✨',
  '👍',
  '😊',
  '🎉',
  '💯',
  '🌅',
  '🙌',
  '😭',
  '👀',
] as const

const DAY = 86_400_000
const LIMIT = 64
const BATCH = 50
const FLUSH_DELAY = 3000

const account = ref<string | null>(null)
const entries = shallowRef<ReadonlyMap<string, Entry>>(new Map())
const tone = ref(0)
const synced = ref(false)
let halfLife = 14 * DAY
let pending = new Map<string, number>()
let inflight = new Map<string, number>()
let toneDirty = false
let fetching: Promise<void> | null = null
let flushing = false
let timer: ReturnType<typeof setTimeout> | undefined

function storageKey(): string | null {
  return account.value ? `pf:emoji:${account.value}` : null
}

function decayed(entry: Entry, now: number): number {
  return entry.score * 2 ** (-(now - entry.at) / halfLife)
}

function bump(map: Map<string, Entry>, key: string, count: number, now: number) {
  const current = map.get(key)
  map.set(key, { score: (current ? decayed(current, now) : 0) + count, at: now })
}

function ranked(map: ReadonlyMap<string, Entry>, now = Date.now()): [string, number][] {
  return [...map]
    .map(([key, entry]): [string, number] => [key, decayed(entry, now)])
    .toSorted((a, b) => b[1] - a[1])
    .slice(0, LIMIT)
}

function merged(): Map<string, number> {
  const all = new Map(inflight)
  for (const [key, count] of pending) {
    all.set(key, (all.get(key) ?? 0) + count)
  }
  return all
}

function persist() {
  const key = storageKey()
  if (!key) {
    return
  }
  const now = Date.now()
  const data: Stored = {
    tone: tone.value,
    toneDirty,
    entries: ranked(entries.value, now).map(([emoji, score]) => [emoji, Math.round(score * 1000) / 1000, now]),
    pending: [...merged()],
  }
  try {
    localStorage.setItem(key, JSON.stringify(data))
  } catch {
    return
  }
}

function hydrate() {
  const key = storageKey()
  entries.value = new Map()
  pending = new Map()
  inflight = new Map()
  tone.value = 0
  toneDirty = false
  synced.value = false
  fetching = null
  if (!key) {
    return
  }
  try {
    const stored = JSON.parse(localStorage.getItem(key) ?? 'null') as Stored | null
    if (!stored) {
      return
    }
    entries.value = new Map(stored.entries.map(([emoji, score, at]) => [emoji, { score, at }]))
    pending = new Map(stored.pending)
    tone.value = stored.tone
    toneDirty = stored.toneDirty
  } catch {
    return
  }
}

function apply(result: EmojiPreferences) {
  const now = Date.now()
  halfLife = Math.max(1, result.half_life_days) * DAY
  const map = new Map(result.frequent.map((item): [string, Entry] => [item.emoji, { score: item.score, at: now }]))
  for (const [key, count] of merged()) {
    bump(map, key, count, now)
  }
  entries.value = map
  if (!toneDirty) {
    tone.value = result.skin_tone
  }
  synced.value = true
  persist()
}

function schedule(delay = FLUSH_DELAY) {
  clearTimeout(timer)
  timer = setTimeout(() => void flush(), delay)
}

async function flush() {
  clearTimeout(timer)
  if (flushing || !account.value || (!pending.size && !toneDirty)) {
    return
  }
  flushing = true
  const owner = account.value
  const batch = [...pending].slice(0, BATCH)
  inflight = new Map(batch)
  for (const [key] of batch) {
    pending.delete(key)
  }
  const sentTone = toneDirty
  toneDirty = false
  persist()
  let ok = false
  try {
    const result = await updateEmojiPreferences({
      ...(sentTone ? { skin_tone: tone.value } : {}),
      ...(batch.length ? { uses: batch.map(([emoji, count]) => ({ emoji, count: Math.min(count, 100) })) } : {}),
    })
    if (account.value === owner) {
      ok = true
      inflight = new Map()
      apply(result)
    }
  } catch (error) {
    const status = getErrorStatus(error)
    if (account.value === owner && (status === null || status === 429 || status >= 500)) {
      for (const [key, count] of inflight) {
        pending.set(key, (pending.get(key) ?? 0) + count)
      }
      toneDirty = toneDirty || sentTone
    }
  } finally {
    if (account.value === owner) {
      inflight = new Map()
      persist()
    }
    flushing = false
  }
  if (ok && (pending.size || toneDirty)) {
    schedule()
  }
}

function sync(): Promise<void> {
  if (!account.value) {
    return Promise.resolve()
  }
  if (!fetching) {
    const owner = account.value
    fetching = fetchEmojiPreferences()
      .then((result) => {
        if (account.value === owner) {
          apply(result)
          if (pending.size || toneDirty) {
            schedule(500)
          }
        }
      })
      .catch(() => {
        fetching = null
      })
  }
  return fetching
}

function record(key: string) {
  if (!account.value) {
    return
  }
  const map = new Map(entries.value)
  bump(map, key, 1, Date.now())
  entries.value = map
  pending.set(key, (pending.get(key) ?? 0) + 1)
  persist()
  schedule()
}

function setTone(value: number) {
  tone.value = Math.min(5, Math.max(0, Math.round(value)))
  toneDirty = true
  persist()
  schedule(800)
}

if (typeof document !== 'undefined') {
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') {
      void flush()
    }
  })
}

const frequent = computed(() => ranked(entries.value).map(([key]) => key))

export function useEmojiPreferences() {
  const { user } = useSession()

  watch(
    () => user.value?.id ?? null,
    (id) => {
      if (id !== account.value) {
        clearTimeout(timer)
        account.value = id
        hydrate()
      }
    },
    { immediate: true },
  )

  return {
    frequent,
    tone: readonly(tone),
    synced: readonly(synced),
    sync,
    record,
    setTone,
    flush,
  }
}
