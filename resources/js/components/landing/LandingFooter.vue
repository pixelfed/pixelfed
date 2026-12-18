<script setup lang="ts">
import { useI18n } from '@/i18n'

defineProps<{ domain: string }>()
const { t } = useI18n()
</script>

<template>
  <footer
    class="mx-auto flex w-full max-w-[75rem] flex-wrap items-center justify-between gap-x-6 gap-y-3 px-6 pt-8 pb-10 text-small text-mute"
  >
    <span>{{ domain }}</span>
    <nav :aria-label="t('landing.footer.label')" class="flex flex-wrap gap-x-6 gap-y-2">
      <RouterLink :to="{ name: 'about' }">{{ t('landing.footer.about') }}</RouterLink>
      <a href="/site/help">{{ t('landing.footer.help') }}</a>
      <RouterLink :to="{ name: 'terms' }">{{ t('landing.footer.terms') }}</RouterLink>
      <RouterLink :to="{ name: 'privacy' }">{{ t('landing.footer.privacy') }}</RouterLink>
      <a href="/site/language">{{ t('landing.footer.language') }}</a>
    </nav>
  </footer>
</template>
