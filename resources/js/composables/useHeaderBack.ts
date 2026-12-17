import { computed } from 'vue'
import { useRoute, useRouter, type RouteLocationNormalizedLoaded, type Router } from 'vue-router'
import { usePageHeading } from '@/composables/useDocumentTitle'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import { NAV_ROUTES } from '@/lib/navigation'

const TAB_NAMES = new Set([
  'home',
  'search',
  'discover',
  'groups',
  'groupsDiscover',
  'groupsYours',
  'groupsFeed',
  'messages',
  'notifications',
])
const TAB_PATHS = new Set(Object.values(NAV_ROUTES).map((route) => route.to))
const GROUP_CHILDREN = new Set(['groupTab', 'groupTopic', 'groupSearch', 'groupSettings', 'groupPost'])
const DISCOVER_CHILDREN = new Set(['tag', 'place', 'starterKits'])
const POST_ROUTES = new Set(['post', 'groupPost'])

function param(route: RouteLocationNormalizedLoaded, key: string): string {
  const value = route.params[key]
  return Array.isArray(value) ? (value[0] ?? '') : (value ?? '')
}

export function isTabRoute(route: RouteLocationNormalizedLoaded, username: string | null): boolean {
  if (typeof route.name === 'string' && TAB_NAMES.has(route.name)) {
    return true
  }
  if (TAB_PATHS.has(route.path)) {
    return true
  }
  return route.name === 'profile' && !!username && param(route, 'username').toLowerCase() === username.toLowerCase()
}

export function backFallback(route: RouteLocationNormalizedLoaded, router: Router): string {
  const name = typeof route.name === 'string' ? route.name : ''
  if (name === 'post' && param(route, 'username')) {
    return `/@${param(route, 'username')}`
  }
  if (GROUP_CHILDREN.has(name) && param(route, 'id')) {
    return `/groups/${param(route, 'id')}`
  }
  if (name.startsWith('group')) {
    return '/groups'
  }
  if (DISCOVER_CHILDREN.has(name)) {
    return '/discover'
  }
  if (name === 'starterKit') {
    return '/kits'
  }
  const segments = route.path.split('/').filter(Boolean)
  while (segments.length > 1) {
    segments.pop()
    const candidate = `/${segments.join('/')}`
    const resolved = router.resolve(candidate)
    if (resolved.matched.length > 0 && resolved.name !== 'not-found') {
      return candidate
    }
  }
  return '/'
}

export function useHeaderBack() {
  const route = useRoute()
  const router = useRouter()
  const { isCompact } = useLayout()
  const { user } = useSession()
  const pageHeading = usePageHeading()

  const show = computed(() => isCompact.value && !isTabRoute(route, user.value?.username ?? null))

  const heading = computed(() => {
    if (typeof route.name === 'string' && POST_ROUTES.has(route.name)) {
      return 'Post'
    }
    if (pageHeading.value?.path === route.path) {
      return pageHeading.value.title
    }
    return typeof route.meta.title === 'string' ? route.meta.title : ''
  })

  function go() {
    if (typeof router.options.history.state.back === 'string') {
      router.back()
      return
    }
    void router.push(backFallback(route, router))
  }

  return { show, heading, go }
}
