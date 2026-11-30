import '../css/app.css'
import { VueQueryPlugin } from '@tanstack/vue-query'
import { createApp } from 'vue'
import App from './App.vue'
import { keys } from './api/keys'
import { initLayout } from './composables/useLayout'
import { initTheme } from './composables/useTheme'
import { setUnauthorizedHandler } from './lib/http'
import { queryClient } from './lib/queryClient'
import { router } from './router'

initTheme()
initLayout()

setUnauthorizedHandler(() => {
  queryClient.setQueryData(keys.session(), null)
  const current = router.currentRoute.value
  if (current.meta.requiresAuth) {
    router.replace({ name: 'login', query: { next: current.fullPath } })
  }
})

createApp(App).use(VueQueryPlugin, { queryClient }).use(router).mount('#app')
