import { nextTick } from 'vue'
import type { Router } from 'vue-router'
import { motionReduced } from '@/composables/useMotion'

export type TransitionKind = 'page' | 'back' | 'open' | 'close' | 'swap' | 'next' | 'prev' | 'theme' | 'layout'

export interface TransitionOptions {
  kind: TransitionKind
  heroes?: 'click' | 'return'
  slide?: () => Element | null | undefined
  origin?: { x: number; y: number }
}

interface Click {
  target: Element
  x: number
  y: number
  at: number
}

interface Candidate {
  el: Element
  area: number
  distance: number
}

const HERO_LIMIT = 4
const CLICK_WINDOW = 1000
const HERO_WAIT = 200
const DECODE_WAIT = 150
const ROUTE_TIMEOUT = 1500
const START_TIMEOUT = 800

let lastClick: Click | null = null
let cleanupActive: (() => void) | null = null
let routeHint: { options: TransitionOptions; at: number } | null = null

function wait(ms: number): Promise<void> {
  return new Promise((resolve) => window.setTimeout(resolve, ms))
}

async function settle(): Promise<void> {
  await nextTick()
  await wait(0)
  await nextTick()
}

export function transitionsEnabled(): boolean {
  return (
    typeof document.startViewTransition === 'function' && !motionReduced() && document.visibilityState === 'visible'
  )
}

function heroKeys(el: Element): string[] {
  return (el.getAttribute('data-hero') ?? '').split(/\s+/).filter(Boolean)
}

function visibleArea(el: Element): number {
  const rect = el.getBoundingClientRect()
  if (rect.width === 0 || rect.height === 0) {
    return 0
  }
  let left = Math.max(rect.left, 0)
  let top = Math.max(rect.top, 0)
  let right = Math.min(rect.right, window.innerWidth)
  let bottom = Math.min(rect.bottom, window.innerHeight)
  for (let node: Element | null = el; node && node !== document.documentElement; node = node.parentElement) {
    const style = getComputedStyle(node)
    if (style.visibility === 'hidden' || style.opacity === '0') {
      return 0
    }
    if (node !== el && (style.overflowX !== 'visible' || style.overflowY !== 'visible')) {
      const box = node.getBoundingClientRect()
      left = Math.max(left, box.left)
      top = Math.max(top, box.top)
      right = Math.min(right, box.right)
      bottom = Math.min(bottom, box.bottom)
    }
  }
  return Math.max(0, right - left) * Math.max(0, bottom - top)
}

function centerDistance(a: DOMRect, b: DOMRect | null): number {
  if (!b) {
    return 0
  }
  return Math.hypot(a.left + a.width / 2 - (b.left + b.width / 2), a.top + a.height / 2 - (b.top + b.height / 2))
}

function distinct(elements: Element[]): Element[] {
  const seen = new Set<string>()
  const out: Element[] = []
  for (const el of elements) {
    const signature = heroKeys(el).join(' ')
    if (!signature || seen.has(signature)) {
      continue
    }
    seen.add(signature)
    out.push(el)
  }
  return out.slice(0, HERO_LIMIT)
}

function topOverlay(): HTMLElement | null {
  const overlays = [...document.querySelectorAll<HTMLElement>('[data-vt-overlay]')]
  for (let i = overlays.length - 1; i >= 0; i--) {
    const overlay = overlays[i]
    if (overlay && overlay.getBoundingClientRect().width > 0) {
      return overlay
    }
  }
  return null
}

function panelOf(overlay: Element | null): Element | null {
  return overlay?.querySelector('[data-vt-panel]') ?? null
}

function underClick(el: Element, click: Click): boolean {
  const rect = el.getBoundingClientRect()
  return click.x >= rect.left && click.x <= rect.right && click.y >= rect.top && click.y <= rect.bottom
}

function clickHeroes(): Element[] {
  const click = lastClick
  if (!click || performance.now() - click.at > CLICK_WINDOW || !click.target.isConnected) {
    return []
  }
  const found = new Set<Element>()
  const own = click.target.closest('[data-hero]')
  if (own) {
    found.add(own)
  }
  const control = click.target.closest('a, button, [role="button"]')
  control?.querySelectorAll('[data-hero]').forEach((el) => found.add(el))
  const host = (control ?? click.target).parentElement
  if (host) {
    for (const el of host.children) {
      if (el.hasAttribute('data-hero') && underClick(el, click)) {
        found.add(el)
      }
    }
  }
  const all = [...found]
  return distinct(all.filter((el) => !all.some((other) => other !== el && other.contains(el)) && visibleArea(el) > 0))
}

