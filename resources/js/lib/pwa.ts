import { computed, ref, shallowRef } from 'vue'

interface InstallPromptEvent extends Event {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

export type InstallGuide = 'ios' | 'mac-safari'

const deferred = shallowRef<InstallPromptEvent | null>(null)
const standalone = ref(false)
const installed = ref(false)
const guideOpen = ref(false)

function displayStandalone(): boolean {
  const nav = navigator as Navigator & { standalone?: boolean }
  return (
    nav.standalone === true ||
    window.matchMedia('(display-mode: standalone)').matches ||
    window.matchMedia('(display-mode: window-controls-overlay)').matches
  )
}

export function installGuide(
  agent = navigator.userAgent,
  touchPoints = navigator.maxTouchPoints ?? 0,
): InstallGuide | null {
  const ios = /iPhone|iPad|iPod/.test(agent) || (/Macintosh/.test(agent) && touchPoints > 1)
  if (ios) {
    return 'ios'
  }
  const safari = /Safari\//.test(agent) && !/Chrome|Chromium|CriOS|FxiOS|Firefox|Edg|OPR|Android/.test(agent)
  return /Macintosh/.test(agent) && safari ? 'mac-safari' : null
}

export function initPwa() {
  standalone.value = displayStandalone()
  window.matchMedia('(display-mode: standalone)').addEventListener('change', () => {
    standalone.value = displayStandalone()
  })

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault()
    deferred.value = event as InstallPromptEvent
  })

  window.addEventListener('appinstalled', () => {
    deferred.value = null
    installed.value = true
    guideOpen.value = false
  })

  if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {})
    })
  }
}

export function usePwaInstall() {
  const guide = installGuide()
  const available = computed(() => !standalone.value && !installed.value && (deferred.value !== null || guide !== null))

  async function install() {
    const prompt = deferred.value
    if (prompt) {
      deferred.value = null
      await prompt.prompt().catch(() => {})
      const choice = await prompt.userChoice.catch(() => null)
      if (choice?.outcome === 'accepted') {
        installed.value = true
      }
      return
    }
    if (guide) {
      guideOpen.value = true
    }
  }

  return {
    available,
    guide,
    guideOpen,
    standalone: computed(() => standalone.value),
    install,
    closeGuide: () => {
      guideOpen.value = false
    },
  }
}
