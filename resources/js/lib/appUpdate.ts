import type { Router } from 'vue-router'

const CHECK_GAP = 30_000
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
