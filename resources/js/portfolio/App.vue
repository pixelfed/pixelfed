<script setup lang="ts">
import { computed, provide } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter, type RouteLocationRaw } from 'vue-router'
import PfIcon from './components/PfIcon.vue'
import { NAV_KEY, type PortfolioNav } from './nav'
import MissingPage from './pages/MissingPage.vue'
import { store } from './store'
import type { PortfolioTarget } from './types'

const router = useRouter()
const { t } = useI18n()

function location(target: PortfolioTarget): RouteLocationRaw {
  const username = store.boot.account.username
  if (target.name === 'cv') {
    return { name: 'cv', params: { username } }
  }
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

const editStyle = computed(() => {
  const colors = store.boot.settings?.colors
  return colors ? { backgroundColor: colors.text, color: colors.background } : undefined
})
</script>

<template>
  <MissingPage v-if="store.boot.missing || !store.boot.account" />
  <template v-else>
    <RouterView />
    <a
      v-if="store.boot.edit"
      :href="store.boot.edit"
      class="fixed right-4 bottom-4 z-40 flex h-12 items-center gap-2 rounded-full px-4 text-[14px] font-semibold shadow-[0_8px_24px_rgba(0,0,0,0.25)] max-sm:w-12 max-sm:justify-center max-sm:px-0"
      :style="editStyle"
      data-portfolio-edit
    >
      <PfIcon name="pencil" :size="17" />
      <span class="max-sm:sr-only">{{ t('webui.portfolio.app.edit_portfolio') }}</span>
    </a>
  </template>
</template>
