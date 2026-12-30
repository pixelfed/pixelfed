import { computed, onBeforeUnmount, onMounted, readonly, ref, toValue, watchEffect, type MaybeRefOrGetter } from 'vue'
import { appConfig } from '@/lib/config'

type Visit = 'on' | 'off'

const STORAGE_KEY = 'pf:static-header'
const VISIT_KEY = 'pf:static-header-visit'
const PARAM = 'hs'

function readSaved(): boolean | null {
  try {
    const value = localStorage.getItem(STORAGE_KEY)
    return value === '1' ? true : value === '0' ? false : null
  } catch {
    return null
  }
}

function readVisit(): Visit | null {
  try {
    const value = sessionStorage.getItem(VISIT_KEY)
    return value === 'on' || value === 'off' ? value : null
  } catch {
    return null
  }
}

const locked = appConfig.staticHeaderLocked
const saved = ref<boolean | null>(readSaved())
const visit = ref<Visit | null>(locked ? null : readVisit())
const pinned = computed(() => {
  if (locked) {
    return appConfig.staticHeader
  }
  if (visit.value) {
    return visit.value === 'on'
  }
  return saved.value ?? appConfig.staticHeader
})

function setStaticHeader(value: boolean) {
  if (locked) {
    return
  }
  saved.value = value
  visit.value = null
  try {
    sessionStorage.removeItem(VISIT_KEY)
    localStorage.setItem(STORAGE_KEY, value ? '1' : '0')
  } catch {}
}

export function initStaticHeader() {
  const param = new URLSearchParams(window.location.search).get(PARAM)
  if (locked || (param !== '1' && param !== '0')) {
    return
  }
  visit.value = param === '1' ? 'on' : 'off'
  try {
    sessionStorage.setItem(VISIT_KEY, visit.value)
  } catch {}
}

export function useStaticHeader() {
  return {
    pinned,
    locked,
    saved: readonly(saved),
    visit: readonly(visit),
    setStaticHeader,
  }
}

export function usePinnedHeader(enabled: MaybeRefOrGetter<boolean> = true, clearance = 80) {
  const scrolled = ref(false)
  const active = computed(() => pinned.value && toValue(enabled))

  function update() {
    scrolled.value = window.scrollY > 4
  }

  onMounted(() => {
    update()
    window.addEventListener('scroll', update, { passive: true })
  })
  onBeforeUnmount(() => window.removeEventListener('scroll', update))

  watchEffect((onCleanup) => {
    if (!active.value) {
      return
    }
    const root = document.documentElement
    root.style.scrollPaddingTop = `${clearance}px`
    onCleanup(() => root.style.removeProperty('scroll-padding-top'))
  })

  const headerClass = computed(() =>
    active.value
      ? [
          'sticky top-0 z-30 border-b bg-bg/95 backdrop-blur-xl backdrop-saturate-150 transition-[border-color] duration-200 supports-[backdrop-filter]:bg-bg/75 motion-reduce:transition-none',
          scrolled.value ? 'border-line' : 'border-transparent',
        ]
      : [],
  )

  return { active, scrolled: readonly(scrolled), headerClass }
}
