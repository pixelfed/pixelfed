import '../../css/portfolio.css'
import { createApp } from 'vue'
import App from './App.vue'
import { createPortfolioRouter } from './router'
import { store } from './store'

createApp(App)
  .use(createPortfolioRouter(store.boot.base || '/'))
  .mount('#portfolio')
