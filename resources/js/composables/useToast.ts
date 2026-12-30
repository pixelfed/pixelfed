import { computed, ref } from 'vue'
import type { IconName } from '@/utils/ionicons'

export interface ToastAction {
  label: string
  run: () => void
}

export interface Toast {
  id: number
  message: string
  icon?: IconName
  action?: ToastAction
}

const current = ref<Toast | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined
let sequence = 0

function dismiss() {
  clearTimeout(timer)
  current.value = null
}

function schedule(duration: number) {
  clearTimeout(timer)
  timer = setTimeout(dismiss, duration)
}

function show(toast: Omit<Toast, 'id'>, duration = 5000) {
  sequence += 1
  current.value = { ...toast, id: sequence }
  schedule(duration)
}

function hold() {
  clearTimeout(timer)
}

function release() {
  if (current.value) {
    schedule(3000)
  }
}

export function useToast() {
  return {
    current: computed(() => current.value),
    show,
    dismiss,
    hold,
    release,
  }
}
