import { computed, ref } from 'vue'
import type { Router } from 'vue-router'
import { appConfig } from '@/lib/config'

const CHECK_GAP = 30_000
const POLL_MS = 10 * 60_000
const RETURN_GAP = 2 * 60_000
const SNOOZE_MS = 30 * 60_000
const BUILD_URL = '/api/v1.2/webui/build'
const RELOAD_GUARD = 10_000
const RELOAD_KEY = 'pf:reload'
const CHUNK_ERRORS = [
  'failed to fetch dynamically imported module',
  'error loading dynamically imported module',
  'importing a module script failed',
  'unable to preload css',
  'failed to load module script',
]

let stale = false
let lastCheck = 0
let checking: Promise<boolean> | null = null
let lastPoll = 0
let polling: Promise<void> | null = null
let snoozeTimer: ReturnType<typeof setTimeout> | undefined

const updateReady = ref(false)
const snoozed = ref(false)

export function isChunkError(error: unknown): boolean {
  if (!(error instanceof Error)) {
    return false
  }
  const text = `${error.name} ${error.message}`.toLowerCase()
  return error.name === 'ChunkLoadError' || CHUNK_ERRORS.some((needle) => text.includes(needle))
}

export function buildIsStale(): boolean {
  return stale
}

function markStale() {
  stale = true
  updateReady.value = true
}

/**
 * Asks the server which web UI build is live, and flags an update once it differs from the one this page loaded.
 */
export function pollBuild(loaded: string = appConfig.build): Promise<void> {
  if (!loaded || updateReady.value) {
    return Promise.resolve()
  }
  if (polling) {
    return polling
  }
  lastPoll = Date.now()
  polling = fetch(BUILD_URL, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then((response) => (response.ok ? response.json() : null))
    .then((data: { build?: unknown } | null) => {
      if (typeof data?.build === 'string' && data.build !== '' && data.build !== loaded) {
        updateReady.value = true
      }
    })
    .catch(() => {})
    .finally(() => {
      polling = null
    })
  return polling
}

function maybePoll() {
  if (document.visibilityState === 'visible' && Date.now() - lastPoll >= RETURN_GAP) {
    void pollBuild()
  }
}

/**
 * The "new version" notice: shown once a newer build is live, and back 30 minutes after being closed.
 */
export function useAppUpdate() {
  return {
    visible: computed(() => updateReady.value && !snoozed.value),
    refresh: () => window.location.reload(),
    dismiss: () => {
      snoozed.value = true
      clearTimeout(snoozeTimer)
      snoozeTimer = setTimeout(() => {
        snoozed.value = false
      }, SNOOZE_MS)
    },
  }
}

function readGuard(): { href: string; at: number } | null {
  try {
    const raw = window.sessionStorage.getItem(RELOAD_KEY)
    return raw ? (JSON.parse(raw) as { href: string; at: number }) : null
  } catch {
    return null
  }
}

export function hardNavigate(href: string): boolean {
  const guard = readGuard()
  if (guard && guard.href === href && Date.now() - guard.at < RELOAD_GUARD) {
    return false
  }
  try {
    window.sessionStorage.setItem(RELOAD_KEY, JSON.stringify({ href, at: Date.now() }))
  } catch {
    return false
  }
  window.location.assign(href)
  return true
}

export function checkBuild(url: string = import.meta.url): Promise<boolean> {
  if (stale) {
    return Promise.resolve(true)
  }
  if (checking) {
    return checking
  }
  let target: URL
  try {
    target = new URL(url, window.location.href)
  } catch {
    return Promise.resolve(false)
  }
  if (target.origin !== window.location.origin || !/^https?:$/.test(target.protocol)) {
    return Promise.resolve(false)
  }
  lastCheck = Date.now()
  checking = fetch(target.href, { method: 'HEAD', cache: 'no-store', credentials: 'same-origin' })
    .then((response) => {
      const type = response.headers.get('content-type') ?? ''
      if (response.status === 404 || response.status === 410 || (response.ok && type.includes('text/html'))) {
        markStale()
      }
      return stale
    })
    .catch(() => stale)
    .finally(() => {
      checking = null
    })
  return checking
}

function maybeCheck() {
  if (!stale && document.visibilityState === 'visible' && Date.now() - lastCheck >= CHECK_GAP) {
    void checkBuild()
  }
}

export function watchAppUpdates(router: Router) {
  document.addEventListener('visibilitychange', maybeCheck)
  window.addEventListener('focus', maybeCheck)
  if (appConfig.build) {
    lastPoll = Date.now()
    document.addEventListener('visibilitychange', maybePoll)
    window.addEventListener('focus', maybePoll)
    setInterval(() => {
      if (document.visibilityState === 'visible') {
        void pollBuild()
      }
    }, POLL_MS)
  }
  window.addEventListener('vite:preloadError', markStale)
  window.addEventListener('unhandledrejection', (event) => {
    if (isChunkError(event.reason)) {
      markStale()
    }
  })

  router.beforeEach((to, from) => {
    if (!stale || from.matched.length === 0) {
      return true
    }
    return hardNavigate(router.resolve(to).href) ? false : true
  })

  router.onError((error, to) => {
    if (isChunkError(error)) {
      markStale()
      hardNavigate(router.resolve(to).href)
    }
  })
}
