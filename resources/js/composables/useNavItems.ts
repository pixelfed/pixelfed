import { computed, readonly, ref } from 'vue'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useUnreadCounts } from '@/composables/useUnreadCounts'
import { NAV_LABELS, NAV_ROUTES, type NavItem, type NavKey } from '@/lib/navigation'

export function useNavItems() {
  const { config } = useSiteConfig()
  const counts = useUnreadCounts()

  const items = computed<NavItem[]>(() => {
    const unread = counts.data.value
    const badges: Partial<Record<NavKey, number>> = {
      groups: unread ? unread.groups.notifications + unread.groups.invites : 0,
      messages: unread?.messages.primary ?? 0,
      notifications: unread?.notifications ?? 0,
    }
    const keys: NavKey[] = [
      'home',
      'search',
      'discover',
      ...(config.value?.features?.groups ? (['groups'] as NavKey[]) : []),
      'messages',
      'notifications',
    ]
    return keys.map((key) => ({ key, label: NAV_LABELS[key], badge: badges[key] ?? 0, ...NAV_ROUTES[key] }))
  })

  return { items }
}

const STORAGE_KEY = 'pf:nav-labels'

function read(): boolean {
  try {
    return localStorage.getItem(STORAGE_KEY) !== 'off'
  } catch {
    return true
  }
}

const labels = ref(read())

function setLabels(value: boolean) {
  labels.value = value
  try {
    if (value) {
      localStorage.removeItem(STORAGE_KEY)
    } else {
      localStorage.setItem(STORAGE_KEY, 'off')
    }
  } catch {}
}

export function useNavLabels() {
  return { labels: readonly(labels), setLabels }
}