function returnHeroes(scope: Element | null): Element[] {
  const containers = [...(scope ?? document).querySelectorAll('[data-hero-detail]')]
  if (scope?.hasAttribute('data-hero-detail')) {
    containers.unshift(scope)
  }
  let best: Element | null = null
  let bestArea = 0
  for (const container of containers) {
    const heroes = container.hasAttribute('data-hero') ? [container] : []
    heroes.push(...container.querySelectorAll('[data-hero]'))
    for (const el of heroes) {
      const area = visibleArea(el)
      if (area > bestArea) {
        best = el
        bestArea = area
      }
    }
  }
  return best ? [best] : []
}

function findMatch(source: Element, from: DOMRect | null, detailOnly: boolean, used: Set<Element>): Element | null {
  const keys = heroKeys(source)
  const candidates: Candidate[] = []
  for (const el of document.querySelectorAll('[data-hero]')) {
    if (el === source || used.has(el) || !heroKeys(el).some((key) => keys.includes(key))) {
      continue
    }
    if (detailOnly && !el.closest('[data-hero-detail]')) {
      continue
    }
    const area = visibleArea(el)
    if (area > 0) {
      candidates.push({ el, area, distance: centerDistance(el.getBoundingClientRect(), from) })
    }
  }
  candidates.sort((a, b) =>
    Math.abs(a.area - b.area) > Math.max(a.area, b.area) * 0.1 ? b.area - a.area : a.distance - b.distance,
  )
  return candidates[0]?.el ?? null
}

async function decoded(el: Element): Promise<void> {
  const image = el instanceof HTMLImageElement ? el : el.querySelector('img')
  if (!image || !image.src) {
    return
  }
  await Promise.race([image.decode().catch(() => undefined), wait(DECODE_WAIT)])
}

function milliseconds(value: string, fallback: number): number {
  const amount = parseFloat(value)
  if (Number.isNaN(amount)) {
    return fallback
  }
  return value.trim().endsWith('ms') ? amount : amount * 1000
}

function reveal(origin: { x: number; y: number }) {
  const radius = Math.hypot(
    Math.max(origin.x, window.innerWidth - origin.x),
    Math.max(origin.y, window.innerHeight - origin.y),
  )
  const styles = getComputedStyle(document.documentElement)
  document.documentElement.animate(
    {
      clipPath: [`circle(0px at ${origin.x}px ${origin.y}px)`, `circle(${radius}px at ${origin.x}px ${origin.y}px)`],
    },
    {
      duration: milliseconds(styles.getPropertyValue('--pf-vt-reveal'), 480),
      easing: styles.getPropertyValue('--pf-vt-ease').trim() || 'ease-out',
      pseudoElement: '::view-transition-new(root)',
    },
  )
}

