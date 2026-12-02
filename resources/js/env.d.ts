import 'axios'
import 'vue-router'
import type { AdminArea } from '@/types/admin'

declare module 'axios' {
  interface AxiosRequestConfig {
    skipAuthRedirect?: boolean
    skipSudoRedirect?: boolean
    csrfRetried?: boolean
  }
}

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
    guestOnly?: boolean
    title?: string
    wide?: boolean
    guestLanding?: boolean
    guestStandalone?: boolean
    full?: boolean
    admin?: boolean
    adminArea?: AdminArea
    adminNav?: string
  }
}
