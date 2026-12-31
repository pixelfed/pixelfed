<script setup lang="ts">
import { useI18n } from 'vue-i18n'

defineProps<{ domain: string }>()

const { t } = useI18n()
</script>

<template>
  <footer
    class="mx-auto flex w-full max-w-[75rem] flex-wrap items-center justify-between gap-x-6 gap-y-3 px-6 pt-8 pb-10 text-small text-mute"
  >
    <span>{{ domain }}</span>
    <nav :aria-label="t('webui.landing.footer_links')" class="flex flex-wrap gap-x-6 gap-y-2">
      <RouterLink :to="{ name: 'about' }">{{ t('web.navmenu.about') }}</RouterLink>
      <a href="/site/help">{{ t('web.navmenu.help') }}</a>
      <RouterLink :to="{ name: 'terms' }">{{ t('web.navmenu.terms') }}</RouterLink>
      <RouterLink :to="{ name: 'privacy' }">{{ t('web.navmenu.privacy') }}</RouterLink>
      <a href="/site/language">{{ t('web.navmenu.language') }}</a>
      <a href="https://pixelfed.org" rel="noopener">Powered by Pixelfed</a>
    </nav>
  </footer>
</template>
