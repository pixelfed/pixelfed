import { onBeforeUnmount, watch } from 'vue'
import { useRoute } from 'vue-router'
import { SETTING_QUERY } from '@/lib/settingsNav'

const FOCUSABLE = 'button, a[href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
const WAIT_MS = 4000
const SHOW_MS = 2400

export function useSettingHighlight() {
  const route = useRoute()
  let observer: MutationObserver | null = null
  let waitTimer: ReturnType<typeof setTimeout> | undefined
  let showTimer: ReturnType<typeof setTimeout> | undefined
  let current: HTMLElement | null = null

  function stop() {
    observer?.disconnect()
    observer = null
    clearTimeout(waitTimer)
  }

  function clear() {
    clearTimeout(showTimer)
    current?.removeAttribute('data-setting-highlight')
    current = null
  }

  function find(label: string): HTMLElement | null {
    return document.querySelector<HTMLElement>(`main [data-setting="${CSS.escape(label)}"]`)
  }

  function reveal(el: HTMLElement) {
    stop()
    clear()
    current = el
    el.setAttribute('data-setting-highlight', '')
    const reduce =
      document.documentElement.hasAttribute('data-reduce-motion') ||
      matchMedia('(prefers-reduced-motion: reduce)').matches
    el.scrollIntoView({ block: 'center', behavior: reduce ? 'auto' : 'smooth' })
    const target = el.matches(FOCUSABLE) ? el : el.querySelector<HTMLElement>(FOCUSABLE)
    target?.focus({ preventScroll: true })
    showTimer = setTimeout(clear, SHOW_MS)
  }

  function seek(label: string) {
    stop()
    const el = find(label)
    if (el) {
      reveal(el)
      return
    }
    observer = new MutationObserver(() => {
      const found = find(label)
      if (found) {
        reveal(found)
      }
    })
    observer.observe(document.body, { childList: true, subtree: true })
    waitTimer = setTimeout(stop, WAIT_MS)
  }

  watch(
    () => route.query[SETTING_QUERY],
    (value) => {
      if (typeof value === 'string' && value) {
        requestAnimationFrame(() => seek(value))
      }
    },
    { immediate: true },
  )

  onBeforeUnmount(() => {
    stop()
    clear()
  })
}
