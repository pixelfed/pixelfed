import { computed, readonly, ref } from 'vue'

export const COUNTS_REFRESH_MINUTES: readonly number[] = [0, 1, 5]
export const OVERVIEW_REFRESH_MINUTES: readonly number[] = [0, 1, 5, 15, 30]

const COUNTS_KEY = 'pf:admin:refresh-counts'
const OVERVIEW_KEY = 'pf:admin:refresh-overview'
const COUNTS_DEFAULT = 1
const OVERVIEW_DEFAULT = 15

function read(key: string, allowed: readonly number[], fallback: number): number {
  try {
    const value = Number.parseInt(localStorage.getItem(key) ?? '', 10)
    return allowed.includes(value) ? value : fallback
  } catch {
    return fallback
  }
}

function write(key: string, value: number, fallback: number) {
  try {
    if (value === fallback) {
      localStorage.removeItem(key)
    } else {
      localStorage.setItem(key, String(value))
    }
  } catch {}
}

function interval(minutes: number): number | false {
  return minutes > 0 ? minutes * 60_000 : false
}

const counts = ref(read(COUNTS_KEY, COUNTS_REFRESH_MINUTES, COUNTS_DEFAULT))
const overview = ref(read(OVERVIEW_KEY, OVERVIEW_REFRESH_MINUTES, OVERVIEW_DEFAULT))
const countsInterval = computed(() => interval(counts.value))
const overviewInterval = computed(() => interval(overview.value))

function setCounts(minutes: number) {
  if (COUNTS_REFRESH_MINUTES.includes(minutes)) {
    counts.value = minutes
    write(COUNTS_KEY, minutes, COUNTS_DEFAULT)
  }
}

function setOverview(minutes: number) {
  if (OVERVIEW_REFRESH_MINUTES.includes(minutes)) {
    overview.value = minutes
    write(OVERVIEW_KEY, minutes, OVERVIEW_DEFAULT)
  }
}

/**
 * Picks up a refresh choice made in another tab of this browser.
 */
export function syncAdminRefresh(event: StorageEvent) {
  if (event.key === null || event.key === COUNTS_KEY) {
    counts.value = read(COUNTS_KEY, COUNTS_REFRESH_MINUTES, COUNTS_DEFAULT)
  }
  if (event.key === null || event.key === OVERVIEW_KEY) {
    overview.value = read(OVERVIEW_KEY, OVERVIEW_REFRESH_MINUTES, OVERVIEW_DEFAULT)
  }
}

/**
 * How often the admin sidebar counts and the Overview page refresh on their own, in minutes. 0 means off.
 * Saved in this browser only.
 */
export function useAdminRefresh() {
  return {
    counts: readonly(counts),
    overview: readonly(overview),
    countsInterval,
    overviewInterval,
    setCounts,
    setOverview,
  }
}
