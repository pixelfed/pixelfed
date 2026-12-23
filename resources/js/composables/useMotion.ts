import { computed, readonly, ref, watchEffect } from 'vue'
import { appConfig } from '@/lib/config'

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
const account = ref(appConfig.reduceMotion)
const reduced = computed(() => setting.value || system.value || account.value)

export function motionReduced(): boolean {
  return reduced.value
}

export function setAccountMotion(value: boolean) {
  account.value = value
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
    if (reduced.value) {
      document.documentElement.dataset.reduceMotion = ''
    } else {
      delete document.documentElement.dataset.reduceMotion
    }
  })
}

export function useMotion() {
  return {
    systemReduced: readonly(system),
    accountReduced: readonly(account),
    reduced,
    setReduceMotion,
  }
}
