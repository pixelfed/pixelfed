import { computed, readonly, ref, watchEffect } from 'vue'

const STORAGE_KEY = 'pf:reduce-motion'
const media = window.matchMedia('(prefers-reduced-motion: reduce)')

function read(): boolean {
  try {
    return localStorage.getItem(STORAGE_KEY) === '1'
  } catch {
    return false
  }
}

const setting = ref(read())
const system = ref(media.matches)

export function motionReduced(): boolean {
  return setting.value || system.value
}

function setReduceMotion(value: boolean) {
  setting.value = value
  try {
    if (value) {
      localStorage.setItem(STORAGE_KEY, '1')
    } else {
      localStorage.removeItem(STORAGE_KEY)
    }
  } catch {}
}

export function initMotion() {
  media.addEventListener('change', (event) => {
    system.value = event.matches
  })
  watchEffect(() => {
    if (setting.value || system.value) {
      document.documentElement.dataset.reduceMotion = ''
    } else {
      delete document.documentElement.dataset.reduceMotion
    }
  })
}

export function useMotion() {
  return {
    reduceMotion: readonly(setting),
    systemReduced: readonly(system),
    reduced: computed(() => setting.value || system.value),
    setReduceMotion,
  }
}
