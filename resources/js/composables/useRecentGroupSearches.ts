import { ref, toValue, watch, type MaybeRefOrGetter } from 'vue'

const LIMIT = 6

function storageKey(id: string): string {
  return `pf:group-search:${id}`
}

function read(id: string): string[] {
  try {
    const parsed = JSON.parse(localStorage.getItem(storageKey(id)) ?? '[]')
    return Array.isArray(parsed)
      ? parsed.filter((item): item is string => typeof item === 'string' && item.trim() !== '').slice(0, LIMIT)
      : []
  } catch {
    return []
  }
}

function write(id: string, list: string[]) {
  try {
    if (list.length) {
      localStorage.setItem(storageKey(id), JSON.stringify(list))
    } else {
      localStorage.removeItem(storageKey(id))
    }
  } catch {
    return
  }
}

export function useRecentGroupSearches(id: MaybeRefOrGetter<string>) {
  const items = ref<string[]>(read(toValue(id)))

  watch(
    () => toValue(id),
    (next) => {
      items.value = read(next)
    },
  )

  function remember(query: string) {
    const value = query.trim().replace(/\s+/g, ' ')
    if (value.length < 2) {
      return
    }
    const next = [value, ...items.value.filter((item) => item.toLowerCase() !== value.toLowerCase())].slice(0, LIMIT)
    items.value = next
    write(toValue(id), next)
  }

  function forget(query: string) {
    const next = items.value.filter((item) => item !== query)
    items.value = next
    write(toValue(id), next)
  }

  return { items, remember, forget }
}
