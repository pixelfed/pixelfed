import { computed, readonly, ref } from 'vue'

const STORAGE_KEY = 'pf:admin:sidebar'
const OPEN_DELAY = 90
const CLOSE_DELAY = 300
const wideMedia = window.matchMedia('(min-width: 1100px)')
const compactMedia = window.matchMedia('(max-width: 699px)')

function read(): boolean {
  try {
    return localStorage.getItem(STORAGE_KEY) === 'pinned'
  } catch {
    return false
  }
}

const preference = ref(read())
const canPin = ref(wideMedia.matches)
const compact = ref(compactMedia.matches)
const peeking = ref(false)
const sheetOpen = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined
let listening = false

const pinned = computed(() => preference.value && canPin.value)
const open = computed(() => pinned.value || peeking.value)
const floating = computed(() => peeking.value && !pinned.value)

function listen() {
  if (listening) {
    return
  }
  listening = true
  wideMedia.addEventListener('change', (event) => {
    canPin.value = event.matches
  })
  compactMedia.addEventListener('change', (event) => {
    compact.value = event.matches
    sheetOpen.value = false
    peeking.value = false
  })
}

function schedule(value: boolean, delay: number) {
  clearTimeout(timer)
  timer = setTimeout(() => {
    peeking.value = value
  }, delay)
}

function peek() {
  if (!pinned.value) {
    schedule(true, OPEN_DELAY)
  }
}

function peekNow() {
  clearTimeout(timer)
  if (!pinned.value) {
    peeking.value = true
  }
}

function release() {
  schedule(false, CLOSE_DELAY)
}

function close() {
  clearTimeout(timer)
  peeking.value = false
}

function togglePin() {
  if (!canPin.value) {
    peeking.value = !peeking.value
    return
  }
  preference.value = !preference.value
  peeking.value = false
  try {
    localStorage.setItem(STORAGE_KEY, preference.value ? 'pinned' : 'collapsed')
  } catch {}
}

export function useAdminSidebar() {
  listen()

  return {
    pinned,
    open,
    floating,
    canPin: readonly(canPin),
    compact: readonly(compact),
    sheetOpen,
    peek,
    peekNow,
    release,
    close,
    togglePin,
  }
}
