import { readonly, ref } from 'vue'

interface TextPostSettings {
  all: boolean
  accounts: string[]
}

const STORAGE_KEY = 'pf:text-posts'
const MAX_ACCOUNTS = 500

function read(): TextPostSettings {
  try {
    const stored: unknown = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? 'null')
    if (!stored || typeof stored !== 'object') {
      return { all: false, accounts: [] }
    }
    const values = stored as Record<string, unknown>
    const accounts = Array.isArray(values.accounts)
      ? values.accounts.filter((id): id is string => typeof id === 'string').slice(-MAX_ACCOUNTS)
      : []
    return { all: values.all === true, accounts }
  } catch {
    return { all: false, accounts: [] }
  }
}

const settings = ref<TextPostSettings>(read())

function save(next: TextPostSettings) {
  settings.value = next
  try {
    if (!next.all && next.accounts.length === 0) {
      localStorage.removeItem(STORAGE_KEY)
    } else {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(next))
    }
  } catch {}
}

function forAccount(id: string | null | undefined): boolean {
  return !!id && settings.value.accounts.includes(id)
}

function showFor(id: string | null | undefined): boolean {
  return settings.value.all || forAccount(id)
}

function toggleAccount(id: string) {
  const accounts = settings.value.accounts.filter((item) => item !== id)
  save({ ...settings.value, accounts: forAccount(id) ? accounts : [...accounts, id].slice(-MAX_ACCOUNTS) })
}

function toggleAll() {
  save({ ...settings.value, all: !settings.value.all })
}

export function useTextPosts() {
  return {
    settings: readonly(settings),
    forAccount,
    showFor,
    toggleAccount,
    toggleAll,
  }
}
