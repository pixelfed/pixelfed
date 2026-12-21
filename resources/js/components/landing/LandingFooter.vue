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
      <RouterLink :to="{ name: 'about' }">{{ t('webui.common.about') }}</RouterLink>
      <a href="/site/help">{{ t('webui.landing.help') }}</a>
      <RouterLink :to="{ name: 'terms' }">{{ t('webui.common.terms') }}</RouterLink>
      <RouterLink :to="{ name: 'privacy' }">{{ t('webui.common.privacy') }}</RouterLink>
      <a href="/site/language">{{ t('webui.common.language') }}</a>
    </nav>
  </footer>
</template>
