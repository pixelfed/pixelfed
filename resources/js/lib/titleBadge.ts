import { formatBadge } from '@/utils/format'

let count = 0
let base = ''
let written = ''
let observer: MutationObserver | null = null

function render() {
  const next = count > 0 ? `(${formatBadge(count)}) ${base}` : base
  if (document.title !== next) {
    written = next
    document.title = next
  }
}

function watchTitle() {
  if (observer || typeof MutationObserver === 'undefined') {
    return
  }
  base = document.title
  observer = new MutationObserver(() => {
    if (document.title === written) {
      return
    }
    base = document.title
    render()
  })
  observer.observe(document.head, { subtree: true, childList: true, characterData: true })
}

export function setTitleCount(value: number) {
  watchTitle()
  count = Math.max(0, value)
  render()
}

export function clearTitleCount() {
  count = 0
  if (observer) {
    render()
    observer.disconnect()
    observer = null
  }
}

interface BadgingNavigator {
  setAppBadge?: (contents?: number) => Promise<void>
  clearAppBadge?: () => Promise<void>
}

export function setAppBadge(value: number) {
  const badging = navigator as BadgingNavigator
  const result = value > 0 ? badging.setAppBadge?.(value) : badging.clearAppBadge?.()
  result?.catch(() => {})
}
