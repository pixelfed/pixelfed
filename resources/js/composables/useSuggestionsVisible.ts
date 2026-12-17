import { readonly, ref } from 'vue'

const STORAGE_KEY = 'pf:suggestions'

function read(): boolean {
  try {
    return localStorage.getItem(STORAGE_KEY) !== 'off'
  } catch {
    return true
  }
}

const visible = ref(read())

function setSuggestionsVisible(value: boolean) {
  visible.value = value
  try {
    if (value) {
      localStorage.removeItem(STORAGE_KEY)
    } else {
      localStorage.setItem(STORAGE_KEY, 'off')
    }
  } catch {}
}

export function useSuggestionsVisible() {
  return { visible: readonly(visible), setSuggestionsVisible }
}
