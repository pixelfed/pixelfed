<script setup lang="ts">
import { provide } from 'vue'
import { useRouter, type RouteLocationRaw } from 'vue-router'
import { NAV_KEY, type PortfolioNav } from './nav'
import MissingPage from './pages/MissingPage.vue'
import { store } from './store'
import type { PortfolioTarget } from './types'

const router = useRouter()

function location(target: PortfolioTarget): RouteLocationRaw {
  const username = store.boot.account.username
  if (target.name === 'gallery') {
    return { name: 'gallery', params: { username, gallery: target.id } }
  }
  if (target.name === 'post') {
    return {
      name: 'post',
      params: { username, id: target.id },
      query: target.gallery ? { gallery: target.gallery } : {},
    }
  }
  return { name: 'home', params: { username } }
}

const nav: PortfolioNav = {
  interactive: true,
  href: (target) => router.resolve(location(target)).href,
  go: (target, event) => {
    if (
      event.defaultPrevented ||
      event.metaKey ||
      event.ctrlKey ||
      event.shiftKey ||
      event.altKey ||
      event.button !== 0
    ) {
      return
    }
    event.preventDefault()
    router.push(location(target))
  },
}

provide(NAV_KEY, nav)
</script>

<template>
  <MissingPage v-if="store.boot.missing || !store.boot.account" />
  <RouterView v-else />
</template>
