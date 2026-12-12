import { createRouter, createWebHistory } from 'vue-router'
import FeedPage from './pages/FeedPage.vue'
import MissingPage from './pages/MissingPage.vue'
import PostPage from './pages/PostPage.vue'

export function createPortfolioRouter(base: string) {
  return createRouter({
    history: createWebHistory(base),
    routes: [
      { path: '/:username', name: 'home', component: FeedPage },
      { path: '/:username/cv', name: 'cv', component: FeedPage },
      { path: '/:username/c/:gallery(\\d+)', name: 'gallery', component: FeedPage },
      { path: '/:username/:id(\\d+)', name: 'post', component: PostPage },
      { path: '/:pathMatch(.*)*', name: 'missing', component: MissingPage },
    ],
    scrollBehavior(to, from, saved) {
      if (saved) {
        return saved
      }
      if (to.path === from.path) {
        return false
      }
      return { top: 0 }
    },
  })
}
