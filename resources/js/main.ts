import { VueQueryPlugin } from '@tanstack/vue-query'
import { createApp } from 'vue'
import App from './App.vue'
import { keys } from './api/keys'
import { initLayout } from './composables/useLayout'
import { initMotion } from './composables/useMotion'
import { initStaticHeader } from './composables/useStaticHeader'
import { initTheme } from './composables/useTheme'
import { i18n, setLocale } from './i18n'
import { watchAppUpdates } from './lib/appUpdate'
import { redirectToLogin, redirectToSudo } from './lib/auth'
import { setSudoHandler, setUnauthorizedHandler } from './lib/http'
import { initPwa } from './lib/pwa'
import { queryClient } from './lib/queryClient'
import { installViewTransitions } from './lib/viewTransition'
import { router } from './router'

initTheme()
initLayout()
initMotion()
initStaticHeader()
initPwa()
watchAppUpdates(router)
installViewTransitions(router)

setUnauthorizedHandler(() => {
  queryClient.setQueryData(keys.session(), null)
  const current = router.currentRoute.value
  if (current.meta.requiresAuth) {
    redirectToLogin(current.fullPath)
  }
})

setSudoHandler(redirectToSudo)

setLocale(document.documentElement.lang).finally(() => {
  createApp(App).use(VueQueryPlugin, { queryClient }).use(router).use(i18n).mount('#app')
})
