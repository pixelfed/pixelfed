import '../../css/portfolio.css'
import { createApp } from 'vue'
import App from './App.vue'
import { i18n, setLocale } from '../i18n'
import { createPortfolioRouter } from './router'
import { store } from './store'

setLocale(document.documentElement.lang).finally(() => {
  createApp(App)
    .use(createPortfolioRouter(store.boot.base || '/'))
    .use(i18n)
    .mount('#portfolio')
})