export function transition(update: () => unknown, options: TransitionOptions): Promise<void> {
  if (!transitionsEnabled()) {
    lastClick = null
    return Promise.resolve(update()).then(() => undefined)
  }

  cleanupActive?.()

  const root = document.documentElement
  const named = new Map<HTMLElement, string>()
  const hidden = new Set<HTMLElement>()
  const kind = options.kind
  const slides = kind === 'next' || kind === 'prev'
  const layered = kind !== 'theme' && kind !== 'layout'
  let done = false

  const setName = (el: Element | null | undefined, name: string) => {
    if (el instanceof HTMLElement) {
      el.style.viewTransitionName = name
      named.set(el, name)
    }
  }
  const clearName = (el: Element) => {
    if (el instanceof HTMLElement && named.has(el)) {
      el.style.viewTransitionName = ''
      named.delete(el)
    }
  }
  const cleanup = () => {
    if (done) {
      return
    }
    done = true
    named.forEach((_name, el) => {
      el.style.viewTransitionName = ''
    })
    hidden.forEach((el) => {
      el.style.visibility = ''
    })
    delete root.dataset.vt
    if (cleanupActive === cleanup) {
      cleanupActive = null
    }
  }
  cleanupActive = cleanup

  root.dataset.vt = kind
  const overlayBefore = layered ? topOverlay() : null
  setName(overlayBefore, 'pf-overlay-out')
  if (!slides) {
    setName(panelOf(overlayBefore), 'pf-panel-out')
  }
  const slideOld = slides ? (options.slide?.() ?? panelOf(overlayBefore)) : null
  setName(slideOld, 'pf-slide-out')

  const sources =
    options.heroes === 'click' ? clickHeroes() : options.heroes === 'return' ? returnHeroes(overlayBefore) : []
  const rects = sources.map((el) => el.getBoundingClientRect())
  sources.forEach((el, index) => setName(el, `pf-hero-${index + 1}`))
  lastClick = null

  const view = document.startViewTransition(async () => {
    await update()
    await settle()
    if (done) {
      return
    }

    if (slides) {
      const slideNew = options.slide?.() ?? panelOf(topOverlay())
      if (slideOld && slideOld !== slideNew) {
        clearName(slideOld)
      }
      setName(slideNew, 'pf-slide-in')
    }

    const overlayAfter = layered ? topOverlay() : null
    const opened = !!overlayAfter && overlayAfter !== overlayBefore
    const closed = !!overlayBefore && !overlayBefore.isConnected
    if (opened) {
      setName(overlayAfter, 'pf-overlay-in')
      if (!slides) {
        setName(panelOf(overlayAfter), 'pf-panel-in')
      }
    }
    if ((kind === 'page' || kind === 'back') && (opened || closed)) {
      root.dataset.vt = opened ? 'open' : 'close'
    }

    if (sources.length === 0) {
      return
    }
    sources.forEach(clearName)
    const detailOnly = options.heroes === 'click'
    const deadline = performance.now() + (detailOnly ? HERO_WAIT : 0)
    let matches: (Element | null)[] = []
    for (;;) {
      const used = new Set<Element>()
      matches = sources.map((source, index) => {
        if (!detailOnly && source.isConnected) {
          return null
        }
        const match = findMatch(source, rects[index] ?? null, detailOnly, used)
        if (match) {
          used.add(match)
        }
        return match
      })
      if (matches.some(Boolean) || performance.now() >= deadline) {
        break
      }
      await wait(40)
      await nextTick()
    }
    matches.forEach((match, index) => setName(match, `pf-hero-${index + 1}`))
    if (detailOnly) {
      sources.forEach((source, index) => {
        const match = matches[index]
        if (!match) {
          return
        }
        const signature = heroKeys(source).join(' ')
        for (const el of document.querySelectorAll<HTMLElement>('[data-hero]')) {
          if (el !== match && heroKeys(el).join(' ') === signature && !el.closest('[data-hero-detail]')) {
            el.style.visibility = 'hidden'
            hidden.add(el)
          }
        }
      })
    }
    await Promise.all(matches.map((match) => (match ? decoded(match) : undefined)))
  })

  view.ready.then(
    () => {
      if (kind === 'theme' && options.origin) {
        reveal(options.origin)
      }
    },
    () => undefined,
  )
  view.finished.then(cleanup, cleanup)
  return view.updateCallbackDone.then(
    () => undefined,
    () => undefined,
  )
}

export function setRouteTransition(options: TransitionOptions) {
  routeHint = { options, at: performance.now() }
}

function historyPosition(): number | null {
  const position: unknown = window.history.state?.position
  return typeof position === 'number' ? position : null
}

export function installViewTransitions(router: Router) {
  document.addEventListener(
    'click',
    (event) => {
      if (event.target instanceof Element) {
        lastClick = { target: event.target, x: event.clientX, y: event.clientY, at: performance.now() }
      }
    },
    true,
  )

  let position = historyPosition()
  let finish: (() => void) | null = null

  router.beforeResolve((to, from) => {
    const hint = routeHint && performance.now() - routeHint.at < CLICK_WINDOW ? routeHint.options : null
    routeHint = null
    if (!transitionsEnabled() || from.matched.length === 0 || to.path === from.path) {
      return true
    }
    const current = historyPosition()
    const back = current !== null && position !== null && current < position
    return new Promise<boolean>((resolve) => {
      let late = false
      const fallback = window.setTimeout(() => {
        late = true
        resolve(true)
      }, START_TIMEOUT)
      try {
        void transition(
          () =>
            new Promise<void>((done) => {
              window.clearTimeout(fallback)
              if (late) {
                done()
                return
              }
              finish = done
              resolve(true)
              window.setTimeout(done, ROUTE_TIMEOUT)
            }),
          hint ?? { kind: back ? 'back' : 'page', heroes: back ? 'return' : 'click' },
        )
      } catch {
        window.clearTimeout(fallback)
        resolve(true)
      }
    })
  })

  router.afterEach(() => {
    position = historyPosition()
    const done = finish
    finish = null
    if (done) {
      void nextTick().then(() => window.setTimeout(done, 0))
    }
  })
}
