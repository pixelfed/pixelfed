import { computed, readonly, ref, watchEffect } from 'vue'

export type LayoutName = 'rail' | 'dock' | 'pill'
export type ContentLayout = 'rail' | 'dock'

const STORAGE_KEY = 'pf:layout'
const DEFAULT_LAYOUT: LayoutName = 'rail'
const LAYOUTS: LayoutName[] = ['rail', 'dock', 'pill']
const compactMedia = window.matchMedia('(max-width: 699px)')
const narrowMedia = window.matchMedia('(max-width: 1023px)')

function read(): LayoutName {
  try {
    const stored = localStorage.getItem(STORAGE_KEY)
    return LAYOUTS.find((name) => name === stored) ?? DEFAULT_LAYOUT
  } catch {
    return DEFAULT_LAYOUT
  }
}

const layout = ref<LayoutName>(read())
const isCompact = ref(compactMedia.matches)
const isNarrow = ref(narrowMedia.matches)

const shell = computed<LayoutName>(() => {
  if (isCompact.value) {
    return layout.value === 'dock' ? 'dock' : 'pill'
  }
  return layout.value
})
const pillUpright = computed(() => shell.value === 'pill' && !isNarrow.value)
const active = computed<ContentLayout>(() => {
  if (shell.value === 'pill') {
    return pillUpright.value ? 'rail' : 'dock'
  }
  return shell.value
})
const postStyle = computed<ContentLayout>(() => (shell.value === 'pill' ? 'rail' : active.value))

function setLayout(value: LayoutName) {
  layout.value = value
  try {
    localStorage.setItem(STORAGE_KEY, value)
  } catch {}
}

export function initLayout() {
  compactMedia.addEventListener('change', (event) => {
    isCompact.value = event.matches
  })
  narrowMedia.addEventListener('change', (event) => {
    isNarrow.value = event.matches
  })
  watchEffect(() => {
    document.documentElement.dataset.layout = active.value
    document.documentElement.dataset.shell = shell.value
  })
}

export function useLayout() {
  return {
    layout: readonly(layout),
    active,
    postStyle,
    shell,
    pillUpright,
    isCompact: readonly(isCompact),
    isNarrow: readonly(isNarrow),
    setLayout,
  }
}
